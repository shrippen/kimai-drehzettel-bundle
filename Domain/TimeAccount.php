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
 * The last one: a begun day counts at least 8 h (TZ 5.2.4, Ruleset::paidMinutes), here as in the
 * pay. Both readings of such cases are in research/tv-ffs-zeitkonto-und-folgetage.md.
 */
final class TimeAccount
{
    // A.1.3 (1): "mit 1/50 der Wochengage pro Beschäftigungsstunde vergütet"; with a reduced gage
    // 1/40 like its other hours (TZ 5.7.1), as the owner decided on 2026-12-22.
    private const FULL_GAGE_HOURS = 50;

    // A.1.2, reduced gage: every hour "zuzüglich eines Zuschlages in Höhe von 25%"
    private const REDUCED_BASIS_POINTS = 2500;

    // For the weekly gage of a TV FFS preset, also when its rules were edited.
    public static function appliesTo(string $rulesetName, PayKind $kind): bool
    {
        return $kind === PayKind::WEEKLY && Rulesets::isTvFfs($rulesetName);
    }

    // Credit of one week in minutes.
    public static function weekMinutes(WeekResult $week, Ruleset $rules): int
    {
        return self::overMinutes($week, $rules) + self::surchargeMinutes($week, $rules);
    }

    // Null without a gage.
    public static function valueCents(int $minutes, PayTerms $terms, Ruleset $rules): ?int
    {
        if ($terms->gageCents === 0) {
            return null;
        }

        $denominator = $rules->gageHours($terms->kind) * Units::MINUTES_PER_HOUR;

        return intdiv(2 * $minutes * $terms->gageCents + $denominator, 2 * $denominator);
    }

    // Hours over those of the weekly gage.
    private static function overMinutes(WeekResult $week, Ruleset $rules): int
    {
        $working = array_filter($week->days, static fn (DayResult $day): bool => $rules->countsAsDay($day->dayType));
        $counted = array_sum(array_map(static fn (DayResult $day): int => $day->paidMinutes, $working));

        return max(0, $counted - $rules->weeklyGageHours * Units::MINUTES_PER_HOUR);
    }

    // Surcharges of daily and weekly overtime as time: 5 h at 25 % are 75 min.
    private static function surchargeMinutes(WeekResult $week, Ruleset $rules): int
    {
        $shares = WeekPool::shares(WeekPool::minutes($week->days, $rules), $rules);
        foreach ($week->days as $day) {
            array_push($shares, ...$day->dailyShares);
            if ($day->dayCountShare !== null) {
                $shares[] = $day->dayCountShare;
            }
        }

        $reduced = $rules->weeklyGageHours < self::FULL_GAGE_HOURS;
        $weighted = array_sum(array_map(static fn (Share $share): int => $share->minutes * ($reduced ? self::REDUCED_BASIS_POINTS : $share->basisPoints), $shares));

        return intdiv(2 * $weighted + Units::BASIS_POINTS, 2 * Units::BASIS_POINTS);
    }
}
