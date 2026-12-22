<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\Azv;
use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

// Reduced weekly gage (TV FFS TZ 5.3.3, 5.4.4, 5.7.1): 1040 = 80 % of 1300, an hour is 26, 25 % of it 6.50.
$reduced = Rulesets::tvFfs2024Reduced();
$week = static function (string $first, float ...$perDay) use ($reduced): WeekResult {
    $days = [];
    foreach ($perDay as $i => $hours) {
        $begin = new DateTimeImmutable("$first 08:00 +$i days");
        $category = match ($begin->format('N')) {
            '6' => DayCategory::SATURDAY,
            '7' => DayCategory::SUNDAY,
            default => DayCategory::WORKDAY,
        };
        $days[] = new DayInput($begin, $begin->modify('+' . (int) (60 * $hours) . ' minutes'), $category, breakMinutes: 0);
    }

    return weekCalc()->calc($days, $reduced, new PayTerms(PayKind::WEEKLY, 104000));
};
// Hours at 25 % and 50 % of the whole week, then its pay.
$paid = static function (WeekResult $r): array {
    $sums = [array_sum(array_map(static fn ($s): int => $s->minutes, $r->weeklyShares)), 0];
    foreach ($r->days as $day) {
        foreach ($day->dailyShares as $tier => $share) {
            $sums[$tier] += $share->minutes;
        }
    }

    return [$sums[0] / 60, $sums[1] / 60, $r->totalCents];
};
$monday = '2026-03-02';
check('reduced: 5 x 8 h is the gage', [0, 0, 104000], $paid($week($monday, 8, 8, 8, 8, 8)));
// 45 x 26 + 5 x 6.50
check('reduced: 5 x 9 h', [5, 0, 120250], $paid($week($monday, 9, 9, 9, 9, 9)));
// 50 x 26 + 10 x 6.50
check('reduced: hours 41 to 50', [10, 0, 136500], $paid($week($monday, 10, 10, 10, 10, 10)));
// Owner: the 11th and 12th hour like TZ 5.4.3.2. 44 x 26 + 3 x 6.50 + 13
check('reduced: a day of 12 h', [3, 1, 117650], $paid($week($monday, 12, 8, 8, 8, 8)));
// Owner: over 8 h a day also below the 41st hour. Such hours are paid on top of the gage (TZ 5.4.4.2),
// they do not make up for the short days: 1040 + 2 x 26 + 2 x 6.50
check('reduced: a long day in a short week', [2, 0, 110500], $paid($week($monday, 10, 7, 7, 7, 7)));
// Owner: 25 % on the 6th day also with 36 h worked; each counts 8 h. 48 x 26 + 8 x 6.50 + Saturday 6 x 6.50
check('reduced: six short days', [8, 0, 133900], $paid($week($monday, 6, 6, 6, 6, 6, 6)));
// Owner: 25 % flat on the 6th day. 48 x 26 + 8 x 6.50 + Saturday 8 x 6.50
check('reduced: the 6th day', [8, 0, 135200], $paid($week($monday, 8, 8, 8, 8, 8, 8)));
// Owner: the 12th hour of a day has 50 % on the 6th day too. 52 x 26 + 11 x 6.50 + 13 + Saturday 12 x 6.50
check('reduced: 12 h on the 6th day', [11, 1, 151450], $paid($week($monday, 8, 8, 8, 8, 8, 12)));
// Tuesday to Saturday: the 5th day is a Saturday. 50 x 26 + 10 x 6.50 + Saturday 10 x 6.50
check('reduced: Saturday as the 5th day', [10, 0, 143000], $paid($week('2026-03-03', 10, 10, 10, 10, 10)));
// Seven days of 10 h: daily 7 x 2 h, weekly 16 h, all at 25 %. 70 x 26 + 30 x 6.50 + Saturday 65 + Sunday 75 % of 208
check('reduced: seven days', [30, 0, 223600], $paid($week($monday, 10, 10, 10, 10, 10, 10, 10)));
// Owner: a begun hour counts whole, like in the full contract (editable in the rules).
check('reduced: a begun hour', [1, 0, 104000 + 650 + 650], $paid($week($monday, 8.25, 7, 7, 7, 7)));

// TZ 5.7.1: a daily gage of a reduced contract is 1/8 per hour.
$day = weekCalc()->calc([new DayInput(new DateTimeImmutable('2026-03-02 08:00'), new DateTimeImmutable('2026-03-02 17:00'), breakMinutes: 0)], $reduced, new PayTerms(PayKind::DAILY, 20800));
check('reduced: daily gage', 20800 + 2600 + 650, $day->totalCents);

check('reduced: AZV by default', [true, false], [Azv::byDefault($reduced->name, new DateTimeImmutable('2026-01-01')), Azv::byDefault($reduced->name, new DateTimeImmutable('2025-04-30'))]);
