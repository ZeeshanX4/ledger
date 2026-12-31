<?php

namespace Ledger\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;

/**
 * Every pound that went through the till and the bank, and what was on
 * the other side of it.
 *
 * The cash flow statement nets a period down to a handful of headings.
 * This does the opposite: it takes each cash account on its own and lists
 * money in and money out gross, by the account it came from or went to,
 * so "cash sales" and "cash paid to suppliers" are two separate figures
 * rather than one difference between them.
 *
 * Nothing here is stored or derived from a document. It is journal lines
 * grouped by their counterpart, which is why it cannot disagree with the
 * trial balance: opening plus in less out is the closing balance, and the
 * report says so on its face.
 */
class CashMovements
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * Each cash account with its opening and closing balance and the
     * counter accounts that moved it.
     *
     * Credit cards are left out on purpose. They are a debt, and putting
     * them beside the drawer would make borrowed money look like takings;
     * what they owe shows up under owed() instead.
     *
     * @return array<int, array{
     *     account: Account,
     *     opening: float,
     *     closing: float,
     *     in: array<int, array{account: Account, amount: float}>,
     *     out: array<int, array{account: Account, amount: float}>,
     *     totalIn: float,
     *     totalOut: float,
     *     unexplained: float
     * }>
     */
    public function accounts(?string $from = null, ?string $to = null): array
    {
        $before = $from === null ? null : Carbon::parse($from)->subDay()->toDateString();

        $rows = [];

        foreach (Account::query()->active()->cashAccount()->orderBy('code')->get() as $account) {
            $ids = $account->descendantIds();
            $moved = $this->movements($ids, $from, $to);

            $opening = $from === null ? 0.0 : $this->ledger->balance($account, null, $before);
            $closing = $this->ledger->balance($account, null, $to);

            $totalIn = round(array_sum($moved['in']), 2);
            $totalOut = round(array_sum($moved['out']), 2);

            $rows[] = [
                'account' => $account,
                'opening' => $opening,
                'closing' => $closing,
                'in' => $this->rowsFor($moved['in']),
                'out' => $this->rowsFor($moved['out']),
                'totalIn' => $totalIn,
                'totalOut' => $totalOut,
                // Should be nothing. Anything here means a movement could
                // not be attributed, and the figures below do not add up.
                'unexplained' => round($closing - ($opening + $totalIn - $totalOut), 2),
            ];
        }

        return $rows;
    }

    /**
     * What was actually sold, against how much of it arrived as cash.
     *
     * The columns below show cash received, which in a takeaway is a
     * fraction of what was sold: a card night reaches the bank days
     * later and a platform later still. Reading a sales account's name
     * beside a cash figure and taking it for the takings is the mistake
     * this exists to stop, so what the account really earned sits next
     * to what of it turned up in the drawer.
     *
     * @param  array<int, array<string, mixed>>  $accountRows  as returned by accounts()
     * @return array{
     *     rows: array<int, array{account: Account, earned: float, inCash: float}>,
     *     earned: float,
     *     inCash: float
     * }
     */
    public function sales(array $accountRows, ?string $from = null, ?string $to = null): array
    {
        $inCash = [];

        foreach ($accountRows as $row) {
            foreach ($row['in'] as $line) {
                if ($line['account']->type === AccountType::Income) {
                    $id = $line['account']->id;
                    $inCash[$id] = ($inCash[$id] ?? 0) + $line['amount'];
                }
            }
        }

        $totals = $this->ledger->totalsByAccount($from, $to);
        $rows = [];

        // Per account as posted, not rolled up: takings only ever land on
        // the channel accounts, so adding the heading above them as well
        // would count every sale twice.
        foreach (Account::query()->ofType(AccountType::Income)->orderBy('code')->get() as $account) {
            if (! isset($totals[$account->id])) {
                continue;
            }

            $earned = $account->balanceFrom(
                $totals[$account->id]['debits'],
                $totals[$account->id]['credits']
            );

            if (abs($earned) < 0.005 && ! isset($inCash[$account->id])) {
                continue;
            }

            $rows[] = [
                'account' => $account,
                'earned' => $earned,
                'inCash' => round($inCash[$account->id] ?? 0, 2),
            ];
        }

        return [
            'rows' => $rows,
            'earned' => round(array_sum(array_column($rows, 'earned')), 2),
            'inCash' => round(array_sum(array_column($rows, 'inCash')), 2),
        ];
    }

    /**
     * What is still owed, either way round, as at a date.
     *
     * The other half of the question: the drawer says what is left, this
     * says what is already spoken for.
     *
     * @return array{
     *     suppliers: array<int, array{name: string, amount: float}>,
     *     employees: array<int, array{name: string, amount: float}>,
     *     owedToYou: array<int, array{account: Account, amount: float}>,
     *     payables: float,
     *     wages: float,
     *     cards: float,
     *     receivables: float
     * }
     */
    public function owed(?string $to = null): array
    {
        $payables = $this->ledger->accountFor('system.accounts_payable', 'credit') ?? Account::query()->where('code', '2000')->first();
        $wages = $this->ledger->accountFor('system.wages_payable', 'credit') ?? Account::query()->where('code', '2100')->first();

        $cards = Account::query()->active()
            ->where('is_payment_account', true)
            ->where('type', AccountType::Liability)
            ->get();

        $receivable = Account::query()->where('code', '1200')->first();

        return [
            'suppliers' => $payables ? $this->byDimension($payables, 'supplier_id', 'suppliers', 'name', $to) : [],
            'employees' => $wages ? $this->byDimension($wages, 'employee_id', 'employees', 'name', $to) : [],
            'owedToYou' => $receivable ? $this->childBalances($receivable, $to) : [],
            'payables' => $payables ? $this->ledger->balance($payables, null, $to) : 0.0,
            'wages' => $wages ? $this->ledger->balance($wages, null, $to) : 0.0,
            'cards' => round($cards->sum(fn (Account $a) => $this->ledger->balance($a, null, $to)), 2),
            'receivables' => $receivable ? $this->ledger->balance($receivable, null, $to) : 0.0,
        ];
    }

    /**
     * Money in and money out of one set of accounts, keyed by the counter
     * account that supplied or received it.
     *
     * Money coming in came from whatever was credited in the same entry;
     * money going out went to whatever was debited. That is the whole
     * rule, and it is exactly right for the two-line entries that make up
     * most of the ledger.
     *
     * @param  array<int, int>  $selfIds
     * @return array{in: array<int, float>, out: array<int, float>}
     */
    protected function movements(array $selfIds, ?string $from, ?string $to): array
    {
        $entryIds = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $selfIds)
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->distinct()
            ->pluck('journal_lines.journal_entry_id')
            ->all();

        if ($entryIds === []) {
            return ['in' => [], 'out' => []];
        }

        $self = array_flip($selfIds);
        $in = [];
        $out = [];

        DB::table('journal_lines')
            ->whereIn('journal_entry_id', $entryIds)
            ->select('journal_entry_id', 'account_id', 'debit', 'credit', 'memo')
            ->get()
            ->groupBy('journal_entry_id')
            ->each(function ($lines) use (&$in, &$out, $self) {
                $ours = [];
                $counter = [];

                foreach ($lines as $line) {
                    if (isset($self[$line->account_id])) {
                        $ours[] = $line;
                    } else {
                        $counter[] = $line;
                    }
                }

                // Money shuffled between two pots of the same account
                // never left it, so there is nothing to attribute.
                if ($counter === []) {
                    return;
                }

                foreach ($ours as $line) {
                    foreach ($this->attribute((float) $line->debit, $counter, 'credit', $line->memo) as $id => $share) {
                        $in[$id] = ($in[$id] ?? 0) + $share;
                    }

                    foreach ($this->attribute((float) $line->credit, $counter, 'debit', $line->memo) as $id => $share) {
                        $out[$id] = ($out[$id] ?? 0) + $share;
                    }
                }
            });

        return ['in' => $in, 'out' => $out];
    }

    /**
     * Split one cash movement across the counter lines facing it.
     *
     * A day's takings post as one entry with a cash line and a receivable
     * line side by side, so splitting across everything on the other side
     * would credit card sales with part of the cash. Where the memos pair
     * up and come to the same figure, that pairing is used instead, which
     * makes the common case exact rather than approximately right.
     *
     * @param  array<int, object>  $counter
     * @return array<int, float>
     */
    protected function attribute(float $amount, array $counter, string $side, ?string $memo): array
    {
        if ($amount <= 0) {
            return [];
        }

        $pool = array_values(array_filter($counter, fn ($line) => (float) $line->{$side} > 0));

        if ($pool === []) {
            return [];
        }

        if ($memo !== null && $memo !== '') {
            $paired = array_values(array_filter($pool, fn ($line) => $line->memo === $memo));
            $sum = array_sum(array_map(fn ($line) => (float) $line->{$side}, $paired));

            if ($paired !== [] && abs($sum - $amount) < 0.005) {
                $pool = $paired;
            }
        }

        $total = array_sum(array_map(fn ($line) => (float) $line->{$side}, $pool));

        if ($total <= 0) {
            return [];
        }

        $shares = [];

        foreach ($pool as $line) {
            $id = (int) $line->account_id;
            $shares[$id] = ($shares[$id] ?? 0) + $amount * ((float) $line->{$side} / $total);
        }

        return $shares;
    }

    /**
     * Turn account id => amount into rows with the account attached,
     * biggest first, which is the order the question is asked in.
     *
     * @param  array<int, float>  $amounts
     * @return array<int, array{account: Account, amount: float}>
     */
    protected function rowsFor(array $amounts): array
    {
        $amounts = array_filter($amounts, fn (float $amount) => abs($amount) >= 0.005);

        if ($amounts === []) {
            return [];
        }

        $accounts = Account::query()->whereIn('id', array_keys($amounts))->get()->keyBy('id');

        $rows = [];

        foreach ($amounts as $id => $amount) {
            if ($account = $accounts->get($id)) {
                $rows[] = ['account' => $account, 'amount' => round($amount, 2)];
            }
        }

        usort($rows, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return $rows;
    }

    /**
     * An account's balance broken down by whoever it is owed to or by.
     *
     * @return array<int, array{name: string, amount: float}>
     */
    protected function byDimension(Account $account, string $column, string $table, string $nameColumn, ?string $to): array
    {
        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->leftJoin($table, $table.'.id', '=', 'journal_lines.'.$column)
            ->whereIn('journal_lines.account_id', $account->descendantIds())
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->groupBy('journal_lines.'.$column, $table.'.'.$nameColumn)
            ->selectRaw($table.'.'.$nameColumn.' as name')
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as debits')
            ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) as credits')
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $amount = $account->balanceFrom(
                round((float) $row->debits, 2),
                round((float) $row->credits, 2)
            );

            if (abs($amount) < 0.005) {
                continue;
            }

            $out[] = ['name' => $row->name ?? 'Not attributed', 'amount' => $amount];
        }

        usort($out, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return $out;
    }

    /**
     * The accounts under a heading, each with its own balance.
     *
     * @return array<int, array{account: Account, amount: float}>
     */
    protected function childBalances(Account $parent, ?string $to): array
    {
        $rows = [];

        foreach ($parent->children()->orderBy('code')->get() as $child) {
            $amount = $this->ledger->balance($child, null, $to);

            if (abs($amount) >= 0.005) {
                $rows[] = ['account' => $child, 'amount' => $amount];
            }
        }

        usort($rows, fn ($a, $b) => $b['amount'] <=> $a['amount']);

        return $rows;
    }
}
