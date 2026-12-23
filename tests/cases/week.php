<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetCodec;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;
use KimaiPlugin\DrehzettelBundle\Enum\ShortDays;

$tv = Rulesets::tvFfs2024();
$app = Rulesets::quarterHour();

// Mon-Fri 10:00 work each = exactly 50 h, no weekly overtime.
$week = [];
foreach (['16', '17', '18', '19', '20'] as $d) {
    $week[] = shift("2025-06-$d", '08:00', '18:45', 45);
}
$r = weekCalc()->calc($week, $tv, null);
check('50 h no pool', 0, $r->weeklyPoolMinutes);
check('50 h work', 3000, $r->workMinutes);

// Saturday 8 h is the 6th day: TV FFS pools it as weekly overtime.
// 5 h at 25 %, 3 h at 50 %.
$saturday = shift('2025-06-21', '08:00', '16:45', 45, category: DayCategory::SATURDAY);
$r = weekCalc()->calc([...$week, $saturday], $tv, null);
check('tv 6th day pool', 480, $r->weeklyPoolMinutes);
check('tv 6th day shares', [300, 180], shareMinutes($r->weeklyShares));

// Same week with the app rules: fixed 25 % on the 6th day, no pool.
$r = weekCalc()->calc([...$week, $saturday], $app, null);
check('app 6th day no pool', 0, $r->weeklyPoolMinutes);
check('app 6th day share', 2500, $r->days[5]->dayCountShare?->basisPoints);

// Regular hours above 50 h: 5 x 11:00 work, daily overtime excluded -> counted 5 x 10:00.
$long = [];
foreach (['16', '17', '18', '19', '20'] as $d) {
    $long[] = shift("2025-06-$d", '08:00', '19:45', 45);
}
$r = weekCalc()->calc($long, $tv, null);
check('daily overtime not in weekly base', 0, $r->weeklyPoolMinutes);

// Weekly pay adds the pooled surcharge of the 6th day.
// 5 h * 31.62 * 25 % + 3 h * 31.62 * 50 % = 86.955 -> 86.96 EUR.
$terms = new PayTerms(PayKind::WEEKLY, 158100, 0);
$r = weekCalc()->calc([...$week, $saturday], $tv, $terms);
check('tv weekly cents', 8696, $r->weeklyCents);

// TZ 5.3.1: the weekly gage covers a five-day week with up to 50 h. Gage 1500, an hour is 30.
$gage = new PayTerms(PayKind::WEEKLY, 150000);
$hours = static function (array $perDay, DayType $first = DayType::WORKDAY): array {
    $days = [];
    foreach ($perDay as $i => $worked) {
        $begin = new DateTimeImmutable('2025-06-16 08:00 +' . $i . ' days');
        $category = $i === 5 ? DayCategory::SATURDAY : DayCategory::WORKDAY;
        $days[] = new DayInput($begin, $begin->modify("+$worked hours"), $category, breakMinutes: 0, type: $i === 0 ? $first : DayType::WORKDAY);
    }

    return $days;
};
$full = static function (array $days, ?PayTerms $terms = null) use ($tv, $gage): array {
    $r = weekCalc()->calc($days, $tv, $terms ?? $gage);

    return [$r->fillMinutes, $r->totalCents];
};
// 40 h worked, 10 h filled up.
check('full gage: 5 x 8 h', [600, 150000], $full($hours([8, 8, 8, 8, 8])));
check('full gage: 5 x 10 h', [0, 150000], $full($hours([10, 10, 10, 10, 10])));
check('full gage: four days pay worked time', [0, 96000], $full($hours([8, 8, 8, 8])));
// "Die 12. Tagesarbeitsstunde ist mit Minderstunden [...] nicht verrechenbar": 11 + 4 x 8 = 43, 7 h
// filled up. 51 x 30 + 25 % and 50 % of an hour.
check('full gage: the 12th hour comes on top', [420, 155250], $full($hours([12, 8, 8, 8, 8])));
// TZ 5.4.3.1: the 6th day is paid on top. 1500 + 8 x 30 + 5 h at 25 %, 3 h at 50 % + Saturday 8 h at 25 %.
check('full gage: the 6th day comes on top', [600, 188250], $full($hours([8, 8, 8, 8, 8, 8])));
// Friday entered as 6th day by hand: still five days worked, the surcharge comes on top.
$sixth = $hours([8, 8, 8, 8]);
$sixth[] = new DayInput(new DateTimeImmutable('2025-06-20 08:00'), new DateTimeImmutable('2025-06-20 16:00'), breakMinutes: 0, productionDay: 6);
check('full gage: a day number set by hand keeps it', [600, 158250], $full($sixth));
// A travel day is one of the five (owner), its hours are paid like work (TZ 12.1): 40 h + 10 h.
check('full gage: a travel day is one of the five', [600, 150000], $full($hours([8, 8, 8, 8, 8], DayType::TRAVEL)));
// Not needed as the fifth day it comes on top: 5 x 8 h filled up, 5 h of travel, Saturday 8 h at 25 %.
check('full gage: travel beside five working days', [600, 171000], $full($hours([5, 8, 8, 8, 8, 8], DayType::TRAVEL)));

// TZ 5.2.4: a begun day counts 8 h, for pay and overtime. 1500 + 8 x 30 + 5 h at 25 %, 3 h at 50 %;
// the Saturday surcharge stays on the 4 h worked.
check('short day: the 6th day', [0, 185250], $full($hours([10, 10, 10, 10, 10, 4])));
check('short day: two days', [0, 54000], $full($hours([10, 4])));
check('short day: inside a full week', [120, 150000], $full($hours([10, 10, 10, 10, 4])));
// The 12th hour rule is about working hours: 12 h of travel + 32 h + 6 h filled up.
check('full gage: a long travel day', [360, 150000], $full($hours([12, 8, 8, 8, 8], DayType::TRAVEL)));
check('short day: travel time stays', [0, 42000], $full($hours([4, 10], DayType::TRAVEL)));
check('short day: an entry without time', [0, 30000], $full($hours([10, 0])));
// "Jeder angefangene Arbeitstag": also one the break takes up, here 30 min and the standard break of 45.
$aborted = shift('2025-06-16', '08:00', '08:30');
check('short day: shorter than its break', [0, 24000], $full([$aborted]));
check('short day: a sixth day shorter than its break', [0, 182250], $full([...$hours([10, 10, 10, 10, 10]), shift('2025-06-21', '08:00', '08:30')]));
$aborted = weekCalc()->calc([$aborted], $tv, $gage)->days[0];
check('short day: figures of a day shorter than its break', [0, 480, 480], [$aborted->workMinutes, $aborted->underMinutes, $aborted->paidMinutes]);
// Owner: a begun Sunday or holiday has its whole-day surcharge, however short.
// 1 May: 8 x 30 + 100 % of 300. Sunday as 6th day: 1500 + 8 x 30 + 5 h at 25 %, 3 h at 50 % + 75 % of 300.
$holiday = shift('2025-05-01', '08:00', '08:30', category: DayCategory::HOLIDAY);
check('short holiday: whole surcharge', [0, 54000], $full([$holiday]));
check('short holiday: with a daily gage', [0, 60000], $full([$holiday], new PayTerms(PayKind::DAILY, 30000)));
check('short holiday: Sunday as sixth day', [0, 204750], $full([...$hours([10, 10, 10, 10, 10]), shift('2025-06-22', '08:00', '08:30', category: DayCategory::SUNDAY)]));
check('short holiday: an entry without time', [0, 0], $full([new DayInput(at('2025-05-01', '08:00'), at('2025-05-01', '08:00'), DayCategory::HOLIDAY)]));
// Past midnight the surcharge is pro rata up to 4 h (TZ 5.6.3 S. 3): of no working time nothing. 8 x 30 + the night at 25 %, 30 min rounded up to 1 h.
$night = new DayInput(at('2025-05-01', '23:45'), at('2025-05-02', '00:15'), DayCategory::HOLIDAY, nextCategory: DayCategory::WORKDAY);
check('short holiday: past midnight pro rata', [0, 24750], $full([$night]));
// No working time on the Sunday: nothing to waive for a staggered shoot either.
$intoSunday = new DayInput(at('2025-06-21', '23:45'), at('2025-06-22', '00:15'), DayCategory::SATURDAY, nextCategory: DayCategory::SUNDAY);
check('short holiday: no waived Sunday without work', null, weekCalc()->calc([$intoSunday], $tv, $gage)->days[0]->waivedCategory);
// Rounded to the nearest quarter both ends are midnight: no presence left to split.
$nearest = RulesetCodec::toArray($tv);
$nearest['workRounding'] = ['unit' => 15, 'mode' => 'nearest'];
$minute = new DayInput(at('2025-05-01', '23:59'), at('2025-05-02', '00:01'), DayCategory::HOLIDAY, nextCategory: DayCategory::WORKDAY);
check('short holiday: rounded away', 24000, weekCalc()->calc([$minute], RulesetCodec::fromArray($nearest), $gage)->totalCents);
// Shown as before: 4 h worked, 4 h missing.
$short = weekCalc()->calc($hours([4]), $tv, $gage)->days[0];
check('short day: figures', [240, 240, 480], [$short->workMinutes, $short->underMinutes, $short->paidMinutes]);
// Stored rules without the option: TV FFS copies follow the tariff, own rulesets keep their amounts.
$stored = RulesetCodec::toArray($tv);
unset($stored['shortDays']);
check('short day: stored rules', [ShortDays::MINIMUM, ShortDays::WORKED], [RulesetCodec::fromArray($stored)->shortDays, RulesetCodec::fromArray(['name' => 'Eigenes'] + $stored)->shortDays]);

// Errors.
try {
    weekCalc()->calc([shift('2025-06-16', '08:00', '16:00'), shift('2025-06-16', '17:00', '20:00')], $tv, null);
    check('duplicate day throws', true, false);
} catch (InvalidArgumentException) {
    check('duplicate day throws', true, true);
}
try {
    weekCalc()->calc([shift('2025-06-16', '08:00', '16:00'), shift('2025-06-23', '08:00', '16:00')], $tv, null);
    check('two weeks throws', true, false);
} catch (InvalidArgumentException) {
    check('two weeks throws', true, true);
}
