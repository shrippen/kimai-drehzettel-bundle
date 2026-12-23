<?php

namespace KimaiPlugin\DrehzettelBundle\Service;

use KimaiPlugin\DrehzettelBundle\Domain\AzvDayPay;
use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\DayResult;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Share;
use KimaiPlugin\DrehzettelBundle\Domain\Units;
use KimaiPlugin\DrehzettelBundle\Domain\WeekPool;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

/**
 * One calendar week: days plus weekly overtime (WeekPool).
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
 * A weekly gage covers a five-day week whatever its hours (TV FFS 5.3.1), so
 * a short one is filled up to the gage's hours:
 *
 *   5 x 8 h, gage for 50 h -> 40 h worked + 10 h filled
 *
 * The 6th and 7th day are paid on top (TV FFS 5.4.3.1).
 *
 * An AZV day is free and paid (TV FFS 6.3). It is no working day and has "keine
 * Auswirkung auf Zuschläge" (6.2), but one of the five of a full week:
 *
 *   4 x 8 h and an AZV day -> 32 h worked + 10 h AZV + 8 h filled
 *
 * So is a travel day where a working day is missing: its hours are paid like
 * work (12.1) and count against the gage.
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
     * @param list<\DateTimeImmutable> $azvDays free days of the same week, none with an entry
     */
    public function calc(array $inputs, Ruleset $rules, ?PayTerms $terms, array $azvDays = []): WeekResult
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

        $pool = WeekPool::minutes($days, $rules);
        $shares = WeekPool::shares($pool, $rules);
        $weeklyCents = $terms === null ? null : $this->weeklyCents($shares, $terms, $rules);

        $fill = $terms === null ? 0 : $this->fillMinutes($days, \count($azvDays), $terms, $rules);
        $fillCents = $fill === 0 ? 0 : $this->pay->timeCents($fill, $terms, $rules);

        $free = array_map(fn (\DateTimeImmutable $date): AzvDayPay => new AzvDayPay($date, $terms === null ? null : $this->pay->freeDayCents($terms)), $azvDays);

        return new WeekResult(
            days: $days,
            weeklyShares: $shares,
            weeklyPoolMinutes: $pool,
            workMinutes: array_sum(array_map(static fn (DayResult $d): int => $d->workMinutes, $days)),
            nightMinutes: array_sum(array_map(static fn (DayResult $d): int => $d->nightMinutes, $days)),
            weeklyCents: $weeklyCents,
            totalCents: $terms === null ? null : $weeklyCents + $fillCents + $this->dayCents($days) + array_sum(array_map(static fn (AzvDayPay $d): int => (int) $d->cents, $free)),
            fillMinutes: $fill,
            fillCents: $fillCents,
            azvDays: $free,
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
     * Minutes missing to the weekly gage's hours in a week of five working days or more.
     * The first five count, whatever number a day got by hand. Travel days, then AZV days stand in
     * for missing ones. The limit is about working hours (TZ 5.3.1 "12. Tagesarbeitsstunde"): travel counts whole.
     *
     * @param list<DayResult> $days
     */
    private function fillMinutes(array $days, int $azvDays, PayTerms $terms, Ruleset $rules): int
    {
        $working = array_filter($days, static fn (DayResult $d): bool => $rules->countsAsDay($d->dayType));
        $travel = array_filter($days, static fn (DayResult $d): bool => !$rules->countsAsDay($d->dayType));
        $five = \array_slice([...$working, ...$travel], 0, Units::WEEK_WORKDAYS);
        $missing = Units::WEEK_WORKDAYS - \count($five);
        if ($terms->kind !== PayKind::WEEKLY || $missing > $azvDays) {
            return 0;
        }

        $limit = $rules->weeklyGageHours > self::REGULAR_WEEK_HOURS ? self::OFFSET_LIMIT_MINUTES : self::REGULAR_DAY_MINUTES;
        $offset = array_sum(array_map(static fn (DayResult $d): int => $d->dayType === DayType::WORKDAY ? min($d->paidMinutes, $limit) : $d->paidMinutes, $five));

        $gage = $rules->weeklyGageHours * Units::MINUTES_PER_HOUR;

        return max(0, $gage - $offset - intdiv($missing * $gage, Units::WEEK_WORKDAYS));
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
