<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Period;
use KimaiPlugin\DrehzettelBundle\Domain\PeriodSums;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

// Three weeks, the middle one across the turn of the month: Mon 30.3. - Sat 4.4.2026, 6 x 11 h.
$zone = new DateTimeZone('Europe/Berlin');
$rules = Rulesets::tvFfs2024();
$terms = new PayTerms(PayKind::WEEKLY, 158100);
$weekOf = static fn (string ...$dates) => weekCalc()->calc(array_map(static fn (string $d) => shift($d, '08:00', '19:45', 45, Catering::YES), $dates), $rules, $terms);
$weeks = [
    $weekOf('2026-03-23', '2026-03-24'),
    $weekOf('2026-03-30', '2026-03-31', '2026-04-01', '2026-04-02', '2026-04-03', '2026-04-04'),
    $weekOf('2026-04-07'),
];
$sum = static fn (Period $period): PeriodSums => PeriodSums::ofWeeks($weeks, $period, $rules);
$figures = static fn (PeriodSums $s): array => [$s->days, $s->work, ...$s->tiers, $s->night, $s->under, $s->catering, ...$s->weekly, $s->cents];
$add = static fn (array ...$rows): array => array_map(static fn (int ...$column): int => array_sum($column), ...$rows);

$march = $sum(Period::month(2026, 3, $zone));
$april = $sum(Period::month(2026, 4, $zone));
$single = array_map(static fn (int $week): array => $figures($sum(Period::week(2026, $week, $zone))), [13, 14, 15]);

check('sums: month days', [4, 5], [$march->days, $april->days]);
check('sums: march work', 4 * 11 * 60, $march->work);
check('sums: months add up to the weeks', $add(...$single), $add($figures($march), $figures($april)));
check('sums: weeks add up to the calculator', array_sum(array_column($weeks, 'totalCents')), $march->cents + $april->cents);

// 66 h in the week: 16 h over 50 h, less 6 h already paid as daily overtime. Counts once, in April
// with the last working day.
check('sums: weekly overtime of march', 0, array_sum($march->weekly));
check('sums: weekly overtime of april', 10 * 60, array_sum($april->weekly));
check('sums: weekly pay is in april', $weeks[1]->weeklyCents, $april->cents - array_sum(array_map(static fn ($d): int => (int) $d->amountCents, [...array_slice($weeks[1]->days, 2), ...$weeks[2]->days])));
check('sums: empty month', [0, 0, 0], [$sum(Period::month(2026, 5, $zone))->days, $sum(Period::month(2026, 5, $zone))->work, $sum(Period::month(2026, 5, $zone))->cents]);
