<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\AzvDayPay;
use KimaiPlugin\DrehzettelBundle\Domain\DayResult;
use KimaiPlugin\DrehzettelBundle\Domain\Format;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Tier;
use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * Everything the month page shows: one row per calendar week with film or AZV days,
 * and the month's sums. The figures are those of the month PDF (PeriodSums).
 *
 * Values stay raw for Kimai's filters, as in WeekPageBuilder.
 */
class MonthPageBuilder
{
    public function __construct(
        private readonly FilmWeekService $weeks,
        private readonly EngagementService $engagements,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(Engagement $engagement, int $year, int $month): array
    {
        $zone = $engagement->getUser()->getDateTimezone();
        $period = Period::month($year, $month, $zone);
        $rules = $this->engagements->ruleset($engagement);
        $results = $this->weeks->period($engagement, $period->from, $period->endExclusive());
        $rows = $this->rows($results, $period, $rules);

        return [
            'engagement' => $engagement,
            'year' => (int) $period->from->format('Y'),
            'month' => (int) $period->from->format('n'),
            'first' => Format::calendarDate($period->from),
            'last' => Format::calendarDate($period->to),
            'previous' => $this->monthOf($period->from->modify('-1 month')),
            'next' => $this->monthOf($period->from->modify('+1 month')),
            'is_current' => $period->contains(new \DateTimeImmutable('today', $zone)),
            // The segment "week" leads to the first week that begins in the month.
            'week' => $this->weekOf($period->from->modify('-1 day')->modify('next monday')),
            'currency' => $engagement->getCurrency(),
            'has_pay' => $engagement->getGageCents() > 0,
            'has_weekly' => $rules->weeklyTiers !== [],
            'tiers' => array_map(static fn (Tier $t): float => Units::percent($t->basisPoints), $rules->dailyTiers),
            'night_percent' => Units::percent($rules->nightBasisPoints),
            'rows' => $rows,
            'split' => array_filter($rows, static fn (array $row): bool => $row['split']) !== [],
            'sums' => $this->values(PeriodSums::ofWeeks($results, $period, $rules)),
        ];
    }

    /**
     * @param list<WeekResult> $results
     * @return list<array<string, mixed>>
     */
    private function rows(array $results, Period $period, Ruleset $rules): array
    {
        $rows = [];
        foreach ($results as $week) {
            $days = array_values(array_filter($week->days, static fn (DayResult $d): bool => $period->contains($d->begin)));
            $free = $week->azvDaysIn($period);
            $dates = [...array_map(static fn (DayResult $d): \DateTimeImmutable => $d->begin->setTime(0, 0), $days), ...array_map(static fn (AzvDayPay $d): \DateTimeImmutable => $d->date, $free)];
            if ($dates === []) {
                continue;
            }
            $rows[] = [
                'week' => $this->weekOf(min($dates)),
                'date' => Format::calendarDate(min($dates)),
                'last' => Format::calendarDate(max($dates)),
                'split' => \count($dates) < \count($week->days) + \count($week->azvDays),
                'azv_days' => \count($free),
            ] + $this->values(PeriodSums::ofWeek($week, $period, $rules));
        }

        return $rows;
    }

    /**
     * Seconds and currency units for the template.
     *
     * @return array<string, mixed>
     */
    private function values(PeriodSums $sums): array
    {
        return [
            'days' => $sums->days,
            'work' => self::seconds($sums->work),
            'tiers' => array_map(self::seconds(...), $sums->tiers),
            'surcharges' => self::seconds($sums->surcharges()),
            'night' => self::seconds($sums->night),
            'under' => self::seconds($sums->under),
            'weekly' => self::seconds(array_sum($sums->weekly)),
            'pay' => Units::amount($sums->cents),
        ];
    }

    // Numbers instead of dates: Twig's date filter would convert them to the server's time zone.
    /** @return array{year: int, month: int} */
    private function monthOf(\DateTimeImmutable $date): array
    {
        return ['year' => (int) $date->format('Y'), 'month' => (int) $date->format('n')];
    }

    /** @return array{year: int, week: int} */
    private function weekOf(\DateTimeImmutable $date): array
    {
        return ['year' => (int) $date->format('o'), 'week' => (int) $date->format('W')];
    }

    private static function seconds(int $minutes): int
    {
        return $minutes * Units::SECONDS_PER_MINUTE;
    }
}
