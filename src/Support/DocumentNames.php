<?php

namespace Ledger\Support;

use Illuminate\Support\Str;
use Ledger\Contracts\DescribesDocuments;
use Ledger\Models\JournalEntry;

/**
 * The plain description of a document, used until the application binds
 * its own: the kind and label from the source's class name, nothing to open.
 */
class DocumentNames implements DescribesDocuments
{
    public function describe(JournalEntry $entry): array
    {
        $name = $entry->source_type ? class_basename($entry->source_type) : 'Document';

        return ['kind' => Str::snake($name), 'label' => Str::headline($name), 'id' => null];
    }
}
