<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\User;
use App\Services\Extraction\UrlExtractionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessUrlExtractionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());

        // Keep Http::fake() tests deterministic without requiring external DNS.
        $this->app->instance(
            UrlExtractionService::class,
            new UrlExtractionService(fn (string $host): array => ['93.184.216.34'])
        );
    }

    public function test_it_extracts_readable_text_from_a_website_source_and_updates_the_existing_row(): void
    {
        Http::fake([
            'https://harborbistro.example.com' => Http::response(<<<'HTML'
                <!DOCTYPE html>
                <html lang="en">
                <head>
                    <title>Harbor Bistro</title>
                    <style>body { color: #000; }</style>
                    <script>console.log('ignored script');</script>
                </head>
                <body>
                    <nav><a href="/menu">Menu</a> <a href="/contact">Contact</a></nav>
                    <main>
                        <h1>Harbor   Bistro &amp; Raw&nbsp;Bar</h1>
                        <p>Fresh seafood &mdash; open daily in Boston.</p>
                    </main>
                    <noscript>Enable JavaScript</noscript>
                </body>
                </html>
            HTML, 200, ['Content-Type' => 'text/html; charset=utf-8']),
        ]);

        $business = Business::create([
            'name' => 'Harbor Bistro',
            'city' => 'Boston',
            'slug' => 'harbor-bistro-boston',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://harborbistro.example.com',
        ]);

        $initialCount = BusinessSource::count();

        $response = $this->post(route('businesses.sources.extract', [$business, $source]));

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHas('status', 'Website text extracted successfully.');
        $response->assertSessionHasNoErrors();

        $this->assertSame($initialCount, BusinessSource::count());

        $source->refresh();
        $this->assertSame(
            'Harbor Bistro & Raw Bar Fresh seafood — open daily in Boston.',
            $source->extracted_text
        );
        $this->assertStringNotContainsString('ignored script', (string) $source->extracted_text);
        $this->assertStringNotContainsString('color: #000', (string) $source->extracted_text);
        $this->assertStringNotContainsString('Menu Contact', (string) $source->extracted_text);
        $this->assertStringNotContainsString('Enable JavaScript', (string) $source->extracted_text);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://harborbistro.example.com'
                && $request->hasHeader('User-Agent')
                && str_contains((string) $request->header('User-Agent')[0], 'SiteForgeAI');
        });

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('Extracted')
            ->assertSee('Re-extract');
    }

    public function test_it_updates_existing_source_without_duplicating_rows_on_re_extraction(): void
    {
        Http::fakeSequence()
            ->push('<html><body><p>First version</p></body></html>', 200)
            ->push('<html><body><p>Updated content</p></body></html>', 200);

        $business = Business::create([
            'name' => 'Cedar Bakery',
            'city' => 'Austin',
            'slug' => 'cedar-bakery-austin',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://cedarbakery.example.com',
        ]);

        $initialCount = BusinessSource::count();

        $this->post(route('businesses.sources.extract', [$business, $source]))
            ->assertRedirect(route('businesses.show', $business));

        $this->post(route('businesses.sources.extract', [$business, $source]))
            ->assertRedirect(route('businesses.show', $business));

        $this->assertSame($initialCount, BusinessSource::count());
        $this->assertSame('Updated content', $source->fresh()->extracted_text);
    }

    public function test_it_handles_http_failures_gracefully_without_exposing_response_details(): void
    {
        Http::fake([
            'https://broken.example.com' => Http::response('Internal database error stack trace', 500),
        ]);

        $business = Business::create([
            'name' => 'Broken Site Co',
            'city' => 'Denver',
            'slug' => 'broken-site-co-denver',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://broken.example.com',
        ]);

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $source]));

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('url_extraction');

        $errorMessage = session('errors')->first('url_extraction');
        $this->assertStringNotContainsString('Internal database error', $errorMessage);
        $this->assertStringNotContainsString('500', $errorMessage);
        $this->assertNull($source->fresh()->extracted_text);
    }

    public function test_it_handles_connection_failures_gracefully_without_exposing_internal_errors(): void
    {
        Http::fake([
            'https://timeout.example.com' => function (): void {
                throw new ConnectionException('cURL error 28: Operation timed out after 15000 milliseconds');
            },
        ]);

        $business = Business::create([
            'name' => 'Timeout Co',
            'city' => 'Seattle',
            'slug' => 'timeout-co-seattle',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://timeout.example.com',
        ]);

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $source]));

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('url_extraction');

        $errorMessage = session('errors')->first('url_extraction');
        $this->assertStringNotContainsString('cURL error 28', $errorMessage);
        $this->assertNull($source->fresh()->extracted_text);
    }

    public function test_it_rejects_empty_or_unusable_html(): void
    {
        Http::fake([
            'https://empty.example.com' => Http::response(
                '<html><head><script>var x = 1;</script><style>body{}</style></head><body><nav>Home</nav></body></html>',
                200
            ),
            'https://blank.example.com' => Http::response('   ', 200),
        ]);

        $business = Business::create([
            'name' => 'Empty HTML Co',
            'city' => 'Portland',
            'slug' => 'empty-html-co-portland',
        ]);

        $emptySource = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://empty.example.com',
        ]);

        $blankSource = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://blank.example.com',
        ]);

        $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $emptySource]))
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHasErrors('url_extraction');

        $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $blankSource]))
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHasErrors('url_extraction');

        $this->assertNull($emptySource->fresh()->extracted_text);
        $this->assertNull($blankSource->fresh()->extracted_text);
    }

    public function test_it_refuses_to_extract_social_sources(): void
    {
        Http::fake();

        $business = Business::create([
            'name' => 'Social Shop',
            'city' => 'Chicago',
            'slug' => 'social-shop-chicago',
        ]);

        $socialSource = $business->sources()->create([
            'type' => 'social',
            'source_url' => 'https://instagram.com/socialshop',
        ]);

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $socialSource]));

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors([
            'url_extraction' => 'Only website URLs can be extracted.',
        ]);
        Http::assertNothingSent();
        $this->assertNull($socialSource->fresh()->extracted_text);
    }

    public function test_it_rejects_non_http_and_non_https_url_schemes(): void
    {
        Http::fake();

        $business = Business::create([
            'name' => 'Scheme Check Co',
            'city' => 'Miami',
            'slug' => 'scheme-check-co-miami',
        ]);

        $ftpSource = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'ftp://files.example.com/menu.html',
        ]);

        $jsSource = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'javascript:alert(1)',
        ]);

        $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $ftpSource]))
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHasErrors('url_extraction');

        $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $jsSource]))
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHasErrors('url_extraction');

        Http::assertNothingSent();
        $this->assertNull($ftpSource->fresh()->extracted_text);
        $this->assertNull($jsSource->fresh()->extracted_text);
    }

    public function test_it_returns_not_found_when_source_does_not_belong_to_business(): void
    {
        Http::fake();

        $businessA = Business::create([
            'name' => 'Business A',
            'city' => 'Boston',
            'slug' => 'business-a-boston',
        ]);

        $businessB = Business::create([
            'name' => 'Business B',
            'city' => 'Austin',
            'slug' => 'business-b-austin',
        ]);

        $sourceB = $businessB->sources()->create([
            'type' => 'website',
            'source_url' => 'https://businessb.example.com',
        ]);

        $this->post(route('businesses.sources.extract', [$businessA, $sourceB]))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_it_rejects_loopback_ipv4_127_0_0_1(): void
    {
        $this->assertUrlRejectedWithoutRequest('http://127.0.0.1/admin');
    }

    public function test_it_rejects_localhost_urls(): void
    {
        $this->assertUrlRejectedWithoutRequest('http://localhost/internal');
        $this->assertUrlRejectedWithoutRequest('https://api.localhost/status');
    }

    public function test_it_rejects_private_and_link_local_ipv4_addresses(): void
    {
        foreach ([
            'http://10.0.0.1/internal',
            'http://172.16.5.4/metrics',
            'http://192.168.1.10/router',
            'http://169.254.169.254/latest/meta-data/',
        ] as $url) {
            $this->assertUrlRejectedWithoutRequest($url);
        }
    }

    public function test_it_rejects_ipv6_loopback_private_link_local_and_mapped_addresses(): void
    {
        foreach ([
            'http://[::1]/admin',
            'http://[fc00::1]/internal',
            'http://[fd12:3456:789a::1]/service',
            'http://[fe80::1]/link-local',
            'http://[::ffff:127.0.0.1]/mapped',
        ] as $url) {
            $this->assertUrlRejectedWithoutRequest($url);
        }
    }

    public function test_it_rejects_hostname_resolving_to_a_private_ip(): void
    {
        $this->app->instance(
            UrlExtractionService::class,
            new UrlExtractionService(fn (string $host): array => ['93.184.216.34', '192.168.1.50'])
        );

        $this->assertUrlRejectedWithoutRequest('https://rebind.example.com/secret');
    }

    public function test_it_fails_closed_when_dns_resolver_returns_an_empty_result(): void
    {
        $this->app->instance(
            UrlExtractionService::class,
            new UrlExtractionService(fn (string $host): array => [])
        );

        $this->assertUrlRejectedWithoutRequest('https://unresolved.example.com');
    }

    public function test_it_fails_closed_when_dns_resolver_returns_malformed_data(): void
    {
        foreach ([
            fn (): string => '93.184.216.34',
            fn (): mixed => null,
            fn (): array => [12345],
            fn (): array => ['93.184.216.34', null],
            fn (): array => ['not-an-ip'],
            fn (): array => ['93.184.216.34', '999.999.999.999'],
        ] as $index => $resolver) {
            $this->app->instance(
                UrlExtractionService::class,
                new UrlExtractionService($resolver)
            );

            $this->assertUrlRejectedWithoutRequest("https://malformed-{$index}.example.com");
        }
    }

    public function test_it_rejects_urls_containing_credentials(): void
    {
        $this->assertUrlRejectedWithoutRequest('https://admin:secret@public.example.com');
        $this->assertUrlRejectedWithoutRequest('https://token@public.example.com');
    }

    public function test_it_does_not_follow_http_redirects(): void
    {
        Http::fake([
            'https://redirect.example.com' => Http::response('', 302, [
                'Location' => 'http://127.0.0.1/secret',
            ]),
            'http://127.0.0.1/secret' => Http::response('<html><body><p>Secret</p></body></html>', 200),
        ]);

        $business = Business::create([
            'name' => 'Redirect Co',
            'city' => 'Boston',
            'slug' => 'redirect-co-boston',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://redirect.example.com',
        ]);

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $source]));

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('url_extraction');
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '127.0.0.1'));
        $this->assertNull($source->fresh()->extracted_text);
    }

    public function test_normal_public_https_url_still_extracts_successfully(): void
    {
        Http::fake([
            'https://public-bakery.example.com/about' => Http::response(
                '<html><body><h1>Public Bakery</h1><p>Artisan sourdough in Denver.</p></body></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $business = Business::create([
            'name' => 'Public Bakery',
            'city' => 'Denver',
            'slug' => 'public-bakery-denver',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://public-bakery.example.com/about',
        ]);

        $this->post(route('businesses.sources.extract', [$business, $source]))
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHas('status', 'Website text extracted successfully.');

        $this->assertSame('Public Bakery Artisan sourdough in Denver.', $source->fresh()->extracted_text);
    }

    private function assertUrlRejectedWithoutRequest(string $url): void
    {
        Http::fake();

        $business = Business::create([
            'name' => 'SSRF Guard',
            'city' => 'Austin',
            'slug' => 'ssrf-guard-'.substr(md5($url), 0, 8),
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => $url,
        ]);

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.sources.extract', [$business, $source]));

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('url_extraction');
        Http::assertNothingSent();
        $this->assertNull($source->fresh()->extracted_text);
    }
}
