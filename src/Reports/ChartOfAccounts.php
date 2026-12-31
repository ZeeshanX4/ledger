<?php

namespace Ledger\Reports;

use Illuminate\Database\Eloquent\Collection;
use Ledger\Models\Account;
use Ledger\Models\AccountMapping;
use Ledger\Services\Ledger;

/**
 * Every account with its balance, rolled up from everything beneath it, and
 * how many posting sources land on it. The screen builds the tree itself.
 */
class ChartOfAccounts
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * @return list<array{account: Account, balance: float, mapped: int}>
     */
    public function rows(): array
    {
        $accounts = Account::query()->orderBy('code')->get();
        $totals = $this->ledger->totalsByAccount();
        $mapped = $this->mappedCounts();
        $children = $accounts->groupBy('parent_id');

        return $accounts->map(function (Account $account) use ($totals, $mapped, $children): array {
            $debits = 0.0;
            $credits = 0.0;

            foreach ($this->descendantIds($account, $children) as $id) {
                $debits += $totals[$id]['debits'] ?? 0;
                $credits += $totals[$id]['credits'] ?? 0;
            }

            return [
                'account' => $account,
                'balance' => $account->balanceFrom(round($debits, 2), round($credits, 2)),
                'mapped' => $mapped[$account->id] ?? 0,
            ];
        })->all();
    }

    /**
     * The account and everything under it, from the set already loaded. The
     * depth guard stops a parent that points at its own descendant looping.
     *
     * @param  \Illuminate\Support\Collection<int|string, Collection<int, Account>>  $children
     * @return list<int>
     */
    protected function descendantIds(Account $account, $children, int $depth = 0): array
    {
        $ids = [$account->id];

        if ($depth >= 6) {
            return $ids;
        }

        foreach ($children->get($account->id, []) as $child) {
            array_push($ids, ...$this->descendantIds($child, $children, $depth + 1));
        }

        return $ids;
    }

    /**
     * @return array<int, int>
     */
    protected function mappedCounts(): array
    {
        $counts = [];

        foreach (AccountMapping::all() as $mapping) {
            foreach ([$mapping->debit_account_id, $mapping->credit_account_id] as $accountId) {
                if ($accountId) {
                    $counts[$accountId] = ($counts[$accountId] ?? 0) + 1;
                }
            }
        }

        return $counts;
    }
}
