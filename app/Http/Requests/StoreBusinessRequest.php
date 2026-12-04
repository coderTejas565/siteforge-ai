<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBusinessRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $sources = $this->input('sources');

        if (! is_array($sources)) {
            return;
        }

        // Ignore empty optional source rows while keeping non-array entries so validation catches malformed input.
        $filtered = array_filter($sources, function (mixed $source): bool {
            if (! is_array($source)) {
                return true;
            }

            return trim((string) ($source['url'] ?? '')) !== '';
        });

        $this->merge([
            'sources' => $filtered,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sources' => ['nullable', 'array'],
            'sources.*' => ['required', 'array'],
            'sources.*.url' => ['required', 'string', 'url:http,https', 'max:2048'],
            'sources.*.type' => ['required', 'string', Rule::in(['website', 'social'])],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sources.*.url' => 'source URL',
            'sources.*.type' => 'source type',
        ];
    }
}
