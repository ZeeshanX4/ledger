<?php

namespace Ledger\Actions;

use Illuminate\Database\Eloquent\Collection;
use Ledger\Models\Account;

/**
 * Applies the same changes to several accounts at once: where they sit,
 * whether they are in use, and whether money can be paid from them. The
 * request has already checked the changes suit every account picked.
 */
class UpdateAccountsTogether
{
    /**
     * @param  Collection<int, Account>  $accounts
     * @param  array{parent_id?: int|null, active?: bool, is_payment_account?: bool}  $changes
     */
    public function handle(Collection $accounts, array $changes): int
    {
        foreach ($accounts as $account) {
            $account->update($changes);
        }

        return $accounts->count();
    }
}
