<?php

require_once dirname(__DIR__) . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Domain\TimeAccount;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

// Overtime time account, TV FFS "Anlage Zeitkonto". Weeks from Monday on, credit as h:mm.
$credit = static function (Ruleset $rules, array $perDay, DayType $first = DayType::WORKDAY): string {
    $days = [];
    foreach ($perDay as $i => $hours) {
        $begin = new DateTimeImmutable("2026-03-02 08:00 +$i days");
        $days[] = new DayInput($begin, $begin->modify("+$hours hours"), $i === 5 ? DayCategory::SATURDAY : DayCategory::WORKDAY, breakMinutes: 0, type: $i === 0 ? $first : DayType::WORKDAY);
    }
    $minutes = TimeAccount::weekMinutes(weekCalc()->calc($days, $rules, null), $rules);

    return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
};
$full = Rulesets::tvFfs2024();
// A.1.1 (1): nothing up to 50 h, then the hours and the surcharges as time.
check('account: 5 x 10 h', '0:00', $credit($full, [10, 10, 10, 10, 10]));
check('account: 5 x 11 h', '6:15', $credit($full, [11, 11, 11, 11, 11]));
// TZ 5.4.3.2 S. 2: a surcharge also when the week stays under 50 h.
check('account: 4 x 11 h', '1:00', $credit($full, [11, 11, 11, 11]));
check('account: 5 x 12 h', '13:45', $credit($full, [12, 12, 12, 12, 12]));
check('account: 6 x 10 h', '13:45', $credit($full, [10, 10, 10, 10, 10, 10]));
// Owner: the 6th day after long ones starts at 50 h. 16:00 + 6 x 0:15 + 5 x 0:15 + 5 x 0:30
check('account: 6 x 11 h', '21:15', $credit($full, [11, 11, 11, 11, 11, 11]));
// Owner: a begun day counts 8 h (TZ 5.2.4). 58 h: 8:00 + 5 x 0:15 + 3 x 0:30
check('account: a short Saturday', '10:45', $credit($full, [10, 10, 10, 10, 10, 4]));
// 52 h: 2:00 + 4 x 0:15
check('account: a short Friday', '3:00', $credit($full, [11, 11, 11, 11, 4]));
// Owner: under 50 h only the surcharge of the 6th day, not its hours.
check('account: 6 x 8 h', '2:45', $credit($full, [8, 8, 8, 8, 8, 8]));
// Owner: the 12th hour stays with the pay, its surcharge goes to the account.
check('account: one day of 12 h', '0:45', $credit($full, [12, 8, 8, 8, 8]));
// Travel is no working time (TZ 12.1): 40 h of work.
check('account: a travel day', '0:00', $credit($full, [12, 10, 10, 10, 10], DayType::TRAVEL));

// A.1.2, reduced gage: from the 41st hour, plus 25 %.
$reduced = Rulesets::tvFfs2024Reduced();
check('account: reduced, 5 x 10 h', '12:30', $credit($reduced, [10, 10, 10, 10, 10]));
check('account: reduced, 5 x 8 h', '0:00', $credit($reduced, [8, 8, 8, 8, 8]));

// A.1.3 (1): 1/50 of the weekly gage per hour. 13:45 h x 30
$terms = new PayTerms(PayKind::WEEKLY, 150000);
check('account: value', 41250, TimeAccount::valueCents(825, $terms, $full));
check('account: value open or unknown', [null, null], [TimeAccount::valueCents(825, $terms, $reduced), TimeAccount::valueCents(825, new PayTerms(PayKind::WEEKLY, 0), $full)]);
check('account: applies', [true, true, false, false], [
    TimeAccount::appliesTo($full->name, PayKind::WEEKLY),
    TimeAccount::appliesTo($reduced->name, PayKind::WEEKLY),
    TimeAccount::appliesTo($full->name, PayKind::DAILY),
    TimeAccount::appliesTo(Rulesets::quarterHour()->name, PayKind::WEEKLY),
]);
