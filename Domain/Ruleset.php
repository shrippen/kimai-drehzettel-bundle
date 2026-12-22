<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

use KimaiPlugin\DrehzettelBundle\Enum\BreakRule;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;
use KimaiPlugin\DrehzettelBundle\Enum\ShortDays;
use KimaiPlugin\DrehzettelBundle\Enum\TravelDays;

final class Ruleset
{
    /** @var list<Tier> */
    public readonly array $dailyTiers;

    /** @var list<Tier> */
    public readonly array $weeklyTiers;

    /**
     * @param list<Tier> $dailyTiers
     * @param list<Tier> $weeklyTiers first tier's afterMinutes is the weekly base (TV FFS: 50 h)
     * @param array<string, CategorySurcharge> $categorySurcharges keyed by DayCategory value
     * @param ?int $sixthDayBasisPoints fixed surcharge on 6th day; null pools it as weekly overtime
     * @param ?int $seventhDayBasisPoints fixed surcharge on 7th day; null pools it as weekly overtime
     * @param int $minDayMinutes shorter days count as under-time (TV FFS 5.3.1: a begun day counts 8 h)
     * @param TravelDays $travelDays whether travel days count for day N and weekly overtime (TZ 12.1: not)
     * @param ShortDays $shortDays whether shorter days are paid as $minDayMinutes (TZ 5.2.4) or as worked
     */
    public function __construct(
        public readonly string $name,
        public readonly int $defaultBreakMinutes,
        public readonly BreakRule $breakRule,
        public readonly int $freeBreakMinutes,
        public readonly Rounding $workRounding,
        public readonly Rounding $surchargeRounding,
        array $dailyTiers,
        array $weeklyTiers,
        public readonly int $weeklyGageHours,
        public readonly int $dailyGageHours,
        public readonly int $nightFromMinute,
        public readonly int $nightToMinute,
        public readonly int $nightBasisPoints,
        public readonly array $categorySurcharges,
        public readonly ?int $sixthDayBasisPoints,
        public readonly ?int $seventhDayBasisPoints,
        public readonly int $minDayMinutes = 480,
        public readonly TravelDays $travelDays = TravelDays::EXCLUDED,
        public readonly ShortDays $shortDays = ShortDays::WORKED,
    ) {
        $this->dailyTiers = self::sorted($dailyTiers);
        $this->weeklyTiers = self::sorted($weeklyTiers);
    }

    // A day that advances day N and feeds weekly overtime.
    public function countsAsDay(DayType $type): bool
    {
        return $type === DayType::WORKDAY || $this->travelDays === TravelDays::COUNTED;
    }

    // Hours the gage stands for; the hourly rate is gage / hours.
    public function gageHours(PayKind $kind): int
    {
        $hours = $kind === PayKind::WEEKLY ? $this->weeklyGageHours : $this->dailyGageHours;
        if ($hours < 1) {
            throw new InvalidRules('The rules name a gage for 0 hours.');
        }

        return $hours;
    }

    // Minutes a day is paid and counted with. Travel time is no working time (TZ 12.1), it stays as it is.
    public function paidMinutes(DayType $type, int $workMinutes): int
    {
        if ($type !== DayType::WORKDAY || $workMinutes === 0 || $this->shortDays === ShortDays::WORKED) {
            return $workMinutes;
        }

        return max($workMinutes, $this->minDayMinutes);
    }

    public function surchargeFor(DayCategory $category): ?CategorySurcharge
    {
        return $this->categorySurcharges[$category->value] ?? null;
    }

    /**
     * @param list<Tier> $tiers
     * @return list<Tier>
     */
    private static function sorted(array $tiers): array
    {
        usort($tiers, static fn (Tier $a, Tier $b): int => $a->afterMinutes <=> $b->afterMinutes);

        return $tiers;
    }
}
