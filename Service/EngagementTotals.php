<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * What an engagement has brought in so far: the sum of its week pages up to
 * the current week, or up to its last day when that comes first.
 */
class EngagementTotals
{
    public function __construct(
        private readonly FilmWeekService $weeks,
        private readonly EngagementService $engagements,
    ) {
    }

    public function current(Engagement $engagement): PeriodSums
    {
        $rules = $this->engagements->ruleset($engagement);
        $zone = $engagement->getUser()->getDateTimezone();
        $from = $this->midnight($engagement->getValidFrom(), $zone);
        $to = (new \DateTimeImmutable('today', $zone))->modify('sunday this week');
        if ($engagement->endsBefore($to)) {
            $to = $this->midnight($engagement->getValidTo(), $zone);
        }
        if ($to < $from) {
            return PeriodSums::none($rules);
        }

        $period = Period::range($from, $to);

        return PeriodSums::ofWeeks($this->weeks->period($engagement, $period->from, $period->endExclusive()), $period, $rules);
    }

    private function midnight(\DateTimeImmutable $date, \DateTimeZone $zone): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d'), $zone);
    }
}
