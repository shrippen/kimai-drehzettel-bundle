<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

// An AZV day in a calculated week: free, paid like a day of the gage, no working time (TV FFS TZ 6.2, 6.3).
final class AzvDayPay
{
    /**
     * @param ?int $cents null without pay terms
     */
    public function __construct(
        public readonly \DateTimeImmutable $date,
        public readonly ?int $cents,
    ) {
    }
}
