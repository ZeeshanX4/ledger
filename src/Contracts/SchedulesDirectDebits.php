<?php

namespace Ledger\Contracts;

use Carbon\CarbonImmutable;
use Ledger\Models\Account;

/**
 * Puts a credit card's next direct debit somewhere it will be seen, such as
 * a calendar. Optional: with nothing bound, the screens offer no button.
 */
interface SchedulesDirectDebits
{
    public function schedule(Account $account, CarbonImmutable $due, string $task): void;
}
