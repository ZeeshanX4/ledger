<?php

namespace Ledger\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;

/**
 * An account as the form sends it. It can only sit under an account of its
 * own kind, and never under itself or anything beneath it.
 */
class AccountRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:20', Rule::unique('accounts', 'code')->ignore($this->editing()?->id)],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::enum(AccountType::class)],
            'parent_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'is_payment_account' => ['boolean'],
            'statement_day' => ['nullable', 'integer', 'between:1,28'],
            'debit_day' => ['nullable', 'integer', 'between:1,28'],
            'debit_month_offset' => ['nullable', 'integer', 'between:0,6'],
            'debit_working_days' => ['nullable', 'integer', 'between:0,15'],
            'is_group' => ['boolean'],
            'description' => ['nullable', 'string', 'max:255'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $parentId = $this->integer('parent_id');

            if ($validator->errors()->isNotEmpty() || $parentId === 0) {
                return;
            }

            $parent = Account::find($parentId);
            $editing = $this->editing();

            if ($parent?->type->value !== $this->input('type')) {
                $validator->errors()->add('parent_id', 'It can only sit under an account of the same kind.');
            } elseif ($editing !== null && in_array($parentId, $editing->descendantIds(), true)) {
                $validator->errors()->add('parent_id', 'It cannot sit under itself or an account beneath it.');
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.required' => 'Give it a code.',
            'code.unique' => 'Another account already uses that code.',
            'name.required' => 'Give it a name.',
            'statement_day.between' => 'Choose a day from 1 to 28.',
            'debit_day.between' => 'Choose a day from 1 to 28.',
            'debit_working_days.between' => 'Choose from 0 to 15 working days.',
        ];
    }

    protected function editing(): ?Account
    {
        $account = $this->route('account');

        return $account instanceof Account ? $account : null;
    }
}
