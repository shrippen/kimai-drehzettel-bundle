<?php

require_once dirname(__DIR__) . '/support.php';
require_once dirname(__DIR__) . '/kimai.php';

use KimaiPlugin\DrehzettelBundle\Domain\Azv;
use KimaiPlugin\DrehzettelBundle\Domain\AzvBalance;
use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\DaySummary;
use KimaiPlugin\DrehzettelBundle\Domain\Format;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Domain\TimeAccount;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

// AZV days taken, TV FFS TZ 6.2/6.3: free and paid, 1/5 of the weekly gage. Gage 1500, an hour is 30.
$week = static function (array $hours, array $azv, ?Ruleset $rules = null, ?PayTerms $terms = null): WeekResult {
    $days = [];
    foreach ($hours as $date => $count) {
        $begin = at("2026-03-$date", '08:00');
        $days[] = new DayInput($begin, $begin->modify("+$count hours"), breakMinutes: 0);
    }

    return weekCalc()->calc($days, $rules ?? Rulesets::tvFfs2024(), $terms ?? new PayTerms(PayKind::WEEKLY, 150000), array_map(static fn (string $date): DateTimeImmutable => at("2026-03-$date", '00:00'), $azv));
};
$paid = static fn (WeekResult $w): array => [$w->fillMinutes / 60, $w->totalCents];
$four = static fn (int $hours): array => ['02' => $hours, '03' => $hours, '04' => $hours, '05' => $hours];

check('azv day: a full week', [0, 150000], $paid($week($four(10), ['06'])));
// It stands in for the missing fifth day (TZ 5.3.1): 32 h + 10 h + 8 h filled.
check('azv day: a short week', [8, 150000], $paid($week($four(8), ['06'])));
check('azv day: no full week', [0, 120000], $paid($week(['02' => 10, '03' => 10, '04' => 10], ['06'])));
check('azv day: beside five working days', [10, 180000], $paid($week($four(8) + ['07' => 8], ['06'])));
// Travel 8 h, 3 x 8 h and an AZV day: 32 h + 10 h + 8 h.
$travel = new DayInput(at('2026-03-02', '08:00'), at('2026-03-02', '16:00'), breakMinutes: 0, type: DayType::TRAVEL);
$three = array_map(static fn (string $date): DayInput => shift("2026-03-$date", '08:00', '16:00', 0), ['03', '04', '05']);
check('azv day: with a travel day', [8, 150000], $paid(weekCalc()->calc([$travel, ...$three], Rulesets::tvFfs2024(), new PayTerms(PayKind::WEEKLY, 150000), [at('2026-03-06', '00:00')])));
check('azv day: alone', [0, 30000], $paid($week([], ['06'])));
check('azv day: reduced gage', [0, 104000], $paid($week($four(8), ['06'], Rulesets::tvFfs2024Reduced(), new PayTerms(PayKind::WEEKLY, 104000))));
check('azv day: daily gage', 32000, $week([], ['06'], null, new PayTerms(PayKind::DAILY, 32000))->totalCents);
check('azv day: without gage', null, weekCalc()->calc([], Rulesets::tvFfs2024(), null, [at('2026-03-06', '00:00')])->totalCents);

// TZ 6.2: "keine Auswirkung auf Zuschläge". The Saturday stays the 5th working day, no weekly overtime.
$saturday = $week($four(10) + ['07' => 10], ['06']);
check('azv day: no surcharges', [5, 0, 180000, 0, 5], [$saturday->days[4]->dayNumber, $saturday->weeklyPoolMinutes, $saturday->totalCents, TimeAccount::weekMinutes($saturday, Rulesets::tvFfs2024()), count($saturday->days)]);

// Month: the pay counts in the month of the AZV day, the day is no film day.
$split = weekCalc()->calc([shift('2026-03-30', '08:00', '18:00', 0)], Rulesets::tvFfs2024(), new PayTerms(PayKind::WEEKLY, 150000), [at('2026-04-01', '00:00')]);
$sums = static fn (int $month): PeriodSums => PeriodSums::ofWeek($split, Period::month(2026, $month, new DateTimeZone(date_default_timezone_get())), Rulesets::tvFfs2024());
check('azv day: month sums', [[1, 30000], [0, 30000]], [[$sums(3)->days, $sums(3)->cents], [$sums(4)->days, $sums(4)->cents]]);

// Credit: 26 days earn 13 h, one day costs 10 h. Ahead of it the credit is below zero.
$balance = static fn (int $shooting, int $taken): array => (static fn (AzvBalance $b): array => [$b->minutes(), $b->remaining(), $b->remainingDays()])(new AzvBalance(true, null, at('2026-03-06', '00:00'), $shooting, $taken));
check('azv day: credit', [[780, 180, 0], [150, -450, 0], [1200, 600, 1]], [$balance(26, 1), $balance(5, 1), $balance(40, 1)]);
check('hm below zero', ['-07:30', '-00:30', '07:30'], [Format::hm(-450), Format::hm(-30), Format::hm(450)]);

// Monday to Friday, inside the engagement, where it earns AZV.
$engagement = static function (string $from, ?string $to = null, ?bool $azv = null): Engagement {
    $e = new Engagement();
    $e->setUser(new App\Entity\User());
    $e->setGageCents(150000);
    $e->setRulesetName('TV FFS 2024');
    $e->setValidFrom(new DateTimeImmutable($from));
    $e->setValidTo($to === null ? null : new DateTimeImmutable($to));
    $e->setAzv($azv);

    return $e;
};
$allows = static fn (Engagement $e, string $date): bool => Azv::allows($e, new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin')));
$march = $engagement('2026-03-02', '2026-03-13');
check('azv day: allowed dates', [false, true, true, false, false, true, false], array_map(static fn (string $d): bool => $allows($march, "2026-$d"), ['02-27', '03-02', '03-06', '03-07', '03-08', '03-13', '03-16']));
check('azv day: only with AZV', false, $allows($engagement('2026-03-02', null, false), '2026-03-06'));
check('azv day: not before TZ 6.7', [false, true], [$allows($engagement('2025-04-28', null, true), '2025-04-30'), $allows($engagement('2025-04-28', null, true), '2025-05-02')]);

// API: no entry, but pay.
$summary = DaySummary::of($week($four(10), ['06']), '2026-03-06', [], $march);
check('azv day: summary', [false, true, 30000], [$summary['hasEntry'], $summary['azvDay'], $summary['payCents']]);
check('azv day: summary of a working day', [true, false], (static fn (array $s): array => [$s['hasEntry'], $s['azvDay']])(DaySummary::of($week($four(10), ['06']), '2026-03-05', [], $march)));
