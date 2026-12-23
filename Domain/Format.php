<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

final class Format
{
    public const CURRENCY = 'EUR';

    // 525 -> "08:45", -450 -> "-07:30"
    public static function hm(int $minutes): string
    {
        $time = abs($minutes);

        return sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '', intdiv($time, Units::MINUTES_PER_HOUR), $time % Units::MINUTES_PER_HOUR);
    }

    // The same calendar date for Twig's filters, which convert to the viewer's time zone:
    // 1.3. 00:00 in Berlin would be 28.2. for a viewer in London.
    public static function calendarDate(\DateTimeInterface $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d'));
    }

    // 525 -> "08:45 h"
    public static function hours(int $minutes): string
    {
        return self::hm($minutes) . ' h';
    }

    // 28458, "de" -> "284,58 €"; "en" -> "€284.58"; "de", "CHF" -> "284,58 CHF"
    public static function money(int $cents, string $locale, string $currency = self::CURRENCY): string
    {
        $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
        $text = (string) $formatter->formatCurrency(Units::amount($cents), $currency);

        // Intl separates with non-breaking spaces; the PDF font and the tests expect plain ones.
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
    }
}
