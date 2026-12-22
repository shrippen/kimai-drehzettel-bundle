<?php

require_once dirname(__DIR__) . '/support.php';
require_once dirname(__DIR__) . '/kimai.php';

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetCodec;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Domain\TimeAccount;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;
use KimaiPlugin\DrehzettelBundle\Service\DayInputBuilder;
use KimaiPlugin\DrehzettelBundle\Service\EngagementService;
use KimaiPlugin\DrehzettelBundle\Service\FilmWeekService;
use KimaiPlugin\DrehzettelBundle\Service\TimeAccountService;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;

// Overtime time account, TV FFS "Anlage Zeitkonto". Weeks from Monday on, credit as h:mm.
$account = static function (Ruleset $rules, array $perDay, DayType $first = DayType::WORKDAY): array {
    $days = [];
    foreach ($perDay as $i => $hours) {
        $begin = new DateTimeImmutable("2026-03-02 08:00 +$i days");
        $days[] = new DayInput($begin, $begin->modify("+$hours hours"), $i === 5 ? DayCategory::SATURDAY : DayCategory::WORKDAY, breakMinutes: 0, type: $i === 0 ? $first : DayType::WORKDAY);
    }
    $week = weekCalc()->calc($days, $rules, new PayTerms(PayKind::WEEKLY, 150000));
    $hm = static fn (int $minutes): string => sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);

    return [$hm(TimeAccount::weekMinutes($week, $rules)), $hm(TimeAccount::unpaidMinutes($week, $rules))];
};
$credit = static fn (...$args): string => $account(...$args)[0];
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
// 25 % for each of them, also where the pay has 50 %: 20:00 + 5:00
check('account: reduced, 5 x 12 h', '25:00', $credit($reduced, [12, 12, 12, 12, 12]));
check('account: reduced, 5 x 8 h', '0:00', $credit($reduced, [8, 8, 8, 8, 8]));

// The pay counts a short day as worked. 5 x 10 h and 4 h: 5 h over the gage are paid, 10:45 credited.
check('account: not in the pay', [['10:45', '5:45'], ['3:00', '2:00'], ['13:45', '0:00']], [
    $account($full, [10, 10, 10, 10, 10, 4]),
    $account($full, [11, 11, 11, 11, 4]),
    $account($full, [10, 10, 10, 10, 10, 10]),
]);
// Filled up to the weekly gage, a short day among the first five is paid. 54 h + 6 h filled = 60 h
check('account: short day filled up', ['0:00', '0:00', '0:00', '0:00'], array_map(static fn (array $w): string => $account(...$w)[1], [
    [$full, [10, 10, 10, 10, 4, 10]],
    [$full, [10, 10, 10, 4, 4, 10]],
    [Rulesets::tvFfs2024Reduced(), [11, 11, 11, 11, 4]],
    [Rulesets::tvFfs2024Reduced(), [8, 8, 8, 8, 4, 8]],
]));
// An entry without duration is no begun day; own rules may have no minimum day.
check('account: empty entry', '0:00', $credit($full, [10, 10, 10, 10, 10, 0]));
$noMinimum = RulesetCodec::fromArray(['minDayMinutes' => 0] + RulesetCodec::toArray($full));
check('account: no minimum day', ['5:00', '0:00'], $account($noMinimum, [10, 10, 10, 10, 10, 4]));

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

// Several weeks: 5 x 11 h, then 5 x 10 h and a Sunday entered in Los Angeles, already Monday in Berlin.
$engagement = new Engagement();
$engagement->setUser(new App\Entity\User());
$engagement->setGageCents(150000);
$engagement->setRulesetName($full->name);
$engagement->setRules(RulesetCodec::toArray($full));
$engagement->setValidFrom(new DateTimeImmutable('2026-03-01'));
$film = static fn (string $begin, int $hours): DayInput => new DayInput($at = new DateTimeImmutable($begin, new DateTimeZone('America/Los_Angeles')), $at->modify("+$hours hours"), breakMinutes: 0);
$entries = [];
foreach (['02', '03', '04', '05', '06'] as $day) {
    $entries[] = $film("2026-03-$day 08:00", 11);
}
foreach (['09', '10', '11', '12', '13'] as $day) {
    $entries[] = $film("2026-03-$day 08:00", 10);
}
$entries[] = $film('2026-03-15 18:00', 10);
$inputs = new class($entries) extends DayInputBuilder {
    public function __construct(private readonly array $all)
    {
    }

    public function build(Engagement $engagement, DateTimeImmutable $from, DateTimeImmutable $to, array $drafts = []): array
    {
        return array_values(array_filter($this->all, static fn (DayInput $i): bool => $i->begin->format('Y-m-d') >= $from->format('Y-m-d') && $i->begin->format('Y-m-d') < $to->format('Y-m-d')));
    }
};
$engagements = new class extends EngagementService {
    public function __construct()
    {
    }
};
$weeks = new FilmWeekService($inputs, weekCalc(), dayCalc(), $engagements, azvDays());
$service = new TimeAccountService($weeks, $engagements);
$until = static fn (string $date): DateTimeImmutable => new DateTimeImmutable($date, new DateTimeZone('Europe/Berlin'));
check('account: up to a week', [375, 375 + 825], [$service->balance($engagement, $until('2026-03-09'))->minutes, $service->balance($engagement, $until('2026-03-16'))->minutes]);
check('account: current week given', 375 + 825, $service->balance($engagement, $until('2026-03-16'), $weeks->week($engagement, 2026, 11))->minutes);
check('account: week not over', 375, $service->balance($engagement, $until('2026-03-15'))->minutes);
