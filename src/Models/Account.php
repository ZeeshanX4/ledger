<?php

namespace Ledger\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Ledger\Database\Factories\AccountFactory;
use Ledger\Enums\AccountType;

/**
 * A line in the chart of accounts.
 *
 * Accounts are created by hand rather than fixed in code, because the
 * shape of the business decides them: a second card provider or a new
 * bank account is a new account, not a code change.
 */
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    protected static function newFactory(): AccountFactory
    {
        return AccountFactory::new();
    }

    protected $fillable = [
        'code',
        'name',
        'type',
        'parent_id',
        'is_payment_account',
        'statement_day',
        'debit_day',
        'debit_month_offset',
        'debit_working_days',
        'is_group',
        'description',
        'active',
    ];

    protected $casts = [
        'type' => AccountType::class,
        'is_payment_account' => 'boolean',
        'statement_day' => 'integer',
        'debit_day' => 'integer',
        'debit_month_offset' => 'integer',
        'debit_working_days' => 'integer',
        'is_group' => 'boolean',
        'active' => 'boolean',
    ];

    /** @return BelongsTo<Account, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_id');
    }

    /** @return HasMany<Account, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Account::class, 'parent_id')->orderBy('code');
    }

    /** @return HasMany<JournalLine, $this> */
    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function label(): string
    {
        return $this->code.' · '.$this->name;
    }

    /**
     * This account and every account beneath it.
     *
     * Reports lean on this so that pointing a report at "Bank Accounts"
     * keeps working when a new bank account is added underneath.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [$this->id];

        foreach ($this->children as $child) {
            $ids = array_merge($ids, $child->descendantIds());
        }

        return $ids;
    }

    /**
     * The accounts of a set that are safe to add together.
     *
     * A balance rolls everything beneath it up, so an account sitting
     * under another account in the same set - a pot inside the current
     * account it was moved out of - is already counted in that account's
     * figure. Adding both would report the same money twice, so anything
     * with an ancestor in the set is dropped and only the outermost
     * account of each chain is returned.
     *
     * Set-relative on purpose: a postable account beneath a heading is
     * kept, because the heading is not one of the figures being added.
     *
     * @param  Collection<int, static>  $accounts
     * @return Collection<int, static>
     */
    public static function outermost(Collection $accounts): Collection
    {
        $counted = $accounts->pluck('id')->flip();
        $parentOf = static::query()->pluck('parent_id', 'id');

        return $accounts->reject(function (self $account) use ($counted, $parentOf): bool {
            $seen = [];
            $parent = $parentOf[$account->id] ?? null;

            // Guarded against a parent chain that loops back on itself,
            // which would otherwise spin here forever.
            while ($parent !== null && ! isset($seen[$parent])) {
                if ($counted->has($parent)) {
                    return true;
                }

                $seen[$parent] = true;
                $parent = $parentOf[$parent] ?? null;
            }

            return false;
        })->values();
    }

    /**
     * The cash accounts to add together for a total holding of cash.
     *
     * @return Collection<int, static>
     */
    public static function cashAccountTotals(): Collection
    {
        return static::outermost(
            static::query()->active()->cashAccount()->orderBy('code')->get()
        );
    }

    /**
     * The balance as a person would read it: positive means the account
     * holds what it is supposed to hold.
     *
     * Debits and credits are stored as they happened, but an income
     * account growing on the credit side would otherwise read as a
     * negative number, which helps nobody.
     */
    public function balanceFrom(float $debits, float $credits): float
    {
        return round($this->type->isDebitNormal() ? $debits - $credits : $credits - $debits, 2);
    }

    /**
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    /**
     * Accounts that can actually be posted to - groups are headings.
     *
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopePostable(Builder $query): Builder
    {
        return $query->where('is_group', false);
    }

    /**
     * Anywhere money can be paid from or into: the till, the bank, and a
     * credit card, which is a payment account that happens to be a debt
     * rather than something you hold.
     *
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopePaymentAccount(Builder $query): Builder
    {
        return $query->where('is_payment_account', true);
    }

    /**
     * Payment accounts holding actual money.
     *
     * Anything reporting a cash position asks for these rather than every
     * payment account, so a credit card balance can never be mistaken for
     * money in hand - it is a debt, and belongs with the other debts.
     *
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopeCashAccount(Builder $query): Builder
    {
        return $query->where('is_payment_account', true)
            ->where('type', AccountType::Asset);
    }

    /**
     * A payment account you owe rather than hold.
     */
    public function isCreditAccount(): bool
    {
        return $this->is_payment_account && $this->type === AccountType::Liability;
    }

    /**
     * Whether this card has its statement/direct-debit terms filled in.
     */
    public function hasStatementTerms(): bool
    {
        return $this->isCreditAccount() && $this->statement_day !== null && $this->debit_day !== null;
    }

    /**
     * The next direct-debit date on or after a given day, worked out from
     * the card's terms: the statement closes on statement_day; its balance
     * is debited on debit_day of the month a set number of months later,
     * plus a working-day delay.
     */
    public function directDebitDate(?CarbonInterface $asOf = null): ?CarbonImmutable
    {
        if (! $this->hasStatementTerms()) {
            return null;
        }

        $asOf = CarbonImmutable::instance($asOf ?? today())->startOfDay();
        $offset = $this->debit_month_offset ?? 1;

        // Walk statement months around now and return the first debit that
        // has not already passed.
        for ($i = -2; $i <= 12; $i++) {
            $debitMonth = $asOf->startOfMonth()->addMonths($i + $offset);
            $day = min($this->debit_day, $debitMonth->daysInMonth);
            $debit = $this->addWorkingDays($debitMonth->day($day), $this->debit_working_days ?? 0);

            if ($debit->greaterThanOrEqualTo($asOf)) {
                return $debit;
            }
        }

        return null;
    }

    /**
     * Add whole working days (Mon–Fri) to a date.
     */
    private function addWorkingDays(CarbonImmutable $date, int $days): CarbonImmutable
    {
        while ($days > 0) {
            $date = $date->addDay();

            if (! $date->isWeekend()) {
                $days--;
            }
        }

        return $date;
    }

    /**
     * A short reading of the statement terms for listings.
     */
    public function statementTermsLabel(): string
    {
        if (! $this->hasStatementTerms()) {
            return '—';
        }

        $when = match ($this->debit_month_offset ?? 1) {
            0 => 'same month',
            1 => 'next month',
            default => '+'.($this->debit_month_offset).' months',
        };

        $delay = ($this->debit_working_days ?? 0) > 0 ? ' + '.$this->debit_working_days.' working days' : '';

        return 'Statement '.$this->ordinal($this->statement_day).' · debit '.$this->ordinal($this->debit_day).' '.$when.$delay;
    }

    /**
     * 1 -> 1st, 2 -> 2nd, etc.
     */
    private function ordinal(int $day): string
    {
        $suffix = match (true) {
            $day % 100 >= 11 && $day % 100 <= 13 => 'th',
            $day % 10 === 1 => 'st',
            $day % 10 === 2 => 'nd',
            $day % 10 === 3 => 'rd',
            default => 'th',
        };

        return $day.$suffix;
    }

    /**
     * The "paid by" method that best matches this account, used to
     * preselect it when the account is chosen: a credit card is a card,
     * cash in hand is cash, and any other bank account is a transfer.
     */
    public function defaultPaymentMethod(): string
    {
        return match (true) {
            $this->isCreditAccount() => 'card',
            str_contains(strtolower($this->name), 'cash') => 'cash',
            default => 'bank_transfer',
        };
    }

    /**
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopeOfType(Builder $query, AccountType $type): Builder
    {
        return $query->where('type', $type);
    }

    /**
     * The next free code in this type's block, offered when creating an
     * account so codes stay tidy without anyone having to think.
     */
    public static function suggestCode(AccountType $type): string
    {
        [$from, $to] = $type->codeRange();

        $highest = (int) static::query()
            ->where('type', $type)
            ->whereBetween('code', [(string) $from, (string) $to])
            ->max('code');

        $next = max($highest + 10, $from);

        // Fall back to filling gaps once the block's round numbers run out.
        if ($next > $to) {
            $next = $highest + 1;
        }

        return (string) min($next, $to);
    }
}
