<?php

namespace Ledger\Exceptions;

use RuntimeException;

/**
 * Something the ledger will not do, with a message to show as it is.
 */
class LedgerRefusal extends RuntimeException
{
    public static function accountHasEntries(): self
    {
        return new self('This account has entries against it, so it cannot be deleted. Switch it off instead.');
    }

    public static function accountHasChildren(): self
    {
        return new self('Move or delete the accounts underneath this one first.');
    }

    public static function accountIsMapped(): self
    {
        return new self('Something still maps to this account. Point it elsewhere first.');
    }

    public static function nothingToMove(): self
    {
        return new self('There are no hand-typed entries on this account to move.');
    }

    public static function entryFromDocument(): self
    {
        return new self('This entry came from a document. Change the document itself and it will repost.');
    }

    public static function noScheduler(): self
    {
        return new self('Nothing is set up to remind you of direct debits.');
    }

    public static function noCardTerms(): self
    {
        return new self('This account has no card payment terms, so there is no direct debit to add.');
    }
}
