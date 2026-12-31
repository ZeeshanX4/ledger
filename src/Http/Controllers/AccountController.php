<?php

namespace Ledger\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ledger\Actions\DeleteAccount;
use Ledger\Actions\MoveHandWrittenLines;
use Ledger\Actions\SaveAccount;
use Ledger\Actions\ScheduleDirectDebit;
use Ledger\Actions\UpdateAccountsTogether;
use Ledger\Contracts\SchedulesDirectDebits;
use Ledger\Enums\AccountType;
use Ledger\Exceptions\LedgerRefusal;
use Ledger\Http\Requests\AccountRequest;
use Ledger\Http\Requests\BulkAccountsRequest;
use Ledger\Http\Requests\MoveLinesRequest;
use Ledger\Http\Resources\AccountResource;
use Ledger\Models\Account;
use Ledger\Models\AccountMapping;
use Ledger\Reports\AccountActivity;
use Ledger\Reports\ChartOfAccounts;
use Ledger\Support\Money;
use Symfony\Component\HttpFoundation\Response;

/**
 * The chart of accounts: every account, editing them one at a time or
 * several at once, and moving hand-written lines between them.
 */
class AccountController
{
    /**
     * Every account with its rolled-up balance, the kinds in report order
     * with the next free code for each, and how many sources are unmapped.
     */
    public function index(Request $request, ChartOfAccounts $chart): JsonResponse
    {
        return response()->json([
            'data' => array_map(fn (array $row): array => [
                ...(new AccountResource($row['account']))->resolve($request),
                'balance' => Money::format($row['balance']),
                'mapped' => $row['mapped'],
            ], $chart->rows()),
            'types' => array_map(fn (AccountType $type): array => [
                'value' => $type->value,
                'label' => $type->label(),
                'hint' => $type->hint(),
                'suggested_code' => Account::suggestCode($type),
            ], AccountType::inReportOrder()),
            'unmapped' => count(AccountMapping::incompleteSourceKeys()),
            'can_schedule_direct_debits' => app()->bound(SchedulesDirectDebits::class),
        ]);
    }

    public function store(AccountRequest $request, SaveAccount $saveAccount): JsonResponse
    {
        return (new AccountResource($saveAccount->handle($request->validated())))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(AccountRequest $request, Account $account, SaveAccount $saveAccount): AccountResource
    {
        return new AccountResource($saveAccount->handle($request->validated(), $account));
    }

    /**
     * Switches it off, hiding it from pickers while its history stays, or back on.
     */
    public function toggle(Account $account): AccountResource
    {
        $account->update(['active' => ! $account->active]);

        return new AccountResource($account);
    }

    public function destroy(Account $account, DeleteAccount $deleteAccount): Response|JsonResponse
    {
        try {
            $deleteAccount->handle($account);
        } catch (LedgerRefusal $refusal) {
            return response()->json(['message' => $refusal->getMessage()], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }

    /**
     * Answers { updated }.
     */
    public function bulk(BulkAccountsRequest $request, UpdateAccountsTogether $update): JsonResponse
    {
        return response()->json(['updated' => $update->handle($request->accounts(), $request->changes())]);
    }

    /**
     * What sits on the account, split into hand-written lines that can move
     * and document lines that stay.
     */
    public function activity(Account $account, AccountActivity $activity): JsonResponse
    {
        $summary = $activity->of($account);
        $shape = fn (array $part): array => [
            'lines' => $part['lines'],
            'debits' => Money::format($part['debits']),
            'credits' => Money::format($part['credits']),
            'balance' => Money::format($part['balance']),
        ];

        return response()->json(['movable' => $shape($summary['movable']), 'staying' => $shape($summary['staying'])]);
    }

    /**
     * Answers { moved }, or a 409 when there is nothing hand-written to move.
     */
    public function move(MoveLinesRequest $request, Account $account, MoveHandWrittenLines $move): JsonResponse
    {
        try {
            $moved = $move->handle($account, $request->destination());
        } catch (LedgerRefusal $refusal) {
            return response()->json(['message' => $refusal->getMessage()], Response::HTTP_CONFLICT);
        }

        return response()->json(['moved' => $moved]);
    }

    /**
     * Puts a card's next direct debit on the calendar. Answers { due_date, task }.
     */
    public function directDebit(Account $account, ScheduleDirectDebit $schedule): JsonResponse
    {
        try {
            $scheduled = $schedule->handle($account);
        } catch (LedgerRefusal $refusal) {
            return response()->json(['message' => $refusal->getMessage()], Response::HTTP_CONFLICT);
        }

        return response()->json(['due_date' => $scheduled['due_date']->toDateString(), 'task' => $scheduled['task']], Response::HTTP_CREATED);
    }
}
