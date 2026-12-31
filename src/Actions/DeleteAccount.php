<?php

namespace Ledger\Actions;

use Ledger\Exceptions\LedgerRefusal;
use Ledger\Models\Account;
use Ledger\Models\AccountMapping;

/**
 * Deletes an account nothing refers to: no entries, no accounts underneath
 * and no mapping pointing at it.
 */
class DeleteAccount
{
    public function handle(Account $account): void
    {
        if ($account->journalLines()->exists()) {
            throw LedgerRefusal::accountHasEntries();
        }

        if ($account->children()->exists()) {
            throw LedgerRefusal::accountHasChildren();
        }

        $mapped = AccountMapping::query()
            ->where('debit_account_id', $account->id)
            ->orWhere('credit_account_id', $account->id)
            ->exists();

        if ($mapped) {
            throw LedgerRefusal::accountIsMapped();
        }

        $account->delete();
    }
}
