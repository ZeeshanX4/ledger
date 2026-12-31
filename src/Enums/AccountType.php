<?php

namespace Ledger\Enums;

/**
 * The five kinds of account, which between them decide almost everything
 * else: which way a balance runs, which report an account belongs to, and
 * what its code starts with.
 */
enum AccountType: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Income = 'income';
    case Expense = 'expense';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Assets',
            self::Liability => 'Liabilities',
            self::Equity => 'Equity',
            self::Income => 'Income',
            self::Expense => 'Expenses',
        };
    }

    /**
     * Plain-language description, shown on the accounts screen so the
     * choice does not need any accounting background.
     */
    public function hint(): string
    {
        return match ($this) {
            self::Asset => 'Things you have or are owed - bank accounts, cash in the till, money from card providers',
            self::Liability => 'Things you owe - supplier bills, wages not yet paid, tax due',
            self::Equity => 'What the business is worth to its owner',
            self::Income => 'Money earned - sales through each till and platform',
            self::Expense => 'Money spent running the business - rent, stock, wages, fees',
        };
    }

    /**
     * Whether a debit increases this kind of account.
     *
     * Assets and expenses grow on the debit side; everything else grows
     * on the credit side. This is the one piece of accounting arithmetic
     * the rest of the system defers to.
     */
    public function isDebitNormal(): bool
    {
        return match ($this) {
            self::Asset, self::Expense => true,
            self::Liability, self::Equity, self::Income => false,
        };
    }

    /**
     * Balance sheet accounts carry forward forever; profit and loss
     * accounts only mean anything within a period.
     */
    public function isBalanceSheet(): bool
    {
        return match ($this) {
            self::Asset, self::Liability, self::Equity => true,
            self::Income, self::Expense => false,
        };
    }

    public function isProfitAndLoss(): bool
    {
        return ! $this->isBalanceSheet();
    }

    /**
     * The block of codes this type owns, used to suggest the next free
     * code when an account is created.
     *
     * @return array{int, int}
     */
    public function codeRange(): array
    {
        return match ($this) {
            self::Asset => [1000, 1999],
            self::Liability => [2000, 2999],
            self::Equity => [3000, 3999],
            self::Income => [4000, 4999],
            self::Expense => [5000, 9999],
        };
    }

    public function colour(): string
    {
        return match ($this) {
            self::Asset => 'text-success',
            self::Liability => 'text-danger',
            self::Equity => 'text-muted',
            self::Income => 'text-success',
            self::Expense => 'text-danger',
        };
    }

    /**
     * @return array<int, self>
     */
    public static function inReportOrder(): array
    {
        return [self::Asset, self::Liability, self::Equity, self::Income, self::Expense];
    }
}
