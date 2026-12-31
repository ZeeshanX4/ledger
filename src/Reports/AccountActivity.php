<?php

namespace Ledger\Reports;

use Ledger\Models\Account;
use Ledger\Models\JournalLine;

/**
 * What sits on one account, split into lines typed by hand (which can be
 * moved to another account) and lines a document posted (which stay).
 */
class AccountActivity
{
    /**
     * @return array{movable: array{lines: int, debits: float, credits: float, balance: float}, staying: array{lines: int, debits: float, credits: float, balance: float}}
     */
    public function of(Account $account): array
    {
        $summary = function (bool $manual) use ($account): array {
            $lines = JournalLine::query()
                ->where('account_id', $account->id)
                ->whereHas('entry', fn ($query) => $query->where('is_manual', $manual));

            $debits = round((float) (clone $lines)->sum('debit'), 2);
            $credits = round((float) (clone $lines)->sum('credit'), 2);

            return [
                'lines' => (clone $lines)->count(),
                'debits' => $debits,
                'credits' => $credits,
                'balance' => $account->balanceFrom($debits, $credits),
            ];
        };

        return ['movable' => $summary(true), 'staying' => $summary(false)];
    }
}
