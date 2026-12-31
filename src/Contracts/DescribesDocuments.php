<?php

namespace Ledger\Contracts;

use Ledger\Models\JournalEntry;

/**
 * Names the document a derived entry came from, so a screen can open it.
 * The application binds its own: only it knows its documents and screens.
 */
interface DescribesDocuments
{
    /**
     * kind is a short name the screens recognise, such as "expense"; id is
     * the record to open, or null when there is nothing to open.
     *
     * @return array{kind: string, label: string, id: int|null}
     */
    public function describe(JournalEntry $entry): array;
}
