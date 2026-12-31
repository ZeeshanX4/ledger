<?php

namespace Ledger\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Ledger\Models\JournalEntry;

/**
 * @extends Factory<JournalEntry>
 */
class JournalEntryFactory extends Factory
{
    protected $model = JournalEntry::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entry_date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'description' => fake()->sentence(3),
            'reference' => null,
            'source_type' => null,
            'source_id' => null,
            'is_manual' => false,
            'created_by' => null,
        ];
    }

    public function on(string $date): static
    {
        return $this->state(fn (array $attributes) => ['entry_date' => $date]);
    }

    public function manual(): static
    {
        return $this->state(fn (array $attributes) => ['is_manual' => true]);
    }
}
