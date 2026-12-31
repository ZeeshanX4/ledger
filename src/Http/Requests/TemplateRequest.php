<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A form kept under a name. Saving a name that already exists for the
 * kind replaces it, since coming back to correct one is the usual reason.
 */
class TemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'payload' => ['required', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Give it a name so you can find it again.',
        ];
    }
}
