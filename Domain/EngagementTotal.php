<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

// What an engagement has brought in so far, see Service\EngagementTotals.
final class EngagementTotal
{
    public function __construct(
        public readonly PeriodSums $sums,
        public readonly ?AccountBalance $account,
    ) {
    }
}
