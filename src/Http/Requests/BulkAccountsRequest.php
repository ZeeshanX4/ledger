<?php

namespace Ledger\Http\Requests;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;

/**
 * Changes for several accounts at once. Each change is optional: parent is
 * "top" or an account id, active and payment are "on" or "off". A new parent
 * needs every account to be one kind; payment needs postable asset or
 * liability accounts.
 */
class BulkAccountsRequest extends FormRequest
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
            'account_ids' => ['required', 'array', 'min:1'],
            'account_ids.*' => ['integer', 'exists:accounts,id'],
            'parent' => ['nullable', 'string'],
            'active' => ['nullable', 'in:on,off'],
            'payment' => ['nullable', 'in:on,off'],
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

            $accounts = $this->accounts();

            if ($this->changes() === []) {
                $validator->errors()->add('account_ids', 'Choose something to change first.');
            }

            $parent = $this->input('parent');

            if (filled($parent) && $parent !== 'top') {
                $types = $accounts->pluck('type')->unique();
                $excluded = $accounts->flatMap(fn (Account $account): array => $account->descendantIds())->all();
                $target = Account::find((int) $parent);

                if ($types->count() !== 1 || $target === null || $target->type !== $types->first() || in_array($target->id, $excluded, true)) {
                    $validator->errors()->add('parent', 'That account cannot hold the ones you have picked.');
                }
            }

            $payable = $accounts->every(fn (Account $account): bool => ! $account->is_group && in_array($account->type, [AccountType::Asset, AccountType::Liability], true));

            if (filled($this->input('payment')) && ! $payable) {
                $validator->errors()->add('payment', 'Only postable asset and liability accounts can be paid from.');
            }
        }];
    }

    /**
     * @return Collection<int, Account>
     */
    public function accounts(): Collection
    {
        return Account::query()->whereIn('id', array_map('intval', (array) $this->input('account_ids')))->orderBy('code')->get();
    }

    /**
     * @return array{parent_id?: int|null, active?: bool, is_payment_account?: bool}
     */
    public function changes(): array
    {
        $changes = [];
        $parent = $this->input('parent');

        if (filled($parent)) {
            $changes['parent_id'] = $parent === 'top' ? null : (int) $parent;
        }

        if (filled($this->input('active'))) {
            $changes['active'] = $this->input('active') === 'on';
        }

        if (filled($this->input('payment'))) {
            $changes['is_payment_account'] = $this->input('payment') === 'on';
        }

        return $changes;
    }
}
