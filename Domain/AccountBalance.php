<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

// Overtime time account (TimeAccount) of one engagement up to a date, included in the pay.
final class AccountBalance
{
    /**
     * @param \DateTimeImmutable $until last counted day, inclusive
     * @param ?int $cents its value, null where the tariff leaves it open or there is no gage
     */
    public function __construct(
        public readonly \DateTimeImmutable $until,
        public readonly int $minutes,
        public readonly ?int $cents,
    ) {
    }
}
