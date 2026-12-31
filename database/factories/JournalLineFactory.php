<?php

namespace Ledger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Ledger\Models\Account;
use Ledger\Models\JournalEntry;
use Ledger\Models\JournalLine;

/**
 * @extends Factory<JournalLine>
 */
class JournalLineFactory extends Factory
{
    protected $model = JournalLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'journal_entry_id' => JournalEntry::factory(),
            'account_id' => Account::factory(),
            'debit' => 0,
            'credit' => 0,
            'memo' => null,
            'supplier_id' => null,
            'employee_id' => null,
        ];
    }

    public function debit(Account $account, float $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'account_id' => $account->id,
            'debit' => $amount,
            'credit' => 0,
        ]);
    }

    public function credit(Account $account, float $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'account_id' => $account->id,
            'debit' => 0,
            'credit' => $amount,
        ]);
    }
}
