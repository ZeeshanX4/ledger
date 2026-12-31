<?php

namespace Ledger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;

/**
 * @extends Factory<Account>
 */
class AccountFactory extends Factory
{
    protected $model = Account::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => (string) fake()->unique()->numberBetween(1000, 9999),
            'name' => fake()->words(2, true),
            'type' => AccountType::Expense,
            'parent_id' => null,
            'is_payment_account' => false,
            'is_group' => false,
            'description' => null,
            'active' => true,
        ];
    }

    public function type(AccountType $type): static
    {
        return $this->state(fn (array $attributes) => ['type' => $type]);
    }

    public function asset(): static
    {
        return $this->type(AccountType::Asset);
    }

    public function income(): static
    {
        return $this->type(AccountType::Income);
    }

    public function expense(): static
    {
        return $this->type(AccountType::Expense);
    }

    public function liability(): static
    {
        return $this->type(AccountType::Liability);
    }

    public function bank(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => AccountType::Asset,
            'is_payment_account' => true,
        ]);
    }

    public function group(): static
    {
        return $this->state(fn (array $attributes) => ['is_group' => true]);
    }

    public function under(Account $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'parent_id' => $parent->id,
            'type' => $parent->type,
        ]);
    }

    public function named(string $code, string $name): static
    {
        return $this->state(fn (array $attributes) => ['code' => $code, 'name' => $name]);
    }
}
