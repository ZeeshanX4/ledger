<?php

namespace Ledger\Actions;

use Illuminate\Support\Facades\DB;
use Ledger\Exceptions\LedgerRefusal;
use Ledger\Models\JournalEntry;
use Ledger\Services\Ledger;

/**
 * Posts a journal entry typed by hand. Editing replaces the old entry
 * whole, the same way a document reposts.
 */
class PostHandWrittenEntry
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * @param  array{entry_date: string, description: string, reference?: string|null, lines: array<int, array{account_id: int, debit?: float|null, credit?: float|null, memo?: string|null}>}  $details
     */
    public function handle(array $details, ?JournalEntry $replacing = null): JournalEntry
    {
        if ($replacing !== null && ! $replacing->is_manual) {
            throw LedgerRefusal::entryFromDocument();
        }

        $draft = $this->ledger->draft($details['entry_date'], $details['description'])
            ->reference(filled($details['reference'] ?? null) ? $details['reference'] : null)
            ->manual();

        foreach ($details['lines'] as $line) {
            $memo = filled($line['memo'] ?? null) ? $line['memo'] : null;
            $debit = (float) ($line['debit'] ?? 0);

            $debit > 0
                ? $draft->debit((int) $line['account_id'], $debit, $memo)
                : $draft->credit((int) $line['account_id'], (float) ($line['credit'] ?? 0), $memo);
        }

        return DB::transaction(function () use ($draft, $replacing): JournalEntry {
            $replacing?->delete();

            return $this->ledger->post($draft);
        });
    }
}
