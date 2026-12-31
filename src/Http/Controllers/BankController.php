<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ledger\Http\Requests\PeriodRequest;
use Ledger\Http\Resources\EntryDocument;
use Ledger\Models\Account;
use Ledger\Models\JournalLine;
use Ledger\Services\FinancialReports;
use Ledger\Services\Ledger;
use Ledger\Support\Money;

/**
 * A bank, cash or card account read like the statement the bank sends:
 * this account alone, not the pots under it, with each line ticked off
 * as it is checked against the real one.
 */
class BankController
{
    /**
     * The account's statement for a period, newest line first, with what
     * has been ticked, what it holds today, money dated after today and
     * the pots under it. Without ?account= it shows the first one.
     */
    public function show(PeriodRequest $request, FinancialReports $reports, Ledger $ledger): JsonResponse
    {
        $accounts = Account::query()->active()->paymentAccount()->orderBy('code')->get();
        $account = $accounts->firstWhere('id', $request->integer('account')) ?? $accounts->first();
        $period = $request->period();

        $choices = $accounts->map(fn (Account $choice): array => ['id' => $choice->id, 'code' => $choice->code, 'name' => $choice->name])->values()->all();

        if ($account === null) {
            return response()->json(['accounts' => $choices, 'account' => null, 'period' => $period->toArray()]);
        }

        $today = today()->toDateString();
        $statement = $reports->accountLedger($account, $period->from->toDateString(), $period->to->toDateString(), withDescendants: false);

        $lines = [];
        $totals = ['in' => 0.0, 'out' => 0.0, 'cleared' => 0.0, 'outstanding' => 0.0, 'done' => 0];

        foreach ($statement['lines'] as $row) {
            $line = $row['line'];
            $movement = (float) $line->debit - (float) $line->credit;
            $totals['in'] += (float) $line->debit;
            $totals['out'] += (float) $line->credit;
            $totals[$line->isReconciled() ? 'cleared' : 'outstanding'] += $movement;
            $totals['done'] += $line->isReconciled() ? 1 : 0;

            $lines[] = [
                'id' => $line->id,
                'entry_id' => $line->journal_entry_id,
                'date' => $line->entry->entry_date->toDateString(),
                'description' => $line->entry->description,
                'memo' => $line->memo !== $line->entry->description ? $line->memo : null,
                'party' => $line->supplier?->name ?? $line->employee?->name,
                'reference' => $line->entry->reference,
                'debit' => Money::format($line->debit),
                'credit' => Money::format($line->credit),
                'balance' => Money::format($row['balance']),
                'reconciled' => $line->isReconciled(),
                'is_manual' => $line->entry->source_type === null,
                'source' => EntryDocument::of($line->entry),
            ];
        }

        $pots = $account->children()->orderBy('code')->get()->map(fn (Account $pot): array => [
            'id' => $pot->id,
            'name' => $pot->name,
            'balance' => Money::format($ledger->balance($pot, null, $today)),
        ])->all();

        return response()->json([
            'accounts' => $choices,
            'account' => ['id' => $account->id, 'code' => $account->code, 'name' => $account->name],
            'period' => $period->toArray(),
            'opening' => Money::format($statement['opening']),
            'closing' => Money::format($statement['closing']),
            'in' => Money::format($totals['in']),
            'out' => Money::format($totals['out']),
            'today' => Money::format($ledger->ownBalance($account, null, $today)),
            'post_dated' => Money::format($ledger->ownBalance($account) - $ledger->ownBalance($account, null, $today)),
            'reconciliation' => [
                'done' => $totals['done'],
                'total' => count($lines),
                'cleared' => Money::format($totals['cleared']),
                'outstanding' => Money::format($totals['outstanding']),
            ],
            'pots' => $pots,
            'lines' => array_reverse($lines),
        ]);
    }

    /**
     * Ticks a line off against the real statement, or unticks it. Answers { reconciled }.
     */
    public function reconcile(Request $request, JournalLine $line): JsonResponse
    {
        $line->update($line->isReconciled()
            ? ['reconciled_at' => null, 'reconciled_by' => null]
            : ['reconciled_at' => now(), 'reconciled_by' => $request->user()?->getAuthIdentifier()]);

        return response()->json(['reconciled' => $line->isReconciled()]);
    }
}
