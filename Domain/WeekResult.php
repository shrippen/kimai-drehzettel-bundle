<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

final class WeekResult
{
    /**
     * @param list<DayResult> $days
     * @param list<Share> $weeklyShares one per weekly tier
     * @param int $fillMinutes paid without work, up to the full weekly gage
     * @param int $fillCents their pay, included in $totalCents
     */
    public function __construct(
        public readonly array $days,
        public readonly array $weeklyShares,
        public readonly int $weeklyPoolMinutes,
        public readonly int $workMinutes,
        public readonly int $nightMinutes,
        public readonly ?int $weeklyCents,
        public readonly ?int $totalCents,
        public readonly int $fillMinutes = 0,
        public readonly int $fillCents = 0,
    ) {
    }
}
