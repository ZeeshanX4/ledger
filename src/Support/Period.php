<?php

namespace Ledger\Support;

use Carbon\CarbonImmutable;

/**
 * The days a report or a list covers, both ends included.
 */
final class Period
{
    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public function __construct(string $from, string $to)
    {
        $this->from = CarbonImmutable::parse($from)->startOfDay();
        $this->to = CarbonImmutable::parse($to)->startOfDay();
    }

    /**
     * @return array{from: string, to: string}
     */
    public function toArray(): array
    {
        return ['from' => $this->from->toDateString(), 'to' => $this->to->toDateString()];
    }
}
