<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

/**
 * Weekly overtime of a calendar week.
 *
 *   pool = max(0, regular - base) + pooled days
 *
 * regular: counted minutes of days 1-5 (daily overtime excluded)
 * base:    first weekly tier, TV FFS 50 h
 * pooled:  6th and 7th day when the rules give them no fixed surcharge
 *
 * The pool runs through the weekly tiers: TV FFS 25 % for 5 h, then 50 %.
 */
final class WeekPool
{
    /**
     * @param list<DayResult> $days
     * @param int $leastPerDay a begun day counts this much, see TimeAccount
     */
    public static function minutes(array $days, Ruleset $rules, int $leastPerDay = 0): int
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
            $counted = $day->workMinutes > 0 ? max($day->countedMinutes, $leastPerDay) : 0;
            if ($day->dayNumber <= Units::WEEK_WORKDAYS) {
                $regular += $counted;
                continue;
            }

            // 6th/7th day with a fixed surcharge is paid on its own, not pooled.
            if ($day->dayCountShare === null) {
                $pooled += $counted;
            }
        }

        return max(0, $regular - $rules->weeklyTiers[0]->afterMinutes) + $pooled;
    }

    /**
     * @return list<Share> one per weekly tier
     */
    public static function shares(int $pool, Ruleset $rules): array
    {
        if ($rules->weeklyTiers === []) {
            return [];
        }

        $base = $rules->weeklyTiers[0]->afterMinutes;

        return Tiers::split($rules->weeklyTiers, $base, $base + $pool, $rules->surchargeRounding);
    }
}
