<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\DayResult;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Share;
use KimaiPlugin\DrehzettelBundle\Domain\Tiers;
use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

/**
 * One calendar week: days plus weekly overtime.
 *
 *   pool = max(0, regular - base) + pooled days
 *
 * regular: counted minutes of days 1-5 (daily overtime excluded)
 * base:    first weekly tier, TV FFS 50 h
 * pooled:  6th and 7th day when the rules give them no fixed surcharge
 *
 * Day N counts working days only. Travel time is paid like work time without
 * surcharges and is no working time (TV FFS 12.1), so a travel day neither
 * advances N nor feeds the pool:
 *
 *   Mon travel, Tue-Sun shooting -> Tue = day 1 ... Sun = day 6
 *
 * Ruleset option TravelDays::COUNTED makes travel days count for both:
 *
 *   Mon travel, Tue-Sun shooting -> Mon = day 1 ... Sun = day 7
 *
 * The pool runs through the weekly tiers: TV FFS 25 % for 5 h, then 50 %.
 *
 * A weekly gage covers a five-day week whatever its hours (TV FFS 5.3.1), so
 * a short one is filled up to the gage's hours:
 *
 *   5 x 8 h, gage for 50 h -> 40 h worked + 10 h filled
 *
 * The 6th and 7th day are paid on top (TV FFS 5.4.3.1).
 */
class WeekCalculator
{
    private const DATE_FORMAT = 'Y-m-d';
    private const WEEK_FORMAT = 'o-W';

    // TZ 5.3.1: "Die 12. Tagesarbeitsstunde ist mit Minderstunden [...] nicht verrechenbar."
    private const OFFSET_LIMIT_MINUTES = 11 * Units::MINUTES_PER_HOUR;

    // A gage for 40 h holds no further hours: those over 8 a day come on top (TZ 5.4.4.1, 5.4.4.2).
    private const REGULAR_WEEK_HOURS = 40;
    private const REGULAR_DAY_MINUTES = 8 * Units::MINUTES_PER_HOUR;

    public function __construct(
        private readonly DayCalculator $days,
        private readonly PayCalculator $pay,
    ) {
    }

    /**
     * @param list<DayInput> $inputs entries of one ISO calendar week
     */
    public function calc(array $inputs, Ruleset $rules, ?PayTerms $terms): WeekResult
    {
        usort($inputs, static fn (DayInput $a, DayInput $b): int => $a->begin <=> $b->begin);
        $this->validate($inputs);

        $days = [];
        $worked = 0;
        foreach ($inputs as $input) {
            // A travel day that does not count shows the number the next working day gets.
            $counted = $rules->countsAsDay($input->type) ? ++$worked : $worked + 1;
            $days[] = $this->days->calc($input, $rules, $terms, $input->productionDay ?? $counted);
        }

        $pool = $this->poolMinutes($days, $rules);
        $shares = $this->weeklyShares($pool, $rules);
        $weeklyCents = $terms === null ? null : $this->weeklyCents($shares, $terms, $rules);

        $fill = $terms === null ? 0 : $this->fillMinutes($days, $terms, $rules);
        $fillCents = $fill === 0 ? 0 : $this->pay->timeCents($fill, $terms, $rules);

        return new WeekResult(
            days: $days,
            weeklyShares: $shares,
            weeklyPoolMinutes: $pool,
            workMinutes: array_sum(array_map(static fn (DayResult $d): int => $d->workMinutes, $days)),
            nightMinutes: array_sum(array_map(static fn (DayResult $d): int => $d->nightMinutes, $days)),
            weeklyCents: $weeklyCents,
            totalCents: $terms === null ? null : $weeklyCents + $fillCents + $this->dayCents($days),
            fillMinutes: $fill,
            fillCents: $fillCents,
        );
    }

    /**
     * @param list<DayInput> $inputs
     */
    private function validate(array $inputs): void
    {
        $seenDays = [];
        $weeks = [];
        foreach ($inputs as $input) {
            $seenDays[$input->begin->format(self::DATE_FORMAT)] = true;
            $weeks[$input->begin->format(self::WEEK_FORMAT)] = true;
        }

        if (count($seenDays) !== count($inputs)) {
            throw new \InvalidArgumentException('Two entries on one day. One shooting day is one entry.');
        }
        if (count($weeks) > 1) {
            throw new \InvalidArgumentException('Entries span more than one calendar week.');
        }
    }

    /**
     * @param list<DayResult> $days
     */
    private function poolMinutes(array $days, Ruleset $rules): int
    {
        if ($rules->weeklyTiers === []) {
            return 0;
        }

        $regular = 0;
        $pooled = 0;
        foreach ($days as $day) {
            if (!$rules->countsAsDay($day->dayType)) {
                continue;
            }
            if ($day->dayNumber <= Units::WEEK_WORKDAYS) {
                $regular += $day->countedMinutes;
                continue;
            }

            // 6th/7th day with a fixed surcharge is paid on its own, not pooled.
            if ($day->dayCountShare === null) {
                $pooled += $day->countedMinutes;
            }
        }

        return max(0, $regular - $rules->weeklyTiers[0]->afterMinutes) + $pooled;
    }

    /**
     * Minutes missing to the weekly gage's hours in a week of five working days or more.
     * The first five count, whatever number a day got by hand.
     *
     * @param list<DayResult> $days
     */
    private function fillMinutes(array $days, PayTerms $terms, Ruleset $rules): int
    {
        $working = \array_slice(array_filter($days, static fn (DayResult $d): bool => $rules->countsAsDay($d->dayType)), 0, Units::WEEK_WORKDAYS);
        if ($terms->kind !== PayKind::WEEKLY || \count($working) < Units::WEEK_WORKDAYS) {
            return 0;
        }

        $limit = $rules->weeklyGageHours > self::REGULAR_WEEK_HOURS ? self::OFFSET_LIMIT_MINUTES : self::REGULAR_DAY_MINUTES;
        $offset = array_sum(array_map(static fn (DayResult $d): int => min($d->workMinutes, $limit), $working));

        return max(0, $rules->weeklyGageHours * Units::MINUTES_PER_HOUR - $offset);
    }

    /**
     * @return list<Share>
     */
    private function weeklyShares(int $pool, Ruleset $rules): array
    {
        if ($rules->weeklyTiers === []) {
            return [];
        }

        $base = $rules->weeklyTiers[0]->afterMinutes;

        return Tiers::split($rules->weeklyTiers, $base, $base + $pool, $rules->surchargeRounding);
    }

    /**
     * @param list<Share> $shares
     */
    private function weeklyCents(array $shares, PayTerms $terms, Ruleset $rules): int
    {
        return $this->pay->sharesCents($shares, $terms, $rules);
    }

    /**
     * @param list<DayResult> $days
     */
    private function dayCents(array $days): int
    {
        return array_sum(array_map(static fn (DayResult $d): int => $d->amountCents ?? 0, $days));
    }
}
