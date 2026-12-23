<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Enum\BreakRule;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\RoundingMode;
use KimaiPlugin\DrehzettelBundle\Enum\RoundingUnit;
use KimaiPlugin\DrehzettelBundle\Enum\ShortDays;
use KimaiPlugin\DrehzettelBundle\Enum\SurchargeBasis;

final class Rulesets
{
    private const NIGHT_FROM = 22 * Units::MINUTES_PER_HOUR;
    private const NIGHT_TO = 6 * Units::MINUTES_PER_HOUR;
    private const HOUR = Units::MINUTES_PER_HOUR;

    // A preset of the tariff, by the name an engagement keeps.
    public static function isTvFfs(string $name): bool
    {
        return \in_array($name, [self::tvFfs2024()->name, self::tvFfs2024Reduced()->name], true);
    }

    // TV FFS of 12.10.2024, TZ 5.3 to 5.8.
    public static function tvFfs2024(): Ruleset
    {
        return new Ruleset(
            name: 'TV FFS 2024',
            defaultBreakMinutes: 45,
            breakRule: BreakRule::EXCESS_COUNTS_AS_WORK,
            freeBreakMinutes: 45,
            workRounding: new Rounding(RoundingUnit::MINUTE, RoundingMode::NEAREST),
            surchargeRounding: new Rounding(RoundingUnit::HOUR, RoundingMode::UP),
            dailyTiers: [new Tier(10 * self::HOUR, 2500), new Tier(11 * self::HOUR, 5000)],
            weeklyTiers: [new Tier(50 * self::HOUR, 2500), new Tier(55 * self::HOUR, 5000)],
            weeklyGageHours: 50,
            dailyGageHours: 10,
            nightFromMinute: self::NIGHT_FROM,
            nightToMinute: self::NIGHT_TO,
            nightBasisPoints: 2500,
            categorySurcharges: [
                DayCategory::SATURDAY->value => new CategorySurcharge(2500, SurchargeBasis::HOURLY),
                DayCategory::SUNDAY->value => new CategorySurcharge(7500, SurchargeBasis::DAY_RATE),
                DayCategory::HOLIDAY->value => new CategorySurcharge(10000, SurchargeBasis::DAY_RATE),
            ],
            sixthDayBasisPoints: null,
            seventhDayBasisPoints: null,
            shortDays: ShortDays::MINIMUM,
        );
    }

    /**
     * Reduced weekly gage, 80 % of the full one (TZ 5.3.3), as entered in the engagement.
     *
     * TZ 5.4.4.1: every hour over 8 a day is overtime, so is the 6th and 7th day.
     * TZ 5.4.4.2: 25 % up to the 50th hour of the week, beyond that like TZ 5.4.3.2:
     * the 11th hour of a day 25 %, from the 12th on 50 %. TZ 5.7.1: an hour is 1/40.
     *
     *   5 x 9 h, gage 1040   45 x 26.00 + 5 x 6.50 = 1202.50
     *
     * Where the clause leaves a choice the owner decided on 2026-12-22, see
     * research/tv-ffs-zeitkonto-und-folgetage.md.
     */
    public static function tvFfs2024Reduced(): Ruleset
    {
        $full = self::tvFfs2024();

        return new Ruleset(
            name: 'TV FFS 2024 (80 %)',
            defaultBreakMinutes: $full->defaultBreakMinutes,
            breakRule: $full->breakRule,
            freeBreakMinutes: $full->freeBreakMinutes,
            workRounding: $full->workRounding,
            surchargeRounding: $full->surchargeRounding,
            dailyTiers: [new Tier(8 * self::HOUR, 2500), new Tier(11 * self::HOUR, 5000)],
            weeklyTiers: [new Tier(40 * self::HOUR, 2500)],
            weeklyGageHours: 40,
            dailyGageHours: 8,
            nightFromMinute: $full->nightFromMinute,
            nightToMinute: $full->nightToMinute,
            nightBasisPoints: $full->nightBasisPoints,
            categorySurcharges: $full->categorySurcharges,
            sixthDayBasisPoints: null,
            seventhDayBasisPoints: null,
            shortDays: $full->shortDays,
        );
    }

    // A quarter-hour-rounded alternative: full break deduction, a third
    // (100 %) daily tier, and fixed surcharges for the 6th and 7th day
    // instead of pooling them into weekly overtime.
    public static function quarterHour(): Ruleset
    {
        return new Ruleset(
            name: 'Quarter-Hour Ruleset',
            defaultBreakMinutes: 45,
            breakRule: BreakRule::DEDUCT_ALL,
            freeBreakMinutes: 0,
            workRounding: new Rounding(RoundingUnit::QUARTER, RoundingMode::NEAREST),
            surchargeRounding: new Rounding(RoundingUnit::MINUTE, RoundingMode::NEAREST),
            dailyTiers: [
                new Tier(10 * self::HOUR, 2500),
                new Tier(11 * self::HOUR, 5000),
                new Tier(13 * self::HOUR, 10000),
            ],
            weeklyTiers: [new Tier(50 * self::HOUR, 2500), new Tier(55 * self::HOUR, 5000)],
            weeklyGageHours: 50,
            dailyGageHours: 10,
            nightFromMinute: self::NIGHT_FROM,
            nightToMinute: self::NIGHT_TO,
            nightBasisPoints: 2500,
            categorySurcharges: [
                DayCategory::SATURDAY->value => new CategorySurcharge(2500, SurchargeBasis::HOURLY),
                DayCategory::SUNDAY->value => new CategorySurcharge(7500, SurchargeBasis::DAY_RATE),
                DayCategory::HOLIDAY->value => new CategorySurcharge(10000, SurchargeBasis::DAY_RATE),
            ],
            sixthDayBasisPoints: 2500,
            seventhDayBasisPoints: 5000,
        );
    }
}
