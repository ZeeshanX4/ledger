<?php

namespace Ledger\Http\Resources;

use Ledger\Contracts\DescribesDocuments;
use Ledger\Models\JournalEntry;

/**
 * The document a derived entry came from, as the application describes it.
 * Null for an entry typed by hand.
 */
final class EntryDocument
{
    /**
     * @return array{kind: string, label: string, id: int|null}|null
     */
    public static function of(JournalEntry $entry): ?array
    {
        return $entry->is_manual ? null : app(DescribesDocuments::class)->describe($entry);
    }
}
