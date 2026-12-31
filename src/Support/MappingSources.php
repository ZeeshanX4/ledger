<?php

namespace Ledger\Support;

use Closure;
use Ledger\Enums\AccountType;

/**
 * Everything that posts to the ledger through a mapping rather than naming
 * an account itself.
 *
 * The ledger knows none of these in advance: the application registers
 * them, usually in a service provider. A source can be a fixed list or a
 * closure, so a list worked out from configuration (one source per till,
 * say) is read when it is needed rather than when the app boots.
 *
 * Each source declares which sides it uses and what to call them, so the
 * mapping screen can ask "where does this money land?" instead of asking
 * for a debit account.
 *
 * @phpstan-type SourceDefinition array{
 *     key: string,
 *     label: string,
 *     group: string,
 *     hint: ?string,
 *     debit: ?string,
 *     credit: ?string,
 *     debit_types: array<int, AccountType>,
 *     credit_types: array<int, AccountType>,
 * }
 */
class MappingSources
{
    /** @var list<array<string, SourceDefinition>|Closure(): array<string, SourceDefinition>> */
    protected static array $registered = [];

    /**
     * Adds sources, keyed by source key, or a closure that answers them.
     *
     * @param  array<string, SourceDefinition>|Closure(): array<string, SourceDefinition>  $sources
     */
    public static function register(array|Closure $sources): void
    {
        static::$registered[] = $sources;
    }

    /**
     * Forgets every registered source, for tests.
     */
    public static function flush(): void
    {
        static::$registered = [];
    }

    /**
     * @return array<string, SourceDefinition>
     */
    public static function all(): array
    {
        $all = [];

        foreach (static::$registered as $sources) {
            $all = array_merge($all, $sources instanceof Closure ? $sources() : $sources);
        }

        return $all;
    }

    /**
     * Sources arranged under their headings, for the mapping screen.
     *
     * @return array<string, array<string, SourceDefinition>>
     */
    public static function grouped(): array
    {
        $grouped = [];

        foreach (static::all() as $key => $definition) {
            $grouped[$definition['group']][$key] = $definition;
        }

        return $grouped;
    }

    /**
     * @return SourceDefinition|null
     */
    public static function find(string $key): ?array
    {
        return static::all()[$key] ?? null;
    }

    public static function exists(string $key): bool
    {
        return static::find($key) !== null;
    }

    public static function label(string $key): string
    {
        $definition = static::find($key);

        return $definition ? $definition['group'].' · '.$definition['label'] : $key;
    }

    /**
     * A source that names one account of the given kinds, such as where
     * unpaid bills sit.
     *
     * @param  array<int, AccountType>  $types
     * @return SourceDefinition
     */
    public static function single(string $key, string $label, string $group, ?string $hint, array $types): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'group' => $group,
            'hint' => $hint,
            'debit' => 'Account',
            'credit' => null,
            'debit_types' => $types,
            'credit_types' => [],
        ];
    }
}
