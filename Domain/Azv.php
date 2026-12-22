<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

/**
 * AZV credit (Arbeitszeitverkürzung), TV FFS TZ 6.1-6.7.
 *
 * TZ 6.1: 2.5 h after 5 full shooting days in a row, 0.5 h for each further one.
 * TZ 6.3/6.4: counted per block of 20 shooting days, 10 h = one AZV day.
 * TZ 6.4: "ab dem 26. Drehtag (bzw. 46. Drehtag etc.) weitere 2,5 Stunden für
 * die Drehtage 21 bis 25": in later blocks the 2.5 h arrive one day later.
 *
 *   shooting day   1-4  5    6-20        | 21-25  26        27-40       | ...
 *   credit         0    2.5  +0.5 each   | 0      2.5+0.5   +0.5 each   |
 *   total after    0    2.5  10 (day 20) | 10     13        20 (day 40) |
 *
 * The PA FAQ credits the 2.5 h with day 25 ("Erst ab 25 Drehtagen"); the
 * tariff text wins. Both give 13 h after 26 days.
 *
 * "Zusammenhängend" is read from footnote 2 of TZ 6.1: "an mindestens 5
 * aufeinanderfolgenden Drehtagen", i.e. consecutive shooting days of the
 * engagement. Days off and travel days are no shooting days: they neither
 * count nor break the row. The row ends with the engagement.
 */
final class Azv
{
    // TZ 6.7: in force for shoots beginning on or after this date.
    public const EFFECTIVE_FROM = '2025-05-01';

    // TZ 6.2: one AZV day is a shooting day of 10 h.
    public const DAY_MINUTES = 10 * Units::MINUTES_PER_HOUR;

    public const BLOCK_DAYS = 20;

    private const THRESHOLD_DAYS = 5;

    // TZ 6.4: later blocks credit their first 5 days only from the 6th day on (26, 46, ...).
    private const LATER_BLOCK_THRESHOLD_DAYS = 6;
    private const THRESHOLD_MINUTES = 150;
    private const PER_DAY_MINUTES = 30;

    // Credit after n shooting days: 5 -> 150, 20 -> 600, 25 -> 600, 26 -> 780.
    public static function minutes(int $shootingDays): int
    {
        $blocks = intdiv($shootingDays, self::BLOCK_DAYS);
        $rest = $shootingDays % self::BLOCK_DAYS;
        $threshold = $blocks === 0 ? self::THRESHOLD_DAYS : self::LATER_BLOCK_THRESHOLD_DAYS;
        $partial = $rest < $threshold ? 0 : self::THRESHOLD_MINUTES + ($rest - self::THRESHOLD_DAYS) * self::PER_DAY_MINUTES;

        return $blocks * self::DAY_MINUTES + $partial;
    }

    /**
     * Without an explicit choice: engagements with a TV FFS 2024 preset starting from 2025-05-01 (TZ 6.7).
     * Crew behind the camera and no high-frequency series (TZ 6.1, 6.5) are assumed.
     */
    public static function byDefault(string $rulesetName, \DateTimeImmutable $validFrom): bool
    {
        return Rulesets::isTvFfs($rulesetName) && $validFrom->format('Y-m-d') >= self::EFFECTIVE_FROM;
    }

    public static function eligible(Engagement $engagement): bool
    {
        return $engagement->getAzv() ?? self::byDefault($engagement->getRulesetName(), $engagement->getValidFrom());
    }

    // Whether the date can be an AZV day: Monday to Friday (TZ 6.3), inside the engagement.
    public static function allows(Engagement $engagement, \DateTimeImmutable $date): bool
    {
        $end = $engagement->getValidTo();

        return self::eligible($engagement)
            && (int) $date->format('N') <= Units::WEEK_WORKDAYS
            && $date >= self::countsFrom($engagement)
            && ($end === null || $date->format('Y-m-d') <= $end->format('Y-m-d'));
    }

    // First day that counts: the engagement start, not before TZ 6 came into force.
    public static function countsFrom(Engagement $engagement): \DateTimeImmutable
    {
        $zone = $engagement->getUser()->getDateTimezone();
        $start = new \DateTimeImmutable($engagement->getValidFrom()->format('Y-m-d'), $zone);

        return max($start, new \DateTimeImmutable(self::EFFECTIVE_FROM, $zone));
    }
}
