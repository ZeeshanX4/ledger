<?php

namespace Ledger\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Ledger\Database\Factories\AccountMappingFactory;
use Ledger\Support\MappingSources;

/**
 * One operational thing, pointed at the accounts it lands in.
 */
class AccountMapping extends Model
{
    /** @use HasFactory<AccountMappingFactory> */
    use HasFactory;

    protected static function newFactory(): AccountMappingFactory
    {
        return AccountMappingFactory::new();
    }

    protected $fillable = [
        'source_key',
        'debit_account_id',
        'credit_account_id',
    ];

    /** @return BelongsTo<Account, $this> */
    public function debitAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'debit_account_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'credit_account_id');
    }

    /**
     * The single account, for sources that only name one - the system
     * accounts, which are stored on the debit side by convention.
     */
    public function account(): ?Account
    {
        return $this->debitAccount ?? $this->creditAccount;
    }

    /**
     * Whether every side this source asks for has been filled in.
     *
     * An incomplete mapping is not an error, it is just work not done
     * yet - the mapping screen lists them so nothing posts into a hole.
     */
    public function isComplete(): bool
    {
        $definition = MappingSources::find($this->source_key);

        if ($definition === null) {
            return false;
        }

        if ($definition['debit'] !== null && $this->debit_account_id === null) {
            return false;
        }

        return ! ($definition['credit'] !== null && $this->credit_account_id === null);
    }

    /**
     * Every mapping keyed by source, for posting rules to look up without
     * a query per line.
     *
     * @return Collection<string, AccountMapping>
     */
    public static function lookup(): Collection
    {
        return static::query()->get()->keyBy('source_key');
    }

    /**
     * Source keys that still need an account choosing.
     *
     * @return array<int, string>
     */
    public static function incompleteSourceKeys(): array
    {
        $mappings = static::lookup();

        return collect(MappingSources::all())
            ->keys()
            ->reject(fn (string $key) => $mappings->has($key) && $mappings[$key]->isComplete())
            ->values()
            ->all();
    }
}
