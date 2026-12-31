<?php

namespace Ledger\Actions;

use Carbon\CarbonImmutable;
use Ledger\Contracts\SchedulesDirectDebits;
use Ledger\Exceptions\LedgerRefusal;
use Ledger\Models\Account;
use Ledger\Services\Ledger;

/**
 * Hands a credit card's next direct debit, with what the card owes today,
 * to whatever the application uses to remind people. Nothing is posted.
 */
class ScheduleDirectDebit
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * @return array{due_date: CarbonImmutable, task: string}
     */
    public function handle(Account $account): array
    {
        if (! app()->bound(SchedulesDirectDebits::class)) {
            throw LedgerRefusal::noScheduler();
        }

        $date = $account->directDebitDate();

        if ($date === null) {
            throw LedgerRefusal::noCardTerms();
        }

        $balance = $this->ledger->balance($account);
        $task = 'Direct debit — '.$account->name;

        if ($balance > 0) {
            $task .= ' (£'.number_format($balance, 2).')';
        }

        app(SchedulesDirectDebits::class)->schedule($account, $date, $task);

        return ['due_date' => $date, 'task' => $task];
    }
}
