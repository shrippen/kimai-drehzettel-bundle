<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\EngagementTotal;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use Psr\Log\LoggerInterface;

/**
 * What an engagement has brought in so far: the sum of its week pages up to
 * the current week, or up to its last day when that comes first.
 */
class EngagementTotals
{
    public function __construct(
        private readonly FilmWeekService $weeks,
        private readonly EngagementService $engagements,
        private readonly TimeAccountService $accounts,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Totals by engagement id. One that cannot be calculated (e.g. rules with a
     * weekly gage for 0 hours) is logged and null, the others still show.
     *
     * @param list<Engagement> $engagements
     * @return array<int, ?EngagementTotal>
     */
    public function all(array $engagements): array
    {
        $sums = [];
        foreach ($engagements as $engagement) {
            try {
                $sums[$engagement->getId()] = $this->current($engagement);
            } catch (\Throwable $e) {
                $this->logger->error('Drehzettel: totals of engagement {id} failed: {error}', ['id' => $engagement->getId(), 'error' => $e->getMessage()]);
                $sums[$engagement->getId()] = null;
            }
        }

        return $sums;
    }

    public function current(Engagement $engagement): EngagementTotal
    {
        $rules = $this->engagements->ruleset($engagement);
        $zone = $engagement->getUser()->getDateTimezone();
        $from = $this->midnight($engagement->getValidFrom(), $zone);
        $to = (new \DateTimeImmutable('today', $zone))->modify('sunday this week');
        if ($engagement->endsBefore($to)) {
            $to = $this->midnight($engagement->getValidTo(), $zone);
        }
        if ($to < $from) {
            return new EngagementTotal(PeriodSums::none($rules), $this->accounts->ofWeeks($engagement, [], $from));
        }

        $period = Period::range($from, $to);

        $weeks = $this->weeks->period($engagement, $period->from, $period->endExclusive());

        return new EngagementTotal(PeriodSums::ofWeeks($weeks, $period, $rules), $this->accounts->ofWeeks($engagement, $weeks, $period->endExclusive()));
    }

    private function midnight(\DateTimeImmutable $date, \DateTimeZone $zone): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d'), $zone);
    }
}
