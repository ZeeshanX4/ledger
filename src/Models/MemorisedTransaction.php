<?php

namespace Ledger\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Ledger\Database\Factories\MemorisedTransactionFactory;

/**
 * A form filled in once and kept under a name, so a repeating entry is not
 * typed from scratch each time. kind says which form it fills: "journal"
 * for the ledger's own entry form, or whatever kinds the host app's forms
 * use. It never posts anything itself.
 *
 * @property array<string, mixed> $payload
 */
class MemorisedTransaction extends Model
{
    /** @use HasFactory<MemorisedTransactionFactory> */
    use HasFactory;

    /** The kind the ledger's own journal form uses. */
    public const JOURNAL = 'journal';

    protected $fillable = ['kind', 'name', 'description', 'payload'];

    protected $casts = ['payload' => 'array'];

    protected static function newFactory(): MemorisedTransactionFactory
    {
        return MemorisedTransactionFactory::new();
    }

    /**
     * @param  Builder<MemorisedTransaction>  $query
     * @return Builder<MemorisedTransaction>
     */
    public function scopeOfKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    /**
     * What it comes to: a journal's debit side, or the single amount a
     * payment form keeps. Zero for a template saved without figures.
     */
    public function amount(): float
    {
        $lines = $this->payload['lines'] ?? null;

        if (is_array($lines)) {
            return round(array_sum(array_map(fn ($line): float => (float) ($line['debit'] ?? 0), $lines)), 2);
        }

        return round((float) ($this->payload['amount'] ?? 0), 2);
    }

    /**
     * Every account the stored form points at: its lines' accounts and any
     * field named like account_id.
     *
     * @return list<int>
     */
    public function accountIds(): array
    {
        $ids = [];

        foreach ((array) ($this->payload['lines'] ?? []) as $line) {
            $ids[] = (int) ($line['account_id'] ?? 0);
        }

        foreach ($this->payload as $key => $value) {
            if (is_string($key) && str_ends_with($key, 'account_id') && is_numeric($value)) {
                $ids[] = (int) $value;
            }
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
