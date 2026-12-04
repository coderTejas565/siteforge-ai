<?php

namespace Tests\Unit;

use App\Services\AI\GeminiService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GeminiServiceTest extends TestCase
{
    public function test_it_returns_candidate_text_on_successful_response(): void
    {
        config()->set('services.gemini.api_key', 'test-gemini-key');
        config()->set('services.gemini.model', 'gemini-3.8-flash');
        config()->set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.8-flash:generateContent' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'role' => 'model',
                            'parts' => [
                                ['text' => 'Generated website summary.'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new GeminiService;
        $result = $service->generateText('Summarize this business.');

        $this->assertSame('Generated website summary.', $result);
    }

    public function test_it_uses_configured_model_and_api_key_header_and_expected_json_payload(): void
    {
        config()->set('services.gemini.api_key', 'secret-api-key-123');
        config()->set('services.gemini.model', 'gemini-custom-model');
        config()->set('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta');

        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'OK'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new GeminiService;
        $service->generateText('Hello Gemini');

        Http::assertSent(function (Request $request): bool {
            $data = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://generativelanguage.googleapis.com/v1beta/models/gemini-custom-model:generateContent'
                && $request->hasHeader('x-goog-api-key', 'secret-api-key-123')
                && ($data['contents'][0]['role'] ?? null) === 'user'
                && ($data['contents'][0]['parts'][0]['text'] ?? null) === 'Hello Gemini';
        });
    }

    public function test_it_throws_and_makes_no_http_request_when_api_key_is_missing(): void
    {
        Http::fake();
        config()->set('services.gemini.api_key', '');

        $service = new GeminiService;

        try {
            $service->generateText('Hello');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Gemini API key is not configured.', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_it_throws_on_http_error_without_exposing_api_key(): void
    {
        $apiKey = 'super-secret-key-999';
        config()->set('services.gemini.api_key', $apiKey);
        config()->set('services.gemini.model', 'gemini-3.8-flash');

        Http::fake([
            '*' => Http::response([
                'error' => [
                    'code' => 401,
                    'message' => 'API key not valid.',
                ],
            ], 401),
        ]);

        $service = new GeminiService;

        try {
            $service->generateText('Hello');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($apiKey, $e->getMessage());
            $this->assertSame('Gemini API request failed (HTTP 401).', $e->getMessage());
        }
    }

    public function test_it_throws_on_connection_failure_without_exposing_api_key(): void
    {
        $apiKey = 'super-secret-key-999';
        config()->set('services.gemini.api_key', $apiKey);

        Http::fake([
            '*' => function () use ($apiKey): void {
                throw new ConnectionException("cURL error with {$apiKey}");
            },
        ]);

        $service = new GeminiService;

        try {
            $service->generateText('Hello');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString($apiKey, $e->getMessage());
            $this->assertSame('Failed to communicate with the Gemini API.', $e->getMessage());
        }
    }

    public function test_it_throws_on_malformed_response(): void
    {
        config()->set('services.gemini.api_key', 'test-gemini-key');

        foreach ([
            Http::response('not-json', 200),
            Http::response([], 200),
            Http::response(['candidates' => []], 200),
            Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => []]]]]]], 200),
        ] as $fakeResponse) {
            Http::fake(['*' => $fakeResponse]);

            $service = new GeminiService;

            try {
                $service->generateText('Hello');
                $this->fail('Expected RuntimeException was not thrown for malformed response.');
            } catch (RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function test_it_throws_on_empty_candidate_text(): void
    {
        config()->set('services.gemini.api_key', 'test-gemini-key');

        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => '   '],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = new GeminiService;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API returned empty candidate text.');

        $service->generateText('Hello');
    }
}
