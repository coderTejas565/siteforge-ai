<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GeminiService
{
    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const REQUEST_TIMEOUT_SECONDS = 30;

    private const DEFAULT_MODEL = 'gemini-3.8-flash';

    private const DEFAULT_BASE_URL = 'https://generativelanguage.googleapis.com/v1beta';

    /**
     * Send a prompt to the configured Gemini model and return the generated text.
     *
     * @throws RuntimeException When configuration is missing, the request fails, or the response is invalid.
     */
    public function generateText(string $prompt): string
    {
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        if ($apiKey === '') {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        $model = trim((string) config('services.gemini.model', self::DEFAULT_MODEL));
        if ($model === '') {
            $model = self::DEFAULT_MODEL;
        }

        $baseUrl = rtrim(trim((string) config('services.gemini.base_url', self::DEFAULT_BASE_URL)), '/');
        if ($baseUrl === '') {
            $baseUrl = self::DEFAULT_BASE_URL;
        }

        $modelPath = str_starts_with($model, 'models/') ? $model : "models/{$model}";
        $endpoint = "{$baseUrl}/{$modelPath}:generateContent";

        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->withHeaders([
                    'x-goog-api-key' => $apiKey,
                ])
                ->acceptJson()
                ->asJson()
                ->post($endpoint, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                ]);
        } catch (Throwable) {
            throw new RuntimeException('Failed to communicate with the Gemini API.');
        }

        if (! $response->successful()) {
            throw new RuntimeException(sprintf('Gemini API request failed (HTTP %d).', $response->status()));
        }

        return $this->extractCandidateText($response->json());
    }

    /**
     * Extract text from the first Gemini response candidate.
     *
     * @throws RuntimeException When candidate text is missing, malformed, or empty.
     */
    private function extractCandidateText(mixed $payload): string
    {
        if (! is_array($payload)) {
            throw new RuntimeException('Gemini API returned an invalid response payload.');
        }

        $parts = $payload['candidates'][0]['content']['parts'] ?? null;

        if (! is_array($parts) || $parts === []) {
            throw new RuntimeException('Gemini API response is missing candidate content.');
        }

        $segments = [];
        foreach ($parts as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $segments[] = $part['text'];
            }
        }

        $text = trim(implode('', $segments));

        if ($text === '') {
            throw new RuntimeException('Gemini API returned empty candidate text.');
        }

        return $text;
    }
}
