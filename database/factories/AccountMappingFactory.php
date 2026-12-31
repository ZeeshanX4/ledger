<?php

namespace Ledger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Ledger\Models\Account;
use Ledger\Models\AccountMapping;

/**
 * @extends Factory<AccountMapping>
 */
class AccountMappingFactory extends Factory
{
    protected $model = AccountMapping::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_key' => 'daily_sales.regular.cash',
            'debit_account_id' => null,
            'credit_account_id' => null,
        ];
    }

    public function source(string $sourceKey): static
    {
        return $this->state(fn (array $attributes) => ['source_key' => $sourceKey]);
    }

    public function to(?Account $debit = null, ?Account $credit = null): static
    {
        return $this->state(fn (array $attributes) => [
            'debit_account_id' => $debit?->id,
            'credit_account_id' => $credit?->id,
        ]);
    }
}
