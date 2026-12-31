<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Ledger\Actions\PostHandWrittenEntry;
use Ledger\Actions\ReverseEntry;
use Ledger\Exceptions\LedgerRefusal;
use Ledger\Http\Requests\JournalEntryRequest;
use Ledger\Http\Requests\JournalIndexRequest;
use Ledger\Http\Resources\JournalEntryResource;
use Ledger\Models\JournalEntry;
use Ledger\Models\JournalLine;
use Ledger\Support\AccountPicker;
use Ledger\Support\Money;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The journal: every entry in the ledger, entries written by hand, and
 * reversing or deleting any of them.
 */
class JournalController
{
    /**
     * A page of entries, totals for the whole filtered period, and the
     * chart grouped for the entry form's account pickers.
     */
    public function index(JournalIndexRequest $request, AccountPicker $picker): JsonResponse
    {
        $entries = $request->sorted()->with('lines.account', 'source', 'creator')->paginate(20);
        $period = $request->period();

        return response()->json([
            'data' => JournalEntryResource::collection($entries->items())->resolve($request),
            'meta' => [
                'page' => $entries->currentPage(),
                'last_page' => $entries->lastPage(),
                'per_page' => $entries->perPage(),
                'total' => $entries->total(),
            ],
            'totals' => [
                'entries' => $request->filtered()->count(),
                'manual' => $request->filtered()->where('is_manual', true)->count(),
                'debits' => Money::format(JournalLine::query()->whereIn('journal_entry_id', $request->filtered()->select('id'))->sum('debit')),
            ],
            'period' => $period->toArray(),
            'filters' => $request->filters(),
            'accounts' => $this->accountGroups($picker),
        ]);
    }

    public function store(JournalEntryRequest $request, PostHandWrittenEntry $post): JsonResponse
    {
        return $this->posting(fn (): JournalEntry => $post->handle($request->validated()), Response::HTTP_CREATED);
    }

    /**
     * Replaces a hand-written entry whole. A derived one is changed through its document.
     */
    public function update(JournalEntryRequest $request, JournalEntry $entry, PostHandWrittenEntry $post): JsonResponse
    {
        return $this->posting(fn (): JournalEntry => $post->handle($request->validated(), $entry));
    }

    /**
     * Posts the opposite, dated today.
     */
    public function reverse(JournalEntry $entry, ReverseEntry $reverse): JsonResponse
    {
        return $this->posting(fn (): JournalEntry => $reverse->handle($entry->load('lines')), Response::HTTP_CREATED);
    }

    /**
     * Deletes a hand-written entry, or the document a derived one came from
     * with everything it posted. Answers { deleted } naming which.
     */
    public function destroy(JournalEntry $entry): JsonResponse
    {
        $label = $entry->sourceLabel();
        $entry->deleteWithSource();

        return response()->json(['deleted' => Str::ucfirst($label)]);
    }

    /**
     * Runs a posting, turning the ledger's refusals (a closed period, a
     * heading) into a 409 with its message.
     */
    protected function posting(callable $post, int $status = Response::HTTP_OK): JsonResponse
    {
        try {
            $entry = $post();
        } catch (LedgerRefusal|RuntimeException $refusal) {
            return response()->json(['message' => $refusal->getMessage()], Response::HTTP_CONFLICT);
        }

        return (new JournalEntryResource($entry->load('lines.account', 'source', 'creator')))->response()->setStatusCode($status);
    }

    /**
     * The postable accounts grouped under their headings, each with its code.
     *
     * @return list<array{label: string, options: list<array{id: int, code: string, name: string}>}>
     */
    protected function accountGroups(AccountPicker $picker): array
    {
        return array_map(fn (array $group): array => [
            'label' => $group['label'],
            'options' => array_map(fn (array $option): array => [
                'id' => (int) $option['id'],
                'code' => (string) ($option['code'] ?? ''),
                'name' => (string) $option['label'],
            ], $group['options']),
        ], $picker->chartOfAccounts());
    }
}
