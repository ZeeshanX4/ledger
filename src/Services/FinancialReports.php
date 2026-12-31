<?php

namespace Ledger\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;
use Ledger\Models\JournalLine;

/**
 * Reads the ledger back out.
 *
 * Everything here is one query over journal_lines plus arithmetic. That
 * is the whole payoff of posting through a ledger: the trial balance, the
 * profit and loss and the balance sheet are not separate features, they
 * are three ways of grouping the same rows.
 */
class FinancialReports
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * Accounts of the given types as a tree, each with its balance and
     * its children's balances rolled up.
     *
     * @param  array<int, AccountType>  $types
     * @return array<int, array{account: Account, balance: float, children: array<int, array{account: Account, balance: float}>}>
     */
    public function tree(array $types, ?string $from = null, ?string $to = null, bool $hideEmpty = false): array
    {
        $accounts = Account::query()
            ->whereIn('type', $types)
            ->orderBy('code')
            ->get();

        $totals = $this->ledger->totalsByAccount($from, $to);
        $balances = $this->rollUp($accounts, $totals);

        $tree = [];

        foreach ($accounts->whereNull('parent_id') as $root) {
            $children = $accounts
                ->where('parent_id', $root->id)
                ->when($hideEmpty, fn ($rows) => $rows->filter(fn ($a) => ($balances[$a->id] ?? 0) != 0.0))
                ->map(fn (Account $child) => [
                    'account' => $child,
                    'balance' => $balances[$child->id] ?? 0.0,
                ])
                ->values()
                ->all();

            if ($hideEmpty && ($balances[$root->id] ?? 0) == 0.0 && $children === []) {
                continue;
            }

            $tree[] = [
                'account' => $root,
                'balance' => $balances[$root->id] ?? 0.0,
                'children' => $children,
            ];
        }

        return $tree;
    }

    /**
     * The same tree twice: where each account stood at the start, where
     * it stands at the end, and what moved in between.
     *
     * A balance sheet on its own says what you have. Two of them side by
     * side say what happened, which is the question actually being asked
     * when someone puts a period on one.
     *
     * @param  array<int, AccountType>  $types
     * @return array<int, array{account: Account, opening: float, closing: float, movement: float, children: array<int, array{account: Account, opening: float, closing: float, movement: float}>}>
     */
    public function comparativeTree(
        array $types,
        ?string $openingTo,
        ?string $closingTo,
        bool $hideEmpty = false
    ): array {
        $accounts = Account::query()
            ->whereIn('type', $types)
            ->orderBy('code')
            ->get();

        $opening = $this->rollUp($accounts, $this->ledger->totalsByAccount(null, $openingTo));
        $closing = $this->rollUp($accounts, $this->ledger->totalsByAccount(null, $closingTo));

        $figures = fn (Account $account) => [
            'account' => $account,
            'opening' => $opening[$account->id] ?? 0.0,
            'closing' => $closing[$account->id] ?? 0.0,
            'movement' => round(($closing[$account->id] ?? 0) - ($opening[$account->id] ?? 0), 2),
        ];

        // Empty means empty at both ends: an account that emptied during
        // the period is exactly what a comparison is for.
        $isEmpty = fn (Account $a) => ($opening[$a->id] ?? 0) == 0.0 && ($closing[$a->id] ?? 0) == 0.0;

        $tree = [];

        foreach ($accounts->whereNull('parent_id') as $root) {
            $children = $accounts
                ->where('parent_id', $root->id)
                ->when($hideEmpty, fn ($rows) => $rows->reject($isEmpty))
                ->map($figures)
                ->values()
                ->all();

            if ($hideEmpty && $isEmpty($root) && $children === []) {
                continue;
            }

            $tree[] = $figures($root) + ['children' => $children];
        }

        return $tree;
    }

    /**
     * Balance per account with descendants folded in.
     *
     * Done in PHP against an already-loaded set rather than a query per
     * account, since a chart is small and the tree is already in hand.
     *
     * @param  Collection<int, Account>  $accounts
     * @param  array<int, array{debits: float, credits: float}>  $totals
     * @return array<int, float>
     */
    protected function rollUp(Collection $accounts, array $totals): array
    {
        $balances = [];

        foreach ($accounts as $account) {
            $debits = 0.0;
            $credits = 0.0;

            foreach ($this->descendantIds($account, $accounts) as $id) {
                $debits += $totals[$id]['debits'] ?? 0;
                $credits += $totals[$id]['credits'] ?? 0;
            }

            $balances[$account->id] = $account->balanceFrom(round($debits, 2), round($credits, 2));
        }

        return $balances;
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @return array<int, int>
     */
    protected function descendantIds(Account $account, Collection $accounts): array
    {
        $ids = [$account->id];

        foreach ($accounts->where('parent_id', $account->id) as $child) {
            $ids = array_merge($ids, $this->descendantIds($child, $accounts));
        }

        return $ids;
    }

    /**
     * Everything of these types added together.
     *
     * @param  array<int, AccountType>  $types
     */
    public function totalFor(array $types, ?string $from = null, ?string $to = null): float
    {
        $totals = $this->ledger->totalsByAccount($from, $to);

        $accounts = Account::query()->whereIn('type', $types)->get();

        $sum = 0.0;

        // Roots only: adding children as well would count them twice.
        foreach ($accounts->whereNull('parent_id') as $root) {
            $debits = 0.0;
            $credits = 0.0;

            foreach ($this->descendantIds($root, $accounts) as $id) {
                $debits += $totals[$id]['debits'] ?? 0;
                $credits += $totals[$id]['credits'] ?? 0;
            }

            $sum += $root->balanceFrom(round($debits, 2), round($credits, 2));
        }

        return round($sum, 2);
    }

    /**
     * Balances for a named set of accounts, each with its own children
     * folded in - which is what lets a saved report point at a heading
     * and keep working when accounts are added beneath it.
     *
     * @param  array<int, int>  $accountIds
     * @return array<int, float>
     */
    public function balancesFor(array $accountIds, ?string $from = null, ?string $to = null): array
    {
        if ($accountIds === []) {
            return [];
        }

        // The whole chart is loaded because a heading's children may sit
        // outside the requested set, and a chart is small.
        $all = Account::query()->orderBy('code')->get();
        $balances = $this->rollUp($all, $this->ledger->totalsByAccount($from, $to));

        return collect($accountIds)
            ->mapWithKeys(fn (int $id) => [$id => $balances[$id] ?? 0.0])
            ->all();
    }

    /**
     * Income less expenses over a period.
     */
    public function profit(?string $from = null, ?string $to = null): float
    {
        return round(
            $this->totalFor([AccountType::Income], $from, $to)
            - $this->totalFor([AccountType::Expense], $from, $to),
            2
        );
    }

    /**
     * Every account with its raw debit and credit totals.
     *
     * The oldest report there is, and the most useful when something has
     * gone wrong: if the two columns disagree, nothing else can be
     * trusted either.
     *
     * @return array{rows: array<int, array{account: Account, debits: float, credits: float}>, debits: float, credits: float}
     */
    public function trialBalance(?string $from = null, ?string $to = null): array
    {
        $totals = $this->ledger->totalsByAccount($from, $to);

        $accounts = Account::query()
            ->whereIn('id', array_keys($totals))
            ->orderBy('code')
            ->get();

        $rows = [];
        $totalDebits = 0.0;
        $totalCredits = 0.0;

        foreach ($accounts as $account) {
            $debits = $totals[$account->id]['debits'] ?? 0.0;
            $credits = $totals[$account->id]['credits'] ?? 0.0;

            // Shown net, the way a trial balance reads: an account sits in
            // whichever column it actually leans towards.
            $net = round($debits - $credits, 2);

            $rows[] = [
                'account' => $account,
                'debits' => $net > 0 ? $net : 0.0,
                'credits' => $net < 0 ? abs($net) : 0.0,
            ];

            $totalDebits += $net > 0 ? $net : 0.0;
            $totalCredits += $net < 0 ? abs($net) : 0.0;
        }

        return [
            'rows' => $rows,
            'debits' => round($totalDebits, 2),
            'credits' => round($totalCredits, 2),
        ];
    }

    /**
     * Every movement on one account, oldest first, with the balance after
     * each - which is what makes it read like a bank statement.
     *
     * @return array{opening: float, lines: array<int, array{line: JournalLine, balance: float}>, closing: float}
     */
    public function accountLedger(
        Account $account,
        ?string $from = null,
        ?string $to = null,
        bool $withDescendants = true,
    ): array {
        // A bank account with a pot under it holds two separate piles of
        // money, and a statement that mixes them cannot be checked
        // against the one the bank sends. Everywhere else a parent still
        // means itself and everything under it.
        $accountIds = $withDescendants ? $account->descendantIds() : [$account->id];

        $opening = 0.0;

        if ($from !== null) {
            $before = DB::table('journal_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->whereIn('journal_lines.account_id', $accountIds)
                ->where('journal_entries.entry_date', '<', $from)
                ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as debits')
                ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) as credits')
                ->first();

            $opening = $account->balanceFrom(
                round((float) $before->debits, 2),
                round((float) $before->credits, 2)
            );
        }

        $lines = JournalLine::query()
            // The entry's document too, which the statements offer to edit.
            ->with('entry.source', 'account', 'supplier', 'employee')
            ->whereIn('account_id', $accountIds)
            ->whereHas('entry', function ($q) use ($from, $to) {
                $q->when($from, fn ($inner) => $inner->where('entry_date', '>=', $from))
                    ->when($to, fn ($inner) => $inner->where('entry_date', '<=', $to));
            })
            ->get()
            ->sortBy([
                fn (JournalLine $a, JournalLine $b) => $a->entry->entry_date <=> $b->entry->entry_date,
                fn (JournalLine $a, JournalLine $b) => $a->id <=> $b->id,
            ])
            ->values();

        $running = $opening;
        $rows = [];

        foreach ($lines as $line) {
            $running = round(
                $running + $account->balanceFrom((float) $line->debit, (float) $line->credit),
                2
            );

            $rows[] = ['line' => $line, 'balance' => $running];
        }

        return [
            'opening' => $opening,
            'lines' => $rows,
            'closing' => $running,
        ];
    }
}
