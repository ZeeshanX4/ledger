<?php

namespace Ledger\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Ledger\Models\JournalEntry;
use Ledger\Models\JournalLine;
use Ledger\Support\Money;

/**
 * A journal entry with its lines. A derived entry names the document it
 * came from. Shape: contracts/journal-entry.json.
 *
 * @mixin JournalEntry
 */
class JournalEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entry_date' => $this->entry_date->toDateString(),
            'description' => $this->description,
            'reference' => $this->reference,
            'is_manual' => (bool) $this->is_manual,
            'source' => EntryDocument::of($this->resource),
            'created_by' => $this->creator?->name,
            'lines' => $this->lines->map(fn (JournalLine $line): array => [
                'id' => $line->id,
                'account_id' => $line->account_id,
                'account_code' => (string) $line->account?->code,
                'account_name' => (string) $line->account?->name,
                'debit' => Money::format($line->debit),
                'credit' => Money::format($line->credit),
                'memo' => $line->memo,
            ])->all(),
        ];
    }
}
