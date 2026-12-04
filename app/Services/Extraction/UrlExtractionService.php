<?php

namespace App\Services\Extraction;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class UrlExtractionService
{
    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const REQUEST_TIMEOUT_SECONDS = 15;

    private const USER_AGENT = 'SiteForgeAI/1.0 (+https://siteforge.local)';

    /**
     * @var array<int, string>
     */
    private const NON_PUBLIC_IPV4_CIDRS = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
    ];

    /**
     * @var array<int, string>
     */
    private const NON_PUBLIC_IPV6_CIDRS = [
        '::/128',
        '::1/128',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '100::/64',
        '2001:2::/48',
        '2001:10::/28',
        '2001:db8::/32',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    /**
     * @var array<int, string>
     */
    private const IGNORED_TAGS = [
        'script',
        'style',
        'noscript',
        'nav',
        'svg',
        'iframe',
        'template',
        'head',
        'canvas',
        'audio',
        'video',
    ];

    /**
     * @var array<int, string>
     */
    private const BLOCK_TAGS = [
        'address',
        'article',
        'aside',
        'blockquote',
        'br',
        'dd',
        'div',
        'dl',
        'dt',
        'fieldset',
        'figcaption',
        'figure',
        'footer',
        'form',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'header',
        'hr',
        'li',
        'main',
        'ol',
        'p',
        'pre',
        'section',
        'table',
        'td',
        'th',
        'tr',
        'ul',
    ];

    /**
     * @param  (Closure(string): array<int, string>)|null  $dnsResolver
     */
    public function __construct(private readonly ?Closure $dnsResolver = null) {}

    /**
     * Fetch a website URL and extract readable text from its HTML.
     *
     * @throws RuntimeException When the URL is invalid, unreachable, fails, or has no readable text.
     */
    public function extract(string $url): string
    {
        $this->assertSafePublicUrl($url);

        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withUserAgent(self::USER_AGENT)
                ->get($url);
        } catch (ConnectionException $e) {
            throw new RuntimeException('Unable to connect to the website URL.', 0, $e);
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to fetch the website URL.', 0, $e);
        }

        if ($response->redirect()) {
            throw new RuntimeException('Redirects are not allowed when fetching website URLs.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('The website returned an unsuccessful response.');
        }

        $contentType = strtolower((string) $response->header('Content-Type'));
        if ($contentType !== '' && ! str_contains($contentType, 'html') && ! str_contains($contentType, 'text/')) {
            throw new RuntimeException('The website did not return readable HTML content.');
        }

        return $this->extractTextFromHtml($response->body());
    }

    /**
     * Extract normalized readable text from an HTML string.
     *
     * @throws RuntimeException When the HTML is invalid or produces no readable text.
     */
    public function extractTextFromHtml(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '' || ! str_contains($trimmed, '<')) {
            throw new RuntimeException('The website did not return valid HTML content.');
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrorSetting = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadHTML(
                '<?xml encoding="utf-8" ?>'.$trimmed,
                LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorSetting);
        }

        if (! $loaded) {
            throw new RuntimeException('The website returned invalid HTML content.');
        }

        $rawText = $this->collectNodeText($dom);
        $decoded = html_entity_decode($rawText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalized = trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $decoded)));

        if ($normalized === '') {
            throw new RuntimeException('No readable text could be extracted from this website.');
        }

        return $normalized;
    }

    /**
     * Ensure the URL uses http/https, has no embedded credentials, and targets a public host.
     */
    private function assertSafePublicUrl(string $url): void
    {
        $parts = parse_url($url);

        if ($parts === false || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('Only valid http and https URLs can be extracted.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Only valid http and https URLs can be extracted.');
        }

        if (array_key_exists('user', $parts) || array_key_exists('pass', $parts)) {
            throw new RuntimeException('URLs containing credentials are not allowed.');
        }

        $rawHost = trim((string) ($parts['host'] ?? ''), '[]');
        $normalizedHost = rtrim(strtolower($rawHost), '.');

        if ($normalizedHost === '' || $normalizedHost === 'localhost' || str_ends_with($normalizedHost, '.localhost')) {
            throw new RuntimeException('Local or non-public website URLs are not allowed.');
        }

        if (filter_var($rawHost, FILTER_VALIDATE_IP) !== false) {
            if (! $this->isPublicIp($rawHost)) {
                throw new RuntimeException('Local or non-public website URLs are not allowed.');
            }

            return;
        }

        $resolvedIps = $this->resolveHostname($normalizedHost);

        if ($resolvedIps === []) {
            throw new RuntimeException('Unable to resolve the website hostname.');
        }

        foreach ($resolvedIps as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new RuntimeException('Local or non-public website URLs are not allowed.');
            }
        }
    }

    /**
     * Resolve a hostname into IPv4/IPv6 addresses.
     *
     * @return array<int, string>
     */
    private function resolveHostname(string $host): array
    {
        if ($this->dnsResolver !== null) {
            $resolved = ($this->dnsResolver)($host);

            if (! is_array($resolved) || $resolved === []) {
                throw new RuntimeException('Unable to resolve the website hostname.');
            }

            foreach ($resolved as $ip) {
                if (! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    throw new RuntimeException('Unable to resolve the website hostname.');
                }
            }

            return array_values(array_unique($resolved));
        }

        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                if (isset($record['ip']) && is_string($record['ip'])) {
                    $ips[] = $record['ip'];
                }

                if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        $ipv4Fallbacks = @gethostbynamel($host);
        if (is_array($ipv4Fallbacks)) {
            foreach ($ipv4Fallbacks as $ip) {
                $ips[] = $ip;
            }
        }

        return array_values(array_unique($ips));
    }

    /**
     * Determine whether an IPv4 or IPv6 address is publicly routable.
     */
    private function isPublicIp(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 16) {
            $prefix12 = substr($packed, 0, 12);
            $v4Suffix = substr($packed, 12, 4);

            // Unwrap IPv4-mapped (::ffff:0:0/96) and IPv4-compatible (::/96 except :: and ::1) addresses.
            if ($prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff"
                || ($prefix12 === "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00"
                    && $v4Suffix !== "\x00\x00\x00\x00"
                    && $v4Suffix !== "\x00\x00\x00\x01")) {
                $mappedIpv4 = inet_ntop($v4Suffix);

                return is_string($mappedIpv4) && $this->isPublicIp($mappedIpv4);
            }

            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }

            foreach (self::NON_PUBLIC_IPV6_CIDRS as $cidr) {
                if ($this->ipInCidr($packed, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        foreach (self::NON_PUBLIC_IPV4_CIDRS as $cidr) {
            if ($this->ipInCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check whether a packed binary IP address falls inside a CIDR range.
     */
    private function ipInCidr(string $packedIp, string $cidr): bool
    {
        [$subnet, $prefixLength] = explode('/', $cidr, 2);
        $packedSubnet = @inet_pton($subnet);

        if ($packedSubnet === false || strlen($packedIp) !== strlen($packedSubnet)) {
            return false;
        }

        $prefix = (int) $prefixLength;
        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        if ($fullBytes > 0 && substr($packedIp, 0, $fullBytes) !== substr($packedSubnet, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($packedIp[$fullBytes]) & $mask) === (ord($packedSubnet[$fullBytes]) & $mask);
    }

    /**
     * Recursively collect text from DOM nodes while excluding non-content elements.
     */
    private function collectNodeText(DOMNode $node): string
    {
        if ($node instanceof DOMText) {
            return $node->wholeText;
        }

        if ($node instanceof DOMElement) {
            $tagName = strtolower($node->tagName);

            if (in_array($tagName, self::IGNORED_TAGS, true)) {
                return '';
            }
        }

        $buffer = '';
        foreach ($node->childNodes as $child) {
            $buffer .= $this->collectNodeText($child);
        }

        if ($node instanceof DOMElement && in_array(strtolower($node->tagName), self::BLOCK_TAGS, true)) {
            return ' '.$buffer.' ';
        }

        return $buffer;
    }
}
