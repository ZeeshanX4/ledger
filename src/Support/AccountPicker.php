<?php

namespace Ledger\Support;

use Illuminate\Support\Collection;
use Ledger\Enums\AccountType;
use Ledger\Models\Account;
use Ledger\Services\Ledger;

/**
 * Builds grouped option lists for the searchable picker, with the balance
 * of each account alongside where one is worth seeing.
 *
 * The figure is always a cash point of view - debits minus credits - so a
 * single colour convention holds everywhere the picker is used: an
 * account you hold reads positive and green, a card or a bill you owe
 * reads negative and red, because paying from it puts you further down.
 */
class AccountPicker
{
    public function __construct(protected Ledger $ledger) {}

    /**
     * Where money can be paid from, split into what you hold and what you
     * owe. A credit card sits with what you owe and reads negative.
     *
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    public function paymentAccounts(): array
    {
        $totals = $this->ledger->totalsByAccount();

        $bank = [];
        $cards = [];

        foreach ($this->accounts()->where('is_payment_account', true) as $account) {
            $option = $this->option($account, $totals, withBalance: true);

            if ($account->type === AccountType::Liability) {
                $cards[] = $option;
            } else {
                $bank[] = $option;
            }
        }

        return $this->nonEmpty([
            ['label' => 'Bank & cash', 'options' => $bank],
            ['label' => 'Credit cards', 'options' => $cards],
        ]);
    }

    /**
     * Expense accounts, grouped under their headings. No figure alongside:
     * what a category has cost so far is not what is being chosen here.
     *
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    public function expenseCategories(): array
    {
        return $this->ofTypes([AccountType::Expense]);
    }

    /**
     * Postable accounts of the given kinds, grouped under their headings.
     *
     * No figure alongside: this is for the setup screens, where an
     * account is being pointed at rather than paid from, and what it
     * happens to stand at today says nothing about whether it is the
     * right one.
     *
     * @param  array<int, AccountType>  $types
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    public function ofTypes(array $types): array
    {
        return $this->byHeading(
            $this->accounts()->whereIn('type', $types),
            [],
            withBalance: false,
        );
    }

    /**
     * What a bank payment can be for, grouped by heading. A balance shows
     * only where it means something - a liability being paid down, or
     * another account money can sit in - and never on an expense category.
     *
     * @param  array<int, AccountType>  $types
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    public function spendTargets(array $types): array
    {
        $totals = $this->ledger->totalsByAccount();
        $accounts = $this->accounts()->whereIn('type', $types);

        $groups = [];

        foreach ($accounts as $account) {
            $heading = $account->parent?->name ?? $account->type->label();
            $showBalance = in_array($account->type, [AccountType::Asset, AccountType::Liability], true);

            $groups[$heading][] = $this->option($account, $totals, $showBalance);
        }

        return $this->groupsFrom($groups);
    }

    /**
     * Every postable account, grouped by heading, for a general chooser
     * such as a journal line, with what each one stands at alongside.
     *
     * The balance is the point of showing it here: writing an entry by
     * hand is where somebody is correcting or squaring something off,
     * and the figure being corrected is the one thing they would
     * otherwise have to leave the screen to look up.
     *
     * Same cash point of view as everywhere else, so a card owed £340
     * reads -£340 here exactly as it does on a payment picker. An income
     * account, growing on the credit side, reads negative for the same
     * reason - it is a source of money, not a store of it.
     *
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    public function chartOfAccounts(): array
    {
        return $this->byHeading($this->accounts(), $this->ledger->totalsByAccount(), withBalance: true);
    }

    /**
     * @return Collection<int, Account>
     */
    protected function accounts(): Collection
    {
        return Account::query()->active()->postable()->with('parent')->orderBy('code')->get();
    }

    /**
     * @param  Collection<int, Account>  $accounts
     * @param  array<int, array{debits: float, credits: float}>  $totals
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    protected function byHeading(Collection $accounts, array $totals, bool $withBalance): array
    {
        $groups = [];

        foreach ($accounts as $account) {
            $heading = $account->parent?->name ?? $account->type->label();
            $groups[$heading][] = $this->option($account, $totals, $withBalance);
        }

        return $this->groupsFrom($groups);
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $groups
     * @return array<int, array{label: string, options: array<int, array<string, mixed>>}>
     */
    protected function groupsFrom(array $groups): array
    {
        return $this->nonEmpty(
            collect($groups)
                ->map(fn (array $options, string $label) => ['label' => $label, 'options' => $options])
                ->values()
                ->all()
        );
    }

    /**
     * @param  array<int, array{debits: float, credits: float}>  $totals
     * @return array<string, mixed>
     */
    protected function option(Account $account, array $totals, bool $withBalance): array
    {
        $option = [
            'id' => $account->id,
            'label' => $account->name,
            'code' => $account->code,
        ];

        if ($withBalance) {
            $row = $totals[$account->id] ?? ['debits' => 0, 'credits' => 0];
            $option['amount'] = round($row['debits'] - $row['credits'], 2);
        }

        return $option;
    }

    /**
     * @param  array<int, array{label: string, options: array<int, mixed>}>  $groups
     * @return array<int, array{label: string, options: array<int, mixed>}>
     */
    protected function nonEmpty(array $groups): array
    {
        return array_values(array_filter($groups, fn (array $group) => $group['options'] !== []));
    }
}
