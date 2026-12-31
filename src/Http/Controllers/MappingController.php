<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Ledger\Actions\SaveMappings;
use Ledger\Enums\AccountType;
use Ledger\Http\Requests\MappingsRequest;
use Ledger\Models\Account;
use Ledger\Models\AccountMapping;
use Ledger\Support\MappingSources;

/**
 * Where each posting source the application registered lands in the chart.
 */
class MappingController
{
    public function index(): JsonResponse
    {
        return response()->json($this->screen());
    }

    /**
     * Saves every mapping and answers the screen again.
     */
    public function update(MappingsRequest $request, SaveMappings $saveMappings): JsonResponse
    {
        $saveMappings->handle($request->validated('mappings'));

        return response()->json($this->screen());
    }

    /**
     * @return array{groups: list<array<string, mixed>>, accounts: list<array<string, mixed>>, unmapped: list<string>}
     */
    protected function screen(): array
    {
        $existing = AccountMapping::lookup();
        $types = fn (array $kinds): array => array_map(fn (AccountType $type): string => $type->value, $kinds);
        $groups = [];

        foreach (MappingSources::grouped() as $heading => $sources) {
            $groups[] = [
                'label' => $heading,
                'sources' => array_values(array_map(fn (array $source): array => [
                    'key' => $source['key'],
                    'label' => $source['label'],
                    'hint' => $source['hint'],
                    'debit' => $source['debit'],
                    'credit' => $source['credit'],
                    'debit_types' => $types($source['debit_types']),
                    'credit_types' => $types($source['credit_types']),
                    'debit_account_id' => $existing->get($source['key'])?->debit_account_id,
                    'credit_account_id' => $existing->get($source['key'])?->credit_account_id,
                ], $sources)),
            ];
        }

        $accounts = Account::query()->active()->postable()->orderBy('code')->get();

        return [
            'groups' => $groups,
            'accounts' => $accounts->map(fn (Account $account): array => [
                'id' => $account->id,
                'code' => (string) $account->code,
                'name' => $account->name,
                'type' => $account->type->value,
            ])->all(),
            'unmapped' => array_values(AccountMapping::incompleteSourceKeys()),
        ];
    }
}
