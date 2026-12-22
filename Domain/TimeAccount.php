<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Enum\DayType;

/**
 * Overtime time account, TV FFS "Anlage Zeitkonto" (weekly gage of TZ 5.3.1). Not shown yet:
 * how it stands beside the pay is asked of the owner (roadmap).
 *
 * A.1.1 (1): "alle Arbeitszeiten von mehr als 50 Stunden pro Woche und alle tariflichen
 * Zeitzuschläge für tägliche und wöchentliche Mehrarbeitsstunden". So no night, weekend or
 * holiday surcharge; AZV credit is kept apart.
 *
 *   5 x 11 h        5 h over 50, 5 x 25 %            -> 5:00 + 1:15 =  6:15
 *   6 x 10 h       10 h over 50, 5 x 25 % + 5 x 50 % -> 10:00 + 3:45 = 13:45
 */
final class TimeAccount
{
    private const WEEK_MINUTES = 50 * Units::MINUTES_PER_HOUR;

    // TZ 5.3.1: "Die 12. Tagesarbeitsstunde ist mit Minderstunden [...] nicht verrechenbar."
    private const OFFSET_LIMIT_MINUTES = 11 * Units::MINUTES_PER_HOUR;

    // A.1.3 (1): 8 h of credit are one day of employment, a rest counts as one from 4 h.
    private const DAY_MINUTES = 8 * Units::MINUTES_PER_HOUR;
    private const PART_DAY_MINUTES = 4 * Units::MINUTES_PER_HOUR;

    /**
     * Credit of one week in minutes, null where the tariff can be read in two ways: a week
     * that has a 6th day or a 12th hour but not the 50 hours to go with it.
     */
    public static function weekMinutes(WeekResult $week): ?int
    {
        $worked = 0;
        $offset = 0;
        $own = 0;
        foreach ($week->days as $day) {
            if ($day->dayType !== DayType::WORKDAY) {
                continue;
            }

            // Days 1-5 fill up the 50 h, up to their 11th hour; the rest stands on its own.
            $fills = $day->dayNumber <= Units::WEEK_WORKDAYS ? min($day->workMinutes, self::OFFSET_LIMIT_MINUTES) : 0;
            $worked += $day->workMinutes;
            $offset += $fills;
            $own += $day->workMinutes - $fills;
        }

        $over = max(0, $worked - self::WEEK_MINUTES);
        if ($over !== max(0, $offset - self::WEEK_MINUTES) + $own) {
            return null;
        }

        return $over + self::surchargeMinutes($week);
    }

    // A.1.3 (1): paid with 1/50 of the weekly gage per hour.
    public static function valueCents(int $minutes, PayTerms $terms): int
    {
        return (int) round($terms->gageCents * $minutes / self::WEEK_MINUTES);
    }

    // A.1.3 (1): days of employment the credit turns into, 13:45 h -> 2.
    public static function days(int $minutes): int
    {
        return intdiv($minutes, self::DAY_MINUTES) + ($minutes % self::DAY_MINUTES >= self::PART_DAY_MINUTES ? 1 : 0);
    }

    // Overtime surcharges as time: 60 min at 25 % -> 15 min.
    private static function surchargeMinutes(WeekResult $week): int
    {
        $shares = array_merge($week->weeklyShares, ...array_map(static fn (DayResult $day): array => $day->dailyShares, $week->days));
        $weighted = array_sum(array_map(static fn (Share $share): int => $share->minutes * $share->basisPoints, $shares));

        return (int) round($weighted / Units::BASIS_POINTS);
    }
}
