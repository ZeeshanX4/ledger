<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Ledger\Enums\AccountType;
use Ledger\Http\Requests\PeriodRequest;
use Ledger\Models\Account;
use Ledger\Services\CashFlowStatement;
use Ledger\Services\CashMovements;
use Ledger\Services\FinancialReports;
use Ledger\Support\Money;

/**
 * The financial statements over a period: profit and loss, balance
 * sheet, trial balance, cash flow statement and cash analysis. Every
 * figure is a two-decimal string.
 */
class ReportController
{
    public function __construct(protected FinancialReports $reports) {}

    /**
     * Income and costs under their headings, and what is left. ?all=1 keeps accounts with nothing on them.
     */
    public function profitAndLoss(PeriodRequest $request): JsonResponse
    {
        $period = $request->period();
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $hideEmpty = ! $request->boolean('all');

        $income = $this->reports->totalFor([AccountType::Income], $from, $to);
        $expenses = $this->reports->totalFor([AccountType::Expense], $from, $to);
        $profit = round($income - $expenses, 2);

        return response()->json([
            'period' => $period->toArray(),
            'income' => $this->tree($this->reports->tree([AccountType::Income], $from, $to, $hideEmpty)),
            'expenses' => $this->tree($this->reports->tree([AccountType::Expense], $from, $to, $hideEmpty)),
            'total_income' => Money::format($income),
            'total_expenses' => Money::format($expenses),
            'profit' => Money::format($profit),
            'margin' => $income > 0 ? round($profit / $income * 100, 1) : null,
        ]);
    }

    /**
     * What the business owns and owes at the start and end of the period,
     * and the check that the two sides agree. ?all=1 keeps empty accounts.
     */
    public function balanceSheet(PeriodRequest $request): JsonResponse
    {
        $period = $request->period();
        $to = $period->to->toDateString();
        $opening = Carbon::parse($period->from)->subDay()->toDateString();
        $hideEmpty = ! $request->boolean('all');

        $section = fn (AccountType $type): array => $this->comparative($this->reports->comparativeTree([$type], $opening, $to, $hideEmpty));
        $at = fn (AccountType $type, string $on): float => $this->reports->totalFor([$type], null, $on);

        $totals = [];

        foreach (['assets' => AccountType::Asset, 'liabilities' => AccountType::Liability, 'equity' => AccountType::Equity] as $key => $type) {
            $totals[$key] = ['opening' => $at($type, $opening), 'closing' => $at($type, $to)];
        }

        $totals['profit'] = ['opening' => $this->reports->profit(null, $opening), 'closing' => $this->reports->profit(null, $to)];
        $claims = round($totals['liabilities']['closing'] + $totals['equity']['closing'] + $totals['profit']['closing'], 2);

        return response()->json([
            'period' => $period->toArray(),
            'opening_date' => $opening,
            'assets' => $section(AccountType::Asset),
            'liabilities' => $section(AccountType::Liability),
            'equity' => $section(AccountType::Equity),
            'totals' => array_map(fn (array $pair): array => array_map(fn (float $value): string => Money::format($value), $pair), $totals),
            'balances' => [
                'assets' => Money::format($totals['assets']['closing']),
                'claims' => Money::format($claims),
                'difference' => Money::format($totals['assets']['closing'] - $claims),
            ],
        ]);
    }

    /**
     * Every account with movement in the period, net in the column it leans to.
     */
    public function trialBalance(PeriodRequest $request): JsonResponse
    {
        $period = $request->period();
        $report = $this->reports->trialBalance($period->from->toDateString(), $period->to->toDateString());

        return response()->json([
            'period' => $period->toArray(),
            'rows' => array_map(fn (array $row): array => [
                ...$this->account($row['account']),
                'type' => $row['account']->type->value,
                'debit' => Money::format($row['debits']),
                'credit' => Money::format($row['credits']),
            ], $report['rows']),
            'debits' => Money::format($report['debits']),
            'credits' => Money::format($report['credits']),
        ]);
    }

    /**
     * Where the cash and bank money came from and went, by section.
     */
    public function cashFlowStatement(PeriodRequest $request, CashFlowStatement $statement): JsonResponse
    {
        $period = $request->period();
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $sections = $statement->sections($from, $to);
        $split = fn (array $figures): array => ['cash' => Money::format($figures['cash']), 'bank' => Money::format($figures['bank']), 'total' => Money::format($figures['total'])];

        return response()->json([
            'period' => $period->toArray(),
            'sections' => array_map(fn (array $section): array => [
                'key' => $section['key'],
                'title' => $section['title'],
                'rows' => array_map(fn (array $row): array => [...$this->account($row['account']), ...$split($row)], $section['rows']),
                ...$split($section),
            ], $sections),
            'net' => $split([
                'cash' => array_sum(array_column($sections, 'cash')),
                'bank' => array_sum(array_column($sections, 'bank')),
                'total' => array_sum(array_column($sections, 'total')),
            ]),
            'position' => array_map($split, $statement->position($from, $to)),
            'card_spending' => Money::format($statement->cardSpending($from, $to)),
        ]);
    }

    /**
     * Each till and bank account explained by what moved it, what was sold
     * against what arrived as cash, and what is still owed either way.
     */
    public function cashAnalysis(PeriodRequest $request, CashMovements $movements): JsonResponse
    {
        $period = $request->period();
        [$from, $to] = [$period->from->toDateString(), $period->to->toDateString()];
        $accounts = $movements->accounts($from, $to);
        $sales = $movements->sales($accounts, $from, $to);
        $owed = $movements->owed($to);
        $held = round(array_sum(array_column($accounts, 'closing')), 2);
        $counterRows = fn (array $rows): array => array_map(fn (array $row): array => [...$this->account($row['account']), 'amount' => Money::format($row['amount'])], $rows);
        $named = fn (array $rows): array => array_map(fn (array $row): array => ['name' => $row['name'], 'amount' => Money::format($row['amount'])], $rows);

        return response()->json([
            'period' => $period->toArray(),
            'accounts' => array_map(fn (array $row): array => [
                ...$this->account($row['account']),
                'opening' => Money::format($row['opening']),
                'closing' => Money::format($row['closing']),
                'in' => $counterRows($row['in']),
                'out' => $counterRows($row['out']),
                'total_in' => Money::format($row['totalIn']),
                'total_out' => Money::format($row['totalOut']),
                'unexplained' => Money::format($row['unexplained']),
            ], $accounts),
            'sales' => [
                'rows' => array_map(fn (array $row): array => [...$this->account($row['account']), 'earned' => Money::format($row['earned']), 'in_cash' => Money::format($row['inCash'])], $sales['rows']),
                'earned' => Money::format($sales['earned']),
                'in_cash' => Money::format($sales['inCash']),
            ],
            'owed' => [
                'suppliers' => $named($owed['suppliers']),
                'employees' => $named($owed['employees']),
                'owed_to_you' => $counterRows($owed['owedToYou']),
                'payables' => Money::format($owed['payables']),
                'wages' => Money::format($owed['wages']),
                'cards' => Money::format($owed['cards']),
                'receivables' => Money::format($owed['receivables']),
            ],
            'total_held' => Money::format($held),
            'net_position' => Money::format($held + $owed['receivables'] - $owed['payables'] - $owed['wages'] - $owed['cards']),
            'ties_out' => collect($accounts)->every(fn (array $row): bool => abs($row['unexplained']) < 0.005),
        ]);
    }

    /**
     * @return array{id: int, code: string, name: string}
     */
    protected function account(Account $account): array
    {
        return ['id' => $account->id, 'code' => (string) $account->code, 'name' => $account->name];
    }

    /**
     * @param  array<int, array{account: Account, balance: float, children: array<int, array{account: Account, balance: float}>}>  $tree
     * @return list<array<string, mixed>>
     */
    protected function tree(array $tree): array
    {
        return array_values(array_map(fn (array $node): array => [
            ...$this->account($node['account']),
            'balance' => Money::format($node['balance']),
            'children' => array_values(array_map(fn (array $child): array => [...$this->account($child['account']), 'balance' => Money::format($child['balance'])], $node['children'])),
        ], $tree));
    }

    /**
     * @param  array<int, array<string, mixed>>  $tree
     * @return list<array<string, mixed>>
     */
    protected function comparative(array $tree): array
    {
        $figures = fn (array $node): array => [
            ...$this->account($node['account']),
            'opening' => Money::format($node['opening']),
            'closing' => Money::format($node['closing']),
            'movement' => Money::format($node['movement']),
        ];

        return array_values(array_map(fn (array $node): array => [...$figures($node), 'children' => array_values(array_map($figures, $node['children']))], $tree));
    }
}
