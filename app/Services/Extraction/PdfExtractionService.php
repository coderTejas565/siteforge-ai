<?php

namespace App\Services\Extraction;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Smalot\PdfParser\Parser;
use Throwable;

class PdfExtractionService
{
    public function __construct(private readonly Parser $parser = new Parser) {}

    /**
     * Extract trimmed text from a PDF stored on the given filesystem disk.
     *
     * @throws RuntimeException When the file cannot be read, parsed, or has no extractable text.
     */
    public function extractFromDisk(string $disk, string $path): string
    {
        try {
            $contents = Storage::disk($disk)->get($path);
        } catch (Throwable $e) {
            throw new RuntimeException('The uploaded PDF file could not be read.', 0, $e);
        }

        if (! is_string($contents) || $contents === '') {
            throw new RuntimeException('The uploaded PDF file could not be read.');
        }

        return $this->extractFromContent($contents);
    }

    /**
     * Extract trimmed text from raw PDF binary content.
     *
     * @throws RuntimeException When the PDF cannot be parsed or contains no extractable text.
     */
    public function extractFromContent(string $contents): string
    {
        try {
            $text = $this->parser->parseContent($contents)->getText();
        } catch (Throwable $e) {
            throw new RuntimeException('Unable to extract text from the uploaded PDF.', 0, $e);
        }

        $normalized = trim($text);

        if ($normalized === '') {
            throw new RuntimeException('The uploaded PDF does not contain extractable text.');
        }

        return $normalized;
    }
}
