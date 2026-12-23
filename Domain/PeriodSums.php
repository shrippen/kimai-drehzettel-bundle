<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Enum\Catering;

/**
 * Sums of calculated days inside a period, in minutes and cents. AZV days add pay only.
 *
 * Weekly overtime comes from a whole calendar week, so does the pay that fills
 * a short week up to the weekly gage. Minutes and pay of both count
 * only in the period that holds the week's last worked day, so the sums of
 * two neighbouring months add up to those of their weeks:
 *
 *   Mon 30.3. - Sat 4.4.   March: two days   April: four days + weekly overtime
 */
final class PeriodSums
{
    /**
     * @param list<int> $tiers minutes per daily overtime tier
     * @param list<int> $weekly minutes per weekly overtime tier
     * @param int $short minutes paid beyond the work time of short days (TZ 5.2.4)
     */
    private function __construct(
        public readonly int $days,
        public readonly int $work,
        public readonly array $tiers,
        public readonly int $night,
        public readonly int $under,
        public readonly int $catering,
        public readonly array $weekly,
        public readonly int $cents,
        public readonly int $short = 0,
    ) {
    }

    public static function none(Ruleset $rules): self
    {
        return new self(0, 0, array_fill(0, \count($rules->dailyTiers), 0), 0, 0, 0, array_fill(0, \count($rules->weeklyTiers), 0), 0);
    }

    public static function ofWeek(WeekResult $week, Period $period, Ruleset $rules): self
    {
        $sums = self::none($rules);
        foreach ($week->days as $day) {
            if ($period->contains($day->begin)) {
                $sums = $sums->plus(self::ofDay($day));
            }
        }
        foreach ($week->azvDaysIn($period) as $day) {
            $sums = $sums->plus(new self(0, 0, [], 0, 0, 0, [], $day->cents ?? 0));
        }
        if (!self::ownsWeekly($week, $period)) {
            return $sums;
        }

        return $sums->plus(new self(0, 0, [], 0, 0, 0, self::minutes($week->weeklyShares), ($week->weeklyCents ?? 0) + $week->fillCents));
    }

    /**
     * @param list<WeekResult> $weeks
     */
    public static function ofWeeks(array $weeks, Period $period, Ruleset $rules): self
    {
        $sums = self::none($rules);
        foreach ($weeks as $week) {
            $sums = $sums->plus(self::ofWeek($week, $period, $rules));
        }

        return $sums;
    }

    // Whether the week's overtime counts in this period: the one with its last worked day.
    public static function ownsWeekly(WeekResult $week, Period $period): bool
    {
        return $week->days !== [] && $period->contains($week->days[array_key_last($week->days)]->begin);
    }

    // Overtime of all daily tiers together.
    public function surcharges(): int
    {
        return array_sum($this->tiers);
    }

    private static function ofDay(DayResult $day): self
    {
        return new self(1, $day->workMinutes, self::minutes($day->dailyShares), $day->nightMinutes, $day->underMinutes, $day->catering === Catering::YES ? 1 : 0, [], $day->amountCents ?? 0, $day->paidMinutes - $day->workMinutes);
    }

    private function plus(self $other): self
    {
        return new self(
            $this->days + $other->days,
            $this->work + $other->work,
            self::add($this->tiers, $other->tiers),
            $this->night + $other->night,
            $this->under + $other->under,
            $this->catering + $other->catering,
            self::add($this->weekly, $other->weekly),
            $this->cents + $other->cents,
            $this->short + $other->short,
        );
    }

    /**
     * @param list<int> $sums
     * @param list<int> $minutes a day without shares (a travel day) has none
     * @return list<int>
     */
    private static function add(array $sums, array $minutes): array
    {
        foreach ($minutes as $i => $value) {
            $sums[$i] += $value;
        }

        return $sums;
    }

    /**
     * @param list<Share> $shares
     * @return list<int>
     */
    private static function minutes(array $shares): array
    {
        return array_map(static fn (Share $share): int => $share->minutes, $shares);
    }
}
