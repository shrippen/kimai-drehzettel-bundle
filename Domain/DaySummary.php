<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Enum\ComplianceIssue;

/**
 * GET /v1/days/{date}/summary: one day out of its calculated week.
 *
 *   {"hasEntry": true, "workMinutes": 645, "overtime": [{"percent": 25, "minutes": 45}, ...],
 *    "nightMinutes": 0, "payCents": 36134, "extraPayCents": 2500, "warnings": [...]}
 *
 * payCents is the day's pay including extra pay, excluding weekly overtime
 * (see weeklyOvertimeMinutes) and what fills a short week up to the weekly
 * gage: both belong to the week. Null without a gage.
 *
 * azvMinutesToDate: AZV credit earned up to and including the date (TV FFS TZ 6),
 * null when the engagement earns none. azvDay: a free and paid AZV day, without entry; its pay is payCents.
 *
 * categoryPercent is the whole-day Saturday/Sunday/holiday surcharge; a day past
 * midnight adds pro-rata ones as categoryShares (TZ 5.6.3). waivedCategory: the
 * Sunday/holiday surcharge a staggered shoot waived (TZ 5.6.3), else null.
 */
final class DaySummary
{
    private const DATE_FORMAT = 'Y-m-d';

    /**
     * @param list<ComplianceWarning> $warnings of the whole week
     * @param ?AzvBalance $azv up to and including the date
     * @return array<string, mixed>
     */
    public static function of(WeekResult $week, string $dateKey, array $warnings, Engagement $engagement, ?AzvBalance $azv = null): array
    {
        $hasPay = $engagement->getGageCents() > 0;
        $day = null;
        foreach ($week->days as $candidate) {
            if ($candidate->begin->format(self::DATE_FORMAT) === $dateKey) {
                $day = $candidate;
            }
        }

        $azvDay = null;
        foreach ($week->azvDays as $candidate) {
            if ($candidate->date->format(self::DATE_FORMAT) === $dateKey) {
                $azvDay = $candidate;
            }
        }

        return [
            'date' => $dateKey,
            'engagementId' => $engagement->getId(),
            'hasEntry' => $day !== null,
            'begin' => $day?->begin->format(\DateTimeInterface::ATOM),
            'end' => $day?->end->format(\DateTimeInterface::ATOM),
            'workMinutes' => $day?->workMinutes ?? 0,
            'breakMinutes' => $day?->breakMinutes ?? 0,
            'overtime' => array_map(self::share(...), $day?->dailyShares ?? []),
            'nightMinutes' => $day?->nightMinutes ?? 0,
            'underMinutes' => $day?->underMinutes ?? 0,
            'category' => $day?->category->value,
            'categoryPercent' => $day?->categorySurcharge === null ? null : Units::percent($day->categorySurcharge->basisPoints),
            'categoryShares' => array_map(self::share(...), $day?->categoryShares ?? []),
            'waivedCategory' => $day?->waivedCategory?->value,
            'dayNumber' => $day?->dayNumber,
            'shootingDayNumber' => $day?->shootingDayNumber,
            'weeklyOvertimeMinutes' => $week->weeklyPoolMinutes,
            'warnings' => $day === null ? [] : self::warnings($warnings, $dateKey),
            'payCents' => $hasPay ? $day?->amountCents ?? $azvDay?->cents : null,
            'extraPayCents' => $day?->extraPayCents ?? 0,
            'currency' => $engagement->getCurrency(),
            'azvMinutesToDate' => $azv !== null && $azv->eligible ? $azv->minutes() : null,
            'azvDay' => $azvDay !== null,
        ];
    }

    /**
     * The day's own warnings plus the week limit, which no single day owns.
     *
     * @param list<ComplianceWarning> $warnings
     * @return list<array{issue: string, minutes: int, limitMinutes: int}>
     */
    private static function warnings(array $warnings, string $dateKey): array
    {
        $own = array_filter($warnings, static fn (ComplianceWarning $w): bool => $w->issue === ComplianceIssue::WEEKLY_MAX || $w->date->format(self::DATE_FORMAT) === $dateKey);

        return array_values(array_map(static fn (ComplianceWarning $w): array => [
            'issue' => $w->issue->value,
            'minutes' => $w->minutes,
            'limitMinutes' => $w->limitMinutes,
        ], $own));
    }

    /**
     * @return array{percent: float, minutes: int}
     */
    private static function share(Share $share): array
    {
        return ['percent' => Units::percent($share->basisPoints), 'minutes' => $share->minutes];
    }
}
