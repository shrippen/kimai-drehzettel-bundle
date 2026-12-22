<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\AccountBalance;
use KimaiPlugin\DrehzettelBundle\Domain\TimeAccount;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * Overtime time account of an engagement (Domain\TimeAccount), summed from its first week on.
 * A week counts whole, once its last worked day is reached, like weekly overtime in PeriodSums.
 */
class TimeAccountService
{
    public function __construct(
        private readonly FilmWeekService $weeks,
        private readonly EngagementService $engagements,
    ) {
    }

    /**
     * @param \DateTimeImmutable $to end, exclusive
     * @param ?WeekResult $last the week before $to when it is calculated already, e.g. with unsaved input
     */
    public function balance(Engagement $engagement, \DateTimeImmutable $to, ?WeekResult $last = null): ?AccountBalance
    {
        if (!$this->applies($engagement)) {
            return null;
        }

        $from = new \DateTimeImmutable($engagement->getValidFrom()->format('Y-m-d'), $engagement->getUser()->getDateTimezone());
        $end = $last === null ? $to : $to->modify('-7 days');
        $weeks = $from < $end ? $this->weeks->period($engagement, $from, $end) : [];
        if ($last !== null) {
            $weeks[] = $last;
        }

        return $this->ofWeeks($engagement, $weeks, $to);
    }

    /**
     * @param list<WeekResult> $weeks every week of the engagement before $to
     */
    public function ofWeeks(Engagement $engagement, array $weeks, \DateTimeImmutable $to): ?AccountBalance
    {
        if (!$this->applies($engagement)) {
            return null;
        }

        $rules = $this->engagements->ruleset($engagement);
        $done = array_filter($weeks, static fn (WeekResult $w): bool => $w->days !== [] && $w->days[array_key_last($w->days)]->begin < $to);
        $minutes = TimeAccount::minutes($done, $rules);

        return new AccountBalance($to->modify('-1 day'), $minutes, TimeAccount::valueCents($minutes, $this->engagements->terms($engagement), $rules));
    }

    private function applies(Engagement $engagement): bool
    {
        return TimeAccount::appliesTo($engagement->getRulesetName(), $engagement->getPayKind());
    }
}
