<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Ledger\Models\Account;

/**
 * Where an account's hand-written lines should go: another postable account
 * of the same kind.
 */
class MoveLinesRequest extends FormRequest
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
        /** @var Account $account */
        $account = $this->route('account');

        return [
            'destination_id' => [
                'required',
                'integer',
                Rule::exists('accounts', 'id')->where('type', $account->type->value)->where('is_group', false),
                Rule::notIn([$account->id]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'destination_id.required' => 'Choose where the entries should go.',
            'destination_id.exists' => 'Choose a postable account of the same kind.',
            'destination_id.not_in' => 'Choose a different account.',
        ];
    }

    public function destination(): Account
    {
        return Account::findOrFail($this->integer('destination_id'));
    }
}
