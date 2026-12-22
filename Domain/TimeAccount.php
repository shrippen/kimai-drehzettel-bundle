<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

/**
 * Overtime time account, TV FFS "Anlage Zeitkonto". A second view of hours the pay already
 * holds, as the owner chose on 2026-12-22: it never changes the pay.
 *
 * A.1.1 (1): "alle Arbeitszeiten von mehr als 50 Stunden pro Woche und alle tariflichen
 * Zeitzuschläge für tägliche und wöchentliche Mehrarbeitsstunden". So no night, weekend or
 * holiday surcharge; AZV credit is kept apart. A.1.2: 40 h with a reduced gage.
 *
 *   5 x 11 h                  5 h over 50, 5 x 25 %             -> 5:00 + 1:15 =  6:15
 *   6 x 10 h                 10 h over 50, 5 x 25 % + 5 x 50 %  -> 10:00 + 3:45 = 13:45
 *   5 x 10 h, Saturday 4 h    8 h over 50, 5 x 25 % + 3 x 50 %  -> 8:00 + 2:45 = 10:45
 *
 * The last one: a begun day counts at least 8 h (TZ 5.2.4). Both readings of such cases are in
 * research/tv-ffs-zeitkonto-und-folgetage.md.
 */
final class TimeAccount
{
    private const LEAST_DAY_MINUTES = 8 * Units::MINUTES_PER_HOUR;

    // A.1.3 (1): "mit 1/50 der Wochengage pro Beschäftigungsstunde vergütet"
    private const GAGE_HOURS = 50;

    // For the weekly gage of a TV FFS preset, also when its rules were edited.
    public static function appliesTo(string $rulesetName, PayKind $kind): bool
    {
        return $kind === PayKind::WEEKLY && Rulesets::isTvFfs($rulesetName);
    }

    // Credit of one week in minutes.
    public static function weekMinutes(WeekResult $week, Ruleset $rules): int
    {
        $worked = 0;
        foreach ($week->days as $day) {
            if ($rules->countsAsDay($day->dayType)) {
                $worked += max($day->workMinutes, self::LEAST_DAY_MINUTES);
            }
        }

        $over = max(0, $worked - $rules->weeklyGageHours * Units::MINUTES_PER_HOUR);

        return $over + self::surchargeMinutes($week, $rules);
    }

    /**
     * @param list<WeekResult> $weeks
     */
    public static function minutes(array $weeks, Ruleset $rules): int
    {
        return array_sum(array_map(static fn (WeekResult $week): int => self::weekMinutes($week, $rules), $weeks));
    }

    // Null for a reduced gage: A.1.3 says 1/50, TZ 5.7.1 says 1/40 (asked of the owner), and without a gage.
    public static function valueCents(int $minutes, PayTerms $terms, Ruleset $rules): ?int
    {
        if ($terms->gageCents === 0 || $rules->weeklyGageHours !== self::GAGE_HOURS) {
            return null;
        }

        $denominator = self::GAGE_HOURS * Units::MINUTES_PER_HOUR;

        return intdiv(2 * $minutes * $terms->gageCents + $denominator, 2 * $denominator);
    }

    // Surcharges of daily and weekly overtime as time: 5 h at 25 % are 75 min.
    private static function surchargeMinutes(WeekResult $week, Ruleset $rules): int
    {
        $shares = WeekPool::shares(WeekPool::minutes($week->days, $rules, self::LEAST_DAY_MINUTES), $rules);
        foreach ($week->days as $day) {
            array_push($shares, ...$day->dailyShares);
            if ($day->dayCountShare !== null) {
                $shares[] = $day->dayCountShare;
            }
        }

        $weighted = array_sum(array_map(static fn (Share $share): int => $share->minutes * $share->basisPoints, $shares));

        return intdiv(2 * $weighted + Units::BASIS_POINTS, 2 * Units::BASIS_POINTS);
    }
}
