<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Ledger\Http\Requests\TemplateRequest;
use Ledger\Models\Account;
use Ledger\Models\MemorisedTransaction;
use Ledger\Support\Money;

/**
 * Memorised forms: listed by kind, saved under a name, and deleted.
 */
class TemplateController
{
    /**
     * Answers { data } for ?kind=, sorted by name.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['kind' => ['required', 'string', 'max:40']]);

        $templates = MemorisedTransaction::query()->ofKind($request->string('kind')->value())->orderBy('name')->get();

        return response()->json(['data' => $this->shaped($templates)]);
    }

    public function store(TemplateRequest $request): JsonResponse
    {
        $template = MemorisedTransaction::query()->updateOrCreate(
            ['kind' => $request->validated('kind'), 'name' => trim($request->validated('name'))],
            ['description' => $request->validated('description'), 'payload' => $request->validated('payload')],
        );

        return response()->json(['data' => $this->shaped(collect([$template]))[0]], $template->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(MemorisedTransaction $template): Response
    {
        $template->delete();

        return response()->noContent();
    }

    /**
     * Each template with its amount and the names of the accounts it uses.
     *
     * @param  Collection<int, MemorisedTransaction>  $templates
     * @return list<array<string, mixed>>
     */
    protected function shaped(Collection $templates): array
    {
        $names = Account::query()->whereIn('id', $templates->flatMap->accountIds()->unique())->pluck('name', 'id');

        return $templates->map(fn (MemorisedTransaction $template): array => [
            'id' => $template->id,
            'kind' => $template->kind,
            'name' => $template->name,
            'description' => $template->description,
            'amount' => Money::format($template->amount()),
            'accounts' => array_values(array_filter(array_map(fn (int $id): ?string => $names[$id] ?? null, $template->accountIds()))),
            'payload' => (object) $template->payload,
        ])->values()->all();
    }
}
