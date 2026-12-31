<?php

namespace Ledger\Support;

use Illuminate\Database\Eloquent\Model;
use Ledger\Models\Account;
use RuntimeException;

/**
 * An entry being built up before it is posted.
 *
 * Posting rules describe movements in the language of the document -
 * "this much into the till, this much earned" - and the draft turns that
 * into balanced lines. Zero amounts are dropped rather than written as
 * empty lines, so a takings sheet with three tills used and four blank
 * produces three lines.
 */
class JournalDraft
{
    /** @var array<int, array<string, mixed>> */
    protected array $lines = [];

    protected ?Model $source = null;

    protected ?string $reference = null;

    protected bool $manual = false;

    public function __construct(
        public readonly string $date,
        public readonly string $description,
    ) {}

    public static function make(string $date, string $description): self
    {
        return new self($date, $description);
    }

    /**
     * Money into this account.
     *
     * @param  Account|int  $account
     */
    public function debit($account, float $amount, ?string $memo = null, array $dimensions = []): self
    {
        return $this->line($account, $amount, 0.0, $memo, $dimensions);
    }

    /**
     * Money out of this account.
     *
     * @param  Account|int  $account
     */
    public function credit($account, float $amount, ?string $memo = null, array $dimensions = []): self
    {
        return $this->line($account, 0.0, $amount, $memo, $dimensions);
    }

    /**
     * @param  Account|int  $account
     */
    protected function line($account, float $debit, float $credit, ?string $memo, array $dimensions): self
    {
        $debit = round($debit, 2);
        $credit = round($credit, 2);

        // Nothing happened, so record nothing.
        if ($debit === 0.0 && $credit === 0.0) {
            return $this;
        }

        if ($debit < 0 || $credit < 0) {
            throw new RuntimeException(
                'A journal line cannot be negative. Post it to the other side instead.'
            );
        }

        $accountId = $account instanceof Account ? $account->id : $account;

        if ($accountId === null) {
            throw new RuntimeException(
                "Cannot post \"{$this->description}\": an account it needs has not been mapped yet."
            );
        }

        $this->lines[] = [
            'account_id' => $accountId,
            'debit' => $debit,
            'credit' => $credit,
            'memo' => $memo,
            'supplier_id' => $dimensions['supplier_id'] ?? null,
            'employee_id' => $dimensions['employee_id'] ?? null,
        ];

        return $this;
    }

    /**
     * The document this entry describes.
     */
    public function for(Model $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function reference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    /**
     * Mark as typed in by hand, so a rebuild from documents leaves it be.
     */
    public function manual(bool $manual = true): self
    {
        $this->manual = $manual;

        return $this;
    }

    /** @return array<int, array<string, mixed>> */
    public function lines(): array
    {
        return $this->lines;
    }

    public function source(): ?Model
    {
        return $this->source;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function isManual(): bool
    {
        return $this->manual;
    }

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    public function totalDebits(): float
    {
        return round(array_sum(array_column($this->lines, 'debit')), 2);
    }

    public function totalCredits(): float
    {
        return round(array_sum(array_column($this->lines, 'credit')), 2);
    }

    public function isBalanced(): bool
    {
        return abs($this->totalDebits() - $this->totalCredits()) < 0.005;
    }

    /**
     * Nudge the largest line so the entry balances to the penny.
     *
     * Only ever used for rounding drift of a penny or two - anything
     * larger is a mistake in the rule and should fail loudly instead.
     */
    public function absorbRounding(float $tolerance = 0.05): self
    {
        $difference = round($this->totalDebits() - $this->totalCredits(), 2);

        if ($difference === 0.0 || abs($difference) > $tolerance) {
            return $this;
        }

        $side = $difference > 0 ? 'credit' : 'debit';
        $amount = abs($difference);

        $largest = 0;

        foreach ($this->lines as $index => $line) {
            if ($line[$side] > $this->lines[$largest][$side]) {
                $largest = $index;
            }
        }

        $this->lines[$largest][$side] = round($this->lines[$largest][$side] + $amount, 2);

        return $this;
    }
}
