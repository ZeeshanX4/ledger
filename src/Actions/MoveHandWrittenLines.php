<?php

namespace Ledger\Actions;

use Illuminate\Support\Facades\DB;
use Ledger\Exceptions\LedgerRefusal;
use Ledger\Models\Account;
use Ledger\Models\JournalLine;

/**
 * Moves the hand-written lines on one account to another of the same kind,
 * for splitting an account that turned out to be several. Lines a document
 * posted stay, since the document would put them back on its next repost.
 */
class MoveHandWrittenLines
{
    public function handle(Account $from, Account $to): int
    {
        $lines = JournalLine::query()
            ->where('account_id', $from->id)
            ->whereHas('entry', fn ($query) => $query->where('is_manual', true));

        if (! $lines->exists()) {
            throw LedgerRefusal::nothingToMove();
        }

        return DB::transaction(fn (): int => $lines->update(['account_id' => $to->id]));
    }
}
