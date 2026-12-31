<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Ledger\Models\Account;

/**
 * Every posting source's accounts, keyed by source: { debit, credit }.
 * Source keys such as system.rounding hold dots, which wildcard rules read
 * as nesting, so each mapping is checked by hand.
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
        return [
            'mappings' => ['required', 'array'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $chosen = [];

            foreach ((array) $this->input('mappings') as $key => $sides) {
                foreach (['debit', 'credit'] as $side) {
                    $id = is_array($sides) ? ($sides[$side] ?? null) : null;

                    if ($id !== null && $id !== '') {
                        $chosen["mappings.{$key}.{$side}"] = $id;
                    }
                }
            }

            $postable = Account::query()->postable()->whereIn('id', array_filter($chosen, 'is_numeric'))->pluck('id')->all();

            foreach ($chosen as $field => $id) {
                if (! is_numeric($id) || ! in_array((int) $id, $postable, true)) {
                    $validator->errors()->add($field, 'Choose an account that can be posted to.');
                }
            }
        }];
    }
}
