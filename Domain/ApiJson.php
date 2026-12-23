<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Entity\FilmDay;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;

// Response shapes of the external API. Dates are Y-m-d, money is in cents.
final class ApiJson
{
    private const DATE_FORMAT = 'Y-m-d';

    /**
     * One entry of GET /v1/engagements. No pay: the list is for picking a project.
     * travelDays: "excluded" (tariff, TZ 12.1) or "counted", see Enum\TravelDays.
     *
     * @return array<string, mixed>
     */
    public static function engagement(Engagement $engagement, Ruleset $rules): array
    {
        $project = $engagement->getProject();

        return [
            'engagementId' => $engagement->getId(),
            'projectId' => $project?->getId(),
            'projectName' => $project?->getName(),
            'customerName' => $project?->getCustomer()?->getName(),
            'rulesetName' => $engagement->getRulesetName(),
            'crewRole' => $engagement->getRole(),
            'validFrom' => $engagement->getValidFrom()?->format(self::DATE_FORMAT),
            'validTo' => $engagement->getValidTo()?->format(self::DATE_FORMAT),
            'toggleDefault' => true,
            'azvEligible' => Azv::eligible($engagement),
            'travelDays' => $rules->travelDays->value,
            // Activities counted as film time (day begin/end, shooting days); [] = every activity.
            'activityIds' => $engagement->getActivityIds(),
            // A film day without stored data starts with catering on.
            'cateringDefault' => $engagement->isCateringDefault(),
        ];
    }

    /**
     * GET /v1/engagements/{id}/azv: AZV credit earned up to a date (TV FFS TZ 6), and what AZV days taken leave of it.
     *
     *   {"eligible": true, "countsFrom": "2026-01-05", "date": "2026-02-09", "shootingDays": 26,
     *    "minutes": 780, "days": 1, "openMinutes": 180, "dayMinutes": 600, "blockDays": 20,
     *    "takenDays": 1, "balanceMinutes": 180}   balanceMinutes < 0: taken ahead
     *
     * @return array<string, mixed>
     */
    public static function azv(Engagement $engagement, AzvBalance $balance): array
    {
        return [
            'engagementId' => $engagement->getId(),
            'eligible' => $balance->eligible,
            'countsFrom' => $balance->countsFrom?->format(self::DATE_FORMAT),
            'date' => $balance->until->format(self::DATE_FORMAT),
            'shootingDays' => $balance->shootingDays,
            'minutes' => $balance->minutes(),
            'days' => $balance->days(),
            'openMinutes' => $balance->openMinutes(),
            'dayMinutes' => Azv::DAY_MINUTES,
            'blockDays' => Azv::BLOCK_DAYS,
            'takenDays' => $balance->takenDays,
            'balanceMinutes' => $balance->remaining(),
        ];
    }

    /**
     * GET/PUT /v1/film-days/{date}. Keys were added over time: clients must ignore unknown ones.
     *
     *   stored category null, date a Saturday -> category null, effectiveCategory "saturday"
     *
     * @param DayCategory $autoCategory what the date is without an override (weekday, public holiday)
     * @param string|null $note description of the day's Kimai entries (DayNote)
     * @return array<string, mixed>
     */
    public static function filmDay(string $date, Engagement $engagement, ?FilmDay $day, Ruleset $rules, DayCategory $autoCategory, ?string $note = null): array
    {
        return [
            'date' => $date,
            'engagementId' => $engagement->getId(),
            'breakMinutes' => $day?->getBreakMinutes(),
            'catering' => ($day?->getCatering() ?? $engagement->getDefaultCatering()) === Catering::YES,
            'category' => $day?->getCategory()?->value,
            'note' => $note,
            'dayType' => ($day?->getDayType() ?? DayType::WORKDAY)->value,
            'productionDay' => $day?->getProductionDay(),
            'extraPayCents' => $day?->getExtraPayCents() ?? 0,
            'shootingDayNumber' => $day?->getShootingDayNumber(),
            'defaultBreakMinutes' => $rules->defaultBreakMinutes,
            'effectiveCategory' => ($day?->getCategory() ?? $autoCategory)->value,
        ];
    }
}
