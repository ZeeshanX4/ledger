<?php

namespace Ledger\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Ledger\Models\Account;
use Ledger\Models\AccountMapping;
use Ledger\Models\JournalEntry;
use Ledger\Support\JournalDraft;
use RuntimeException;

/**
 * The only way anything reaches the ledger.
 *
 * Two rules hold the whole design together, and both live here:
 *
 *   Entries are derived, not authored. A document produces its entry;
 *   changing the document tears the old one down and posts a fresh one.
 *   Nothing is patched in place to make a total look right.
 *
 *   Nothing posts unbalanced. A rule that does not balance is a bug in
 *   the rule, and failing here is how it gets noticed on the first save
 *   rather than at year end.
 */
class Ledger
{
    /** @var Collection<string, AccountMapping>|null */
    protected ?Collection $mappings = null;

    public function draft(string $date, string $description): JournalDraft
    {
        return JournalDraft::make($date, $description);
    }

    /**
     * Write a draft to the ledger.
     */
    public function post(JournalDraft $draft): ?JournalEntry
    {
        if ($draft->isEmpty()) {
            return null;
        }

        $draft->absorbRounding(config('ledger.rounding_tolerance', 0.05));

        $this->guardBalanced($draft);
        $this->guardNotLocked($draft->date);
        $this->guardPostableAccounts($draft);

        return DB::transaction(function () use ($draft) {
            $source = $draft->source();

            $entry = JournalEntry::create([
                'entry_date' => $draft->date,
                'description' => $draft->description,
                'reference' => $draft->getReference(),
                'source_type' => $source ? $source->getMorphClass() : null,
                'source_id' => $source?->getKey(),
                'is_manual' => $draft->isManual(),
                'created_by' => auth()->id(),
            ]);

            $entry->lines()->createMany($draft->lines());

            return $entry->load('lines');
        });
    }

    /**
     * Replace whatever a document had posted before with this draft.
     *
     * This is what makes editing a document safe: the previous entry goes
     * entirely, rather than being adjusted towards the new figures.
     */
    public function repost(Model $source, JournalDraft $draft): ?JournalEntry
    {
        return DB::transaction(function () use ($source, $draft) {
            $this->clear($source);

            return $this->post($draft->for($source));
        });
    }

    /**
     * Replace whatever a document had posted before with several drafts,
     * all or none of them.
     *
     * @param  list<JournalDraft>  $drafts
     * @return list<JournalEntry>
     */
    public function repostAll(Model $source, array $drafts): array
    {
        return DB::transaction(function () use ($source, $drafts) {
            $this->clear($source);

            return array_values(array_filter(array_map(
                fn (JournalDraft $draft) => $this->post($draft->for($source)),
                $drafts
            )));
        });
    }

    /**
     * Remove a document's entries, for when the document is deleted.
     */
    public function clear(Model $source): void
    {
        JournalEntry::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->each(fn (JournalEntry $entry) => $entry->delete());
    }

    /**
     * The account a source is mapped to, or null when it has not been
     * pointed anywhere yet.
     */
    public function accountFor(string $sourceKey, string $side = 'debit'): ?Account
    {
        $mapping = $this->mappings()->get($sourceKey);

        if (! $mapping) {
            return null;
        }

        return $side === 'credit' ? $mapping->creditAccount : $mapping->debitAccount;
    }

    /**
     * Like accountFor, but refuses to guess.
     *
     * Posting rules use this so an unmapped source stops the save with a
     * message naming what is missing, rather than posting a lopsided
     * entry that someone has to unpick later.
     */
    public function requireAccount(string $sourceKey, string $side = 'debit'): Account
    {
        $account = $this->accountFor($sourceKey, $side);

        if (! $account) {
            throw new RuntimeException(
                "Nothing is mapped for \"{$sourceKey}\". Set it on the Chart of Accounts screen before recording this."
            );
        }

        return $account;
    }

    /**
     * @return Collection<string, AccountMapping>
     */
    public function mappings(): Collection
    {
        return $this->mappings ??= AccountMapping::lookup()->load('debitAccount', 'creditAccount');
    }

    /**
     * Drop the cached mappings, after they have been edited.
     */
    public function forgetMappings(): void
    {
        $this->mappings = null;
    }

    /**
     * What an account holds, read the way its type expects.
     *
     * Balance sheet accounts run from the beginning of time; income and
     * expense accounts only mean anything within a window, so a period
     * should always be given for those.
     */
    public function balance(Account $account, ?string $from = null, ?string $to = null): float
    {
        $totals = $this->totals($account, $from, $to);

        return $account->balanceFrom($totals['debits'], $totals['credits']);
    }

    /**
     * What has been posted to this account alone, ignoring anything
     * beneath it.
     *
     * For the places that have to agree with a figure from outside: a
     * bank statement is checked line by line against the one the bank
     * sends, and money moved into a pot is not on it. Reports keep using
     * balance(), where a parent standing for everything under it is the
     * whole point.
     */
    public function ownBalance(Account $account, ?string $from = null, ?string $to = null): float
    {
        $row = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as debits')
            ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) as credits')
            ->first();

        return $account->balanceFrom(
            round((float) ($row->debits ?? 0), 2),
            round((float) ($row->credits ?? 0), 2)
        );
    }

    /**
     * @return array{debits: float, credits: float}
     */
    public function totals(Account $account, ?string $from = null, ?string $to = null): array
    {
        $row = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereIn('journal_lines.account_id', $account->descendantIds())
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as debits')
            ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) as credits')
            ->first();

        return [
            'debits' => round((float) ($row->debits ?? 0), 2),
            'credits' => round((float) ($row->credits ?? 0), 2),
        ];
    }

    /**
     * Raw totals for every account at once, keyed by account id.
     *
     * The chart and the reports both need a figure per account, and
     * asking per account would be one query per row. Rolling children
     * into their groups is left to the caller, which already has the
     * tree in hand.
     *
     * @return array<int, array{debits: float, credits: float}>
     */
    public function totalsByAccount(?string $from = null, ?string $to = null): array
    {
        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($to, fn ($q) => $q->where('journal_entries.entry_date', '<=', $to))
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id')
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as debits')
            ->selectRaw('COALESCE(SUM(journal_lines.credit), 0) as credits')
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->account_id => [
                    'debits' => round((float) $row->debits, 2),
                    'credits' => round((float) $row->credits, 2),
                ],
            ])
            ->all();
    }

    /**
     * Whether the ledger as a whole balances.
     *
     * Should never be false. If it is, something wrote to the tables
     * without coming through here.
     */
    public function isBalanced(): bool
    {
        $row = DB::table('journal_lines')
            ->selectRaw('COALESCE(SUM(debit), 0) as debits')
            ->selectRaw('COALESCE(SUM(credit), 0) as credits')
            ->first();

        return abs((float) $row->debits - (float) $row->credits) < 0.005;
    }

    protected function guardBalanced(JournalDraft $draft): void
    {
        if ($draft->isBalanced()) {
            return;
        }

        throw new RuntimeException(sprintf(
            'Refusing to post "%s": debits of %.2f do not match credits of %.2f.',
            $draft->description,
            $draft->totalDebits(),
            $draft->totalCredits(),
        ));
    }

    protected function guardNotLocked(string $date): void
    {
        $lockedUntil = config('ledger.locked_until');

        if ($lockedUntil && $date <= $lockedUntil) {
            throw new RuntimeException(
                "Accounts are closed up to {$lockedUntil}, so nothing can be recorded on {$date}."
            );
        }
    }

    /**
     * Groups are headings in the chart, not places money can sit.
     */
    protected function guardPostableAccounts(JournalDraft $draft): void
    {
        $accountIds = array_unique(array_column($draft->lines(), 'account_id'));

        $groups = Account::query()
            ->whereIn('id', $accountIds)
            ->where('is_group', true)
            ->pluck('name');

        if ($groups->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot post to the heading "'.$groups->first().'". Choose an account underneath it.'
            );
        }
    }
}
