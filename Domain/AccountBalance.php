<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

// Overtime time account (TimeAccount) of one engagement up to a date.
final class AccountBalance
{
    /**
     * @param \DateTimeImmutable $until last counted day, inclusive
     * @param ?int $cents its value, null where the tariff leaves it open or there is no gage
     * @param int $unpaidMinutes the part of $minutes the pay does not hold (TimeAccount)
     */
    public function __construct(
        public readonly \DateTimeImmutable $until,
        public readonly int $minutes,
        public readonly ?int $cents,
        public readonly int $unpaidMinutes = 0,
    ) {
    }
}
