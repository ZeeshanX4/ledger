<?php

namespace Ledger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Ledger\Models\Account;
use Ledger\Models\MemorisedTransaction;

/**
 * @extends Factory<MemorisedTransaction>
 */
class MemorisedTransactionFactory extends Factory
{
    protected $model = MemorisedTransaction::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kind' => MemorisedTransaction::JOURNAL,
            'name' => fake()->unique()->words(2, true),
            'description' => null,
            'payload' => ['description' => 'Template', 'reference' => '', 'lines' => []],
        ];
    }

    public function named(string $name): static
    {
        return $this->state(fn (array $attributes) => ['name' => $name]);
    }

    /**
     * A two-sided journal template, the shape almost every one takes.
     */
    public function journal(Account $debit, Account $credit, float $amount = 0): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => MemorisedTransaction::JOURNAL,
            'payload' => [
                'description' => 'Memorised journal',
                'reference' => '',
                'lines' => [
                    ['account_id' => $debit->id, 'debit' => $amount ?: null, 'credit' => null, 'memo' => ''],
                    ['account_id' => $credit->id, 'debit' => null, 'credit' => $amount ?: null, 'memo' => ''],
                ],
            ],
        ]);
    }

    /**
     * A template for one of the host app's forms.
     *
     * @param  array<string, mixed>  $payload
     */
    public function forForm(string $kind, array $payload): static
    {
        return $this->state(fn (array $attributes) => ['kind' => $kind, 'payload' => $payload]);
    }
}
