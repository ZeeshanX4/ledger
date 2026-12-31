<?php

namespace Ledger\Actions;

use Ledger\Enums\AccountType;
use Ledger\Models\Account;

/**
 * Creates or updates an account. A heading can never be paid from, and card
 * statement terms are kept only on a credit card.
 */
class SaveAccount
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function handle(array $details, ?Account $account = null): Account
    {
        $details['description'] = filled($details['description'] ?? null) ? $details['description'] : null;

        if ($details['is_group'] ?? false) {
            $details['is_payment_account'] = false;
        }

        $isCard = ! ($details['is_group'] ?? false)
            && ($details['is_payment_account'] ?? false)
            && AccountType::from($details['type']) === AccountType::Liability;

        if (! $isCard) {
            $details['statement_day'] = null;
            $details['debit_day'] = null;
        }

        if ($account === null) {
            return Account::create($details);
        }

        $account->update($details);

        return $account;
    }
}
