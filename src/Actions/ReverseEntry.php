<?php

namespace Ledger\Actions;

use Ledger\Models\JournalEntry;
use Ledger\Services\Ledger;

/**
 * Posts the opposite of an entry, dated today, by hand. The original stays,
 * so the ledger shows both the mistake and its correction.
 */
class ReverseEntry
{
    public function __construct(protected Ledger $ledger) {}

    public function handle(JournalEntry $entry): JournalEntry
    {
        $draft = $this->ledger->draft(today()->toDateString(), 'Reversal · '.$entry->description)
            ->reference($entry->reference)
            ->manual();

        foreach ($entry->lines as $line) {
            (float) $line->debit > 0
                ? $draft->credit($line->account_id, (float) $line->debit, $line->memo)
                : $draft->debit($line->account_id, (float) $line->credit, $line->memo);
        }

        return $this->ledger->post($draft);
    }
}
