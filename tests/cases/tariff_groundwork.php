<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\Azv;
use KimaiPlugin\DrehzettelBundle\Domain\AzvBalance;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Domain\TimeAccount;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

/*
 * The parts of the open tariff tasks that the text settles. Amounts are worked out by hand.
 */

// Work hours per day from Monday, 2 March 2026; a 6th day is a Saturday.
$week = static function (array $hours, Ruleset $rules, PayTerms $terms): WeekResult {
    $days = [];
    foreach ($hours as $i => $h) {
        $date = '2026-03-0' . (2 + $i);
        $days[] = shift($date, '08:00', at($date, '08:45')->modify("+$h hours")->format('H:i'), 45, category: $i === 5 ? DayCategory::SATURDAY : DayCategory::WORKDAY);
    }

    return weekCalc()->calc($days, $rules, $terms);
};

// --- Reduced weekly gage: 80 % of 1300 = 1040, an hour is 1040 / 40 = 26 (TZ 5.3.3, 5.7.1) ---
$short = Rulesets::tvFfs2024Reduced();
$gage = new PayTerms(PayKind::WEEKLY, 104000);
check('reduced: 40 h are the weekly gage', 104000, $week([8, 8, 8, 8, 8], $short, $gage)->totalCents);
// TZ 5.4.4.2: 45 x 26 + 5 x 6.50 = 1202.50
check('reduced: hours 41-45 at 25 %', [[300], 120250], [shareMinutes($week([9, 9, 9, 9, 9], $short, $gage)->weeklyShares), $week([9, 9, 9, 9, 9], $short, $gage)->totalCents]);
// 50 x 26 + 10 x 6.50 = 1365
check('reduced: hours 41-50 at 25 %', 136500, $week([10, 10, 10, 10, 10], $short, $gage)->totalCents);
// TZ 5.7.1: a daily gage of 208 pays 8 h, an hour is 1/8 = 26
check('reduced: daily gage', 20800, $week([8], $short, new PayTerms(PayKind::DAILY, 20800))->totalCents);

// --- Time account, weekly gage 1500, an hour is 1/50 = 30 (Anlage Zeitkonto) ---
$tv = Rulesets::tvFfs2024();
$full = new PayTerms(PayKind::WEEKLY, 150000);
$credit = static fn (array $hours): ?int => TimeAccount::weekMinutes($week($hours, $tv, $full));
check('account: 50 h give no credit', 0, $credit([10, 10, 10, 10, 10]));
// 5 h over 50, five 11th hours at 25 % = 1:15; TZ 5.4.3.2 S. 3: not once more per week
check('account: five days of 11 h', 375, $credit([11, 11, 11, 11, 11]));
// TZ 5.4.3.2 S. 2: surcharges count below 50 h too, 4 x 0:15
check('account: four days of 11 h', 60, $credit([11, 11, 11, 11]));
// 10 h, 5 h at 25 % = 1:15, 5 h at 50 % = 2:30; the Saturday surcharge is no overtime surcharge
check('account: six days of 10 h', 825, $credit([10, 10, 10, 10, 10, 10]));
// 10 h over 50; per day 0:15 + 0:30
check('account: five days of 12 h', 825, $credit([12, 12, 12, 12, 12]));
check('account: open, 6th day in a week of 48 h', null, $credit([8, 8, 8, 8, 8, 8]));
check('account: open, 12th hour in a week of 44 h', null, $credit([12, 8, 8, 8, 8]));
// A.1.3: 13.75 h x 30 = 412.50; one day of 8 h, the rest of 5:45 is a second one
check('account: value and days', [41250, 2], [TimeAccount::valueCents(825, $full), TimeAccount::days(825)]);
check('account: rest under 4 h is no day', [0, 1, 1], array_map(TimeAccount::days(...), [239, 240, 719]));

// --- AZV days taken (TZ 6.2, 6.3) ---
$left = static fn (int $days, int $taken): int => (new AzvBalance(true, null, new DateTimeImmutable('2026-06-30'), $days, $taken))->leftMinutes();
check('azv taken: 20 days, one taken', 0, $left(20, 1));
check('azv taken: 26 days, one taken', 180, $left(26, 1));
check('azv taken: before it is earned', -450, $left(5, 1));
check('azv taken: Monday to Friday', [true, true, false, false], array_map(static fn (string $d): bool => Azv::canBeTakenOn(new DateTimeImmutable($d)), ['2026-03-02', '2026-03-06', '2026-03-07', '2026-03-08']));
