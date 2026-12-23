<?php

require_once dirname(__DIR__) . '/support.php';
require_once dirname(__DIR__) . '/kimai.php';

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\RulesetCodec;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Service\DayInputBuilder;
use KimaiPlugin\DrehzettelBundle\Service\EngagementService;
use KimaiPlugin\DrehzettelBundle\Service\EngagementTotals;
use KimaiPlugin\DrehzettelBundle\Service\FilmWeekService;
use KimaiPlugin\DrehzettelBundle\Service\TimeAccountService;

// Totals of the overview: 11 h on each given day, counted up to this week's Sunday or the last day.
$engagements = new class extends EngagementService {
    public function __construct()
    {
    }
};
$logger = new class implements Psr\Log\LoggerInterface {
    public array $lines = [];

    public function error(string $message, array $context = []): void
    {
        $this->lines[] = $context['error'];
    }
};
$totals = static function (?string $validTo, string $validFrom, string ...$days) use ($engagements, $logger): array {
    $engagement = new Engagement();
    $engagement->setUser(new App\Entity\User());
    $engagement->setGageCents(158100);
    $engagement->setRules(RulesetCodec::toArray(Rulesets::tvFfs2024()));
    $engagement->setValidFrom(new DateTimeImmutable($validFrom));
    $engagement->setValidTo($validTo === null ? null : new DateTimeImmutable($validTo));

    // Fixed entries in [from, to), like DayInputBuilder reads them.
    $inputs = new class(array_map(static fn (string $day): DayInput => shift(date('Y-m-d', strtotime($day)), '08:00', '19:45', 45), $days)) extends DayInputBuilder {
        public function __construct(private readonly array $all)
        {
        }

        public function build(Engagement $engagement, DateTimeImmutable $from, DateTimeImmutable $to, array $drafts = []): array
        {
            return array_values(array_filter($this->all, static fn (DayInput $i): bool => $i->begin >= $from && $i->begin < $to));
        }
    };
    $weeks = new FilmWeekService($inputs, weekCalc(), dayCalc(), $engagements, azvDays());
    $sums = (new EngagementTotals($weeks, $engagements, new TimeAccountService($weeks, $engagements), $logger))->current($engagement)->sums;

    return [$sums->days, $sums->work, $sums->cents > 0];
};

$week = ['monday last week', 'tuesday last week', 'monday this week', 'sunday this week', 'monday next week'];
check('totals: up to this Sunday', [4, 4 * 11 * 60, true], $totals(null, '-1 month', ...$week));
check('totals: contract over in the middle of a week', [1, 11 * 60, true], $totals('monday last week', '-1 month', ...$week));
check('totals: contract ends later', 4, $totals('+1 month', '-1 month', ...$week)[0]);
check('totals: not started', [0, 0, false], $totals(null, '+1 month', ...$week));

// Rules with a weekly gage for 0 hours cannot be calculated: null and logged, the other one still counts.
$one = static function (int $id, array $rules): Engagement {
    $engagement = new class($id) extends Engagement {
        public function __construct(private readonly int $number)
        {
        }

        public function getId(): ?int
        {
            return $this->number;
        }
    };
    $engagement->setUser(new App\Entity\User());
    $engagement->setGageCents(158100);
    $engagement->setRules($rules);
    $engagement->setValidFrom(new DateTimeImmutable('-1 month'));

    return $engagement;
};
$monday = new class extends DayInputBuilder {
    public function __construct()
    {
    }

    public function build(Engagement $engagement, DateTimeImmutable $from, DateTimeImmutable $to, array $drafts = []): array
    {
        $day = shift(date('Y-m-d', strtotime('monday last week')), '08:00', '19:45', 45);

        return $day->begin >= $from && $day->begin < $to ? [$day] : [];
    }
};
$rules = RulesetCodec::toArray(Rulesets::tvFfs2024());
$weeks = new FilmWeekService($monday, weekCalc(), dayCalc(), $engagements, azvDays());
$all = (new EngagementTotals($weeks, $engagements, new TimeAccountService($weeks, $engagements), $logger))->all([$one(1, ['weeklyGageHours' => 0] + $rules), $one(2, $rules)]);
check('totals: one that cannot be calculated', [null, 11 * 60, ['The rules name a gage for 0 hours.']], [$all[1], $all[2]?->sums->work, $logger->lines]);
