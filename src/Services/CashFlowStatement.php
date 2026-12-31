<?php

namespace Ledger\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;

/**
 * Where the money in the tills and bank accounts came from and went over
 * a period, grouped the way a cash flow statement reads: customers,
 * suppliers, running costs and everything else, split between cash and
 * bank. A movement between two cash accounts is left out.
 */
class CashFlowStatement
{
    /** @var array<string, string> */
    public const SECTIONS = [
        'customers' => 'Cash received from customers',
        'suppliers' => 'Cash paid to suppliers',
        'operating' => 'Cash paid for running costs',
        'other' => 'Other cash movements',
    ];

    public function __construct(protected Ledger $ledger) {}

    /**
     * Each section with its accounts, and the cash and bank totals.
     *
     * @return list<array{key: string, title: string, rows: list<array{account: Account, cash: float, bank: float, total: float}>, cash: float, bank: float, total: float}>
     */
    public function sections(string $from, string $to): array
    {
        [$poolIds, $kindById] = $this->pool();

        $entryIds = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $poolIds)
            ->whereBetween('journal_entries.entry_date', [$from, $to])
            ->distinct()
            ->pluck('journal_lines.journal_entry_id')
            ->all();

        $counter = $this->counterMovements($entryIds, $poolIds, $kindById);
        $accounts = Account::query()->whereIn('id', array_keys($counter))->get()->keyBy('id');
        $payables = $this->ledger->accountFor('system.accounts_payable', 'credit')?->id;
        $wages = $this->ledger->accountFor('system.wages_payable', 'credit')?->id;

        $sections = array_fill_keys(array_keys(self::SECTIONS), ['rows' => [], 'cash' => 0.0, 'bank' => 0.0]);

        foreach ($counter as $accountId => $split) {
            $account = $accounts->get($accountId);
            $cash = round($split['cash'], 2);
            $bank = round($split['bank'], 2);

            if (! $account || (abs($cash) < 0.005 && abs($bank) < 0.005)) {
                continue;
            }

            $key = $this->classify($account, $payables, $wages);
            $sections[$key]['rows'][] = ['account' => $account, 'cash' => $cash, 'bank' => $bank, 'total' => round($cash + $bank, 2)];
            $sections[$key]['cash'] += $cash;
            $sections[$key]['bank'] += $bank;
        }

        $out = [];

        foreach (self::SECTIONS as $key => $title) {
            $rows = $sections[$key]['rows'];
            usort($rows, fn (array $a, array $b): int => strcmp((string) $a['account']->code, (string) $b['account']->code));

            $out[] = [
                'key' => $key,
                'title' => $title,
                'rows' => $rows,
                'cash' => round($sections[$key]['cash'], 2),
                'bank' => round($sections[$key]['bank'], 2),
                'total' => round($sections[$key]['cash'] + $sections[$key]['bank'], 2),
            ];
        }

        return $out;
    }

    /**
     * What the cash and bank accounts held the day before the period and
     * at its end, and the movement between.
     *
     * @return array{opening: array{cash: float, bank: float, total: float}, closing: array{cash: float, bank: float, total: float}, movement: array{cash: float, bank: float, total: float}}
     */
    public function position(string $from, string $to): array
    {
        $before = Carbon::parse($from)->subDay()->toDateString();
        $opening = ['cash' => 0.0, 'bank' => 0.0];
        $closing = ['cash' => 0.0, 'bank' => 0.0];

        foreach (Account::cashAccountTotals() as $account) {
            $kind = $this->kind($account);
            $opening[$kind] += $this->ledger->balance($account, null, $before);
            $closing[$kind] += $this->ledger->balance($account, null, $to);
        }

        $shape = fn (array $values): array => ['cash' => round($values['cash'], 2), 'bank' => round($values['bank'], 2), 'total' => round($values['cash'] + $values['bank'], 2)];

        return [
            'opening' => $shape($opening),
            'closing' => $shape($closing),
            'movement' => $shape(['cash' => $closing['cash'] - $opening['cash'], 'bank' => $closing['bank'] - $opening['bank']]),
        ];
    }

    /**
     * What was put on credit cards in the period: spending that has not
     * left a bank account yet.
     */
    public function cardSpending(string $from, string $to): float
    {
        $cardIds = Account::query()->active()->where('is_payment_account', true)->where('type', AccountType::Liability)->get()
            ->flatMap(fn (Account $account): array => $account->descendantIds())->unique()->all();

        if ($cardIds === []) {
            return 0.0;
        }

        return round((float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $cardIds)
            ->whereBetween('journal_entries.entry_date', [$from, $to])
            ->sum('journal_lines.credit'), 2);
    }

    /**
     * Each counter account's share of the cash and bank movement in the
     * given entries. An entry touching both cash and bank shares its
     * counter lines between them in proportion.
     *
     * @param  list<int>  $entryIds
     * @param  list<int>  $poolIds
     * @param  array<int, string>  $kindById
     * @return array<int, array{cash: float, bank: float}>
     */
    protected function counterMovements(array $entryIds, array $poolIds, array $kindById): array
    {
        if ($entryIds === []) {
            return [];
        }

        $inPool = array_flip($poolIds);
        $counter = [];

        DB::table('journal_lines')
            ->whereIn('journal_entry_id', $entryIds)
            ->select('journal_entry_id', 'account_id', 'debit', 'credit')
            ->get()
            ->groupBy('journal_entry_id')
            ->each(function ($lines) use (&$counter, $inPool, $kindById): void {
                $move = ['cash' => 0.0, 'bank' => 0.0];
                $counters = [];

                foreach ($lines as $line) {
                    if (isset($inPool[$line->account_id])) {
                        $move[$kindById[$line->account_id]] += (float) $line->debit - (float) $line->credit;
                    } else {
                        $counters[$line->account_id] = ($counters[$line->account_id] ?? 0) + (float) $line->credit - (float) $line->debit;
                    }
                }

                $net = $move['cash'] + $move['bank'];
                $gross = abs($move['cash']) + abs($move['bank']);

                if ($gross < 0.005) {
                    return;
                }

                $base = abs($net) >= 0.005 ? $net : $gross;

                foreach ($counters as $accountId => $impact) {
                    $counter[$accountId]['cash'] = ($counter[$accountId]['cash'] ?? 0) + $impact * $move['cash'] / $base;
                    $counter[$accountId]['bank'] = ($counter[$accountId]['bank'] ?? 0) + $impact * $move['bank'] / $base;
                }
            });

        return $counter;
    }

    /**
     * Every cash and bank account and the pots under them, each marked as
     * cash or bank.
     *
     * @return array{0: list<int>, 1: array<int, string>}
     */
    protected function pool(): array
    {
        $ids = [];
        $kinds = [];

        foreach (Account::query()->active()->cashAccount()->get() as $account) {
            foreach ($account->descendantIds() as $id) {
                $ids[] = $id;
                $kinds[$id] = $this->kind($account);
            }
        }

        return [array_values(array_unique($ids)), $kinds];
    }

    /** A till, float or petty cash account is cash; anything else is bank. */
    protected function kind(Account $account): string
    {
        return preg_match('/cash|till|hand|petty|float/i', (string) $account->name) === 1 ? 'cash' : 'bank';
    }

    /**
     * Income and amounts owed to the business are customers; cost of
     * sales (5xxx) and supplier invoices are suppliers; other costs and
     * wages are running costs; anything else (VAT, card bills, the
     * owner's money) is other.
     */
    protected function classify(Account $account, ?int $payablesId, ?int $wagesId): string
    {
        $code = (string) $account->code;

        return match (true) {
            $account->type === AccountType::Income, $account->type === AccountType::Asset => 'customers',
            $account->type === AccountType::Expense && str_starts_with($code, '5') => 'suppliers',
            $account->type === AccountType::Expense => 'operating',
            $account->id === $payablesId || ($payablesId === null && $code === '2000') => 'suppliers',
            $account->id === $wagesId || ($wagesId === null && $code === '2100') => 'operating',
            default => 'other',
        };
    }
}
