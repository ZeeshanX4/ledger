<?php

namespace Ledger\Support;

/**
 * Money as the API sends it: a two-decimal string, so no float rounding
 * can creep in on the way to the screen.
 */
final class Money
{
    public static function format(float|int|string|null $amount): string
    {
        return number_format(round((float) $amount, 2), 2, '.', '');
    }
}
