<?php

namespace Ledger\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Casts a DATE column to a Carbon date and, crucially, writes it back as
 * a plain 'Y-m-d' string.
 *
 * Laravel's built-in 'date' cast stores through the model's $dateFormat,
 * which is 'Y-m-d H:i:s' - so a DATE column ends up holding
 * "2026-07-01 00:00:00". MySQL hides that by truncating on write, but
 * SQLite keeps it verbatim, and then every comparison against a plain
 * 'Y-m-d' silently misses:
 *
 *   - whereBetween(...,[$from, $to]) drops everything on the final day
 *   - unique validation passes, then the insert hits the unique index
 *   - updateOrCreate never matches, so it duplicates instead of updating
 *
 * Storing date-only makes all three behave, on either driver.
 *
 * @implements CastsAttributes<Carbon, Carbon|string>
 */
class DateOnly implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->startOfDay();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value)->toDateString();
    }
}
