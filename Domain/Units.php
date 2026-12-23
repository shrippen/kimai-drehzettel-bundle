<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

final class Units
{
    public const SECONDS_PER_MINUTE = 60;
    public const MINUTES_PER_HOUR = 60;
    public const MINUTES_PER_DAY = 1440;
    public const BASIS_POINTS = 10000;
    public const WEEK_WORKDAYS = 5;
    public const SIXTH_DAY = 6;
    public const SEVENTH_DAY = 7;
    public const CENTS = 100;
    private const BASIS_POINTS_PER_PERCENT = self::BASIS_POINTS / 100;

    // Stored cents -> currency unit of forms and pages: 158100 -> 1581.0
    public static function amount(int $cents): float
    {
        return $cents / self::CENTS;
    }

    // 1581.0 -> 158100, an empty field -> 0
    public static function cents(?float $amount): int
    {
        return (int) round(($amount ?? 0) * self::CENTS);
    }

    // 2500 -> 25.0
    public static function percent(int $basisPoints): float
    {
        return $basisPoints / self::BASIS_POINTS_PER_PERCENT;
    }

    // 12.5 -> 1250
    public static function basisPoints(float $percent): int
    {
        return (int) round($percent * self::BASIS_POINTS_PER_PERCENT);
    }
}
