<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every posting source's accounts, keyed by source: { debit, credit }.
 */
class MappingsRequest extends FormRequest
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
        $postable = Rule::exists('accounts', 'id')->where('is_group', false);

        return [
            'mappings' => ['required', 'array'],
            'mappings.*.debit' => ['nullable', 'integer', $postable],
            'mappings.*.credit' => ['nullable', 'integer', $postable],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mappings.*.debit.exists' => 'Choose an account that can be posted to.',
            'mappings.*.credit.exists' => 'Choose an account that can be posted to.',
        ];
    }
}
