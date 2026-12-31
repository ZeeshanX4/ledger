<?php

namespace Ledger\Actions;

use Ledger\Models\AccountMapping;
use Ledger\Services\Ledger;
use Ledger\Support\MappingSources;

/**
 * Points each posting source at its accounts. Unknown sources are ignored;
 * the answer is how many sources still have no account.
 */
class SaveMappings
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * @param  array<string, array{debit: int|null, credit: int|null}>  $mappings
     */
    public function handle(array $mappings): int
    {
        foreach ($mappings as $key => $accounts) {
            if (! MappingSources::exists($key)) {
                continue;
            }

            AccountMapping::updateOrCreate(
                ['source_key' => $key],
                [
                    'debit_account_id' => $accounts['debit'] ?? null ?: null,
                    'credit_account_id' => $accounts['credit'] ?? null ?: null,
                ]
            );
        }

        $this->ledger->forgetMappings();

        return count(AccountMapping::incompleteSourceKeys());
    }
}
