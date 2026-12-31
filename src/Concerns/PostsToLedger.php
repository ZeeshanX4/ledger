<?php

namespace Ledger\Concerns;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Ledger\Models\JournalEntry;
use Ledger\Services\Ledger;
use Ledger\Support\JournalDraft;

/**
 * Gives a document the ability to describe itself as a journal entry.
 *
 * Posting is explicit rather than hooked onto saving, because several of
 * these documents write child rows after the parent - a takings sheet is
 * not complete until its lines exist, and an observer on "saved" would
 * run while it is still empty. Forms call postToLedger() once everything
 * is written.
 *
 * Deleting is hooked, since by then there is nothing left to wait for.
 * The rebuild command re-derives everything from scratch, which is what
 * catches a caller that forgot.
 */
trait PostsToLedger
{
    public static function bootPostsToLedger(): void
    {
        static::deleted(function ($model) {
            app(Ledger::class)->clear($model);
        });
    }

    /**
     * How this document moves money. Null when it moves none.
     */
    abstract public function journalDraft(Ledger $ledger): ?JournalDraft;

    /**
     * Every entry this document posts. Almost always the one draft, but a
     * document whose cost and cash land on different dates - a month's
     * wages paid early the next month - posts one for each.
     *
     * @return list<JournalDraft>
     */
    public function journalDrafts(Ledger $ledger): array
    {
        $draft = $this->journalDraft($ledger);

        return $draft === null ? [] : [$draft];
    }

    /**
     * Replace whatever this document had posted with what it says now.
     *
     * Hands back the first entry posted, which for a document that posts
     * more than one is the one it opens with.
     */
    public function postToLedger(): ?JournalEntry
    {
        $ledger = app(Ledger::class);
        $drafts = $this->journalDrafts($ledger);

        if ($drafts === []) {
            $ledger->clear($this);

            return null;
        }

        return $ledger->repostAll($this, $drafts)[0] ?? null;
    }

    /**
     * @return MorphMany<JournalEntry, $this>
     */
    public function journalEntries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source');
    }

    public function isPosted(): bool
    {
        return $this->journalEntries()->exists();
    }
}
