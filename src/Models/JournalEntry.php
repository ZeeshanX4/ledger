<?php

namespace Ledger\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Ledger\Database\Factories\JournalEntryFactory;
use Ledger\Support\DateOnly;

/**
 * A balanced set of lines describing one movement of money.
 */
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    protected static function newFactory(): JournalEntryFactory
    {
        return JournalEntryFactory::new();
    }

    protected $fillable = [
        'entry_date',
        'description',
        'reference',
        'source_type',
        'source_id',
        'is_manual',
        'created_by',
    ];

    protected $casts = [
        'entry_date' => DateOnly::class,
        'is_manual' => 'boolean',
    ];

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * The document that produced this entry, if any.
     *
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Who posted it: the application's user model, as set for auth.
     *
     * @return BelongsTo<Model, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(config('ledger.models.user') ?? config('auth.providers.users.model'), 'created_by');
    }

    public function totalDebits(): float
    {
        return round($this->lines->sum('debit'), 2);
    }

    public function totalCredits(): float
    {
        return round($this->lines->sum('credit'), 2);
    }

    public function isBalanced(): bool
    {
        return abs($this->totalDebits() - $this->totalCredits()) < 0.005;
    }

    /**
     * Whether this entry belongs to a document that still exists, rather
     * than standing on its own.
     */
    public function hasSourceDocument(): bool
    {
        return ! $this->is_manual && $this->source !== null;
    }

    /**
     * What the document behind this entry is called, for messages: "daily
     * sale", "purchase invoice payment".
     */
    public function sourceLabel(): string
    {
        return $this->hasSourceDocument()
            ? Str::lower(Str::headline(class_basename($this->source)))
            : 'entry';
    }

    /**
     * Take this entry out of the ledger.
     *
     * One from a document goes by deleting the document, which clears
     * everything it posted. Deleting only the entry would leave the
     * document on its own screen as though it had posted, and the next
     * rebuild would put the entry straight back.
     */
    public function deleteWithSource(): void
    {
        DB::transaction(fn () => $this->hasSourceDocument()
            ? $this->source->delete()
            : $this->delete());
    }

    /**
     * Entries derived from a document, as opposed to typed in by hand.
     *
     * @param  Builder<JournalEntry>  $query
     * @return Builder<JournalEntry>
     */
    public function scopeDerived(Builder $query): Builder
    {
        return $query->where('is_manual', false)->whereNotNull('source_type');
    }
}
