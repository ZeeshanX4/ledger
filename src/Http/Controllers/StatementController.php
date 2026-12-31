<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Ledger\Http\Requests\PeriodRequest;
use Ledger\Http\Resources\AccountResource;
use Ledger\Http\Resources\EntryDocument;
use Ledger\Models\Account;
use Ledger\Services\FinancialReports;
use Ledger\Services\Ledger;
use Ledger\Support\Money;

/**
 * One account's movements over a period with a running balance, the
 * balances either side, and where it stands across all time to today.
 */
class StatementController
{
    public function show(PeriodRequest $request, Account $account, FinancialReports $reports, Ledger $ledger): JsonResponse
    {
        $period = $request->period();
        $statement = $reports->accountLedger($account, $period->from->toDateString(), $period->to->toDateString());
        $in = 0.0;
        $out = 0.0;
        $lines = [];

        foreach ($statement['lines'] as $row) {
            $line = $row['line'];
            $in += (float) $line->debit;
            $out += (float) $line->credit;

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
                'source' => EntryDocument::of($line->entry),
            ];
        }

        return response()->json([
            'account' => (new AccountResource($account))->resolve($request),
            'period' => $period->toArray(),
            'opening' => Money::format($statement['opening']),
            'closing' => Money::format($statement['closing']),
            'in' => Money::format($in),
            'out' => Money::format($out),
            'overall' => Money::format($ledger->balance($account, null, today()->toDateString())),
            'lines' => $lines,
        ]);
    }
}
