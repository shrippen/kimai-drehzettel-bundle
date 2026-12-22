<?php

require_once dirname(__DIR__) . '/support.php';
require_once dirname(__DIR__) . '/kimai.php';

use App\Entity\Timesheet;
use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Entity\Engagement;
use KimaiPlugin\DrehzettelBundle\Repository\FilmDayRepository;
use KimaiPlugin\DrehzettelBundle\Repository\TimesheetRangeRepository;
use KimaiPlugin\DrehzettelBundle\Service\DayInputBuilder;
use KimaiPlugin\DrehzettelBundle\Service\DayNotes;
use KimaiPlugin\DrehzettelBundle\Service\FilmTime;
use KimaiPlugin\DrehzettelBundle\Service\NullHolidayLookup;

// The entry form's switch "Shooting day": an entry with the switch off does not count.
$entry = static fn (string $begin, string $end): Timesheet => new Timesheet(new DateTime($begin), new DateTime($end));
$shoot = $entry('2026-03-02 08:00', '2026-03-02 18:00');
$office = $entry('2026-03-02 18:30', '2026-03-02 21:00');
$sick = $entry('2026-03-03 08:00', '2026-03-03 16:00');

$builder = new DayInputBuilder(
    new class([$shoot, $office, $sick]) extends TimesheetRangeRepository {
        public function __construct(private readonly array $entries)
        {
        }

        public function findClosed(App\Entity\User $user, App\Entity\Project $project, DateTimeImmutable $from, DateTimeImmutable $to): array
        {
            return $this->entries;
        }
    },
    new class extends FilmDayRepository {
        public function __construct()
        {
        }

        public function findRange(Engagement $engagement, DateTimeImmutable $from, DateTimeImmutable $to): array
        {
            return [];
        }
    },
    new NullHolidayLookup(),
    new class extends DayNotes {
        public function __construct()
        {
        }

        public function byDate(Engagement $engagement, DateTimeImmutable $from, DateTimeImmutable $to): array
        {
            return [];
        }
    },
);
$engagement = new Engagement();
$engagement->setUser(new App\Entity\User());
$engagement->setProject(new App\Entity\Project());
$engagement->setValidFrom(new DateTimeImmutable('2026-03-01'));

$monday = new DateTimeImmutable('2026-03-02');
$nextMonday = $monday->modify('+7 days');
$days = static fn (): array => array_map(static fn (DayInput $i): string => $i->begin->format('d. H:i') . '-' . $i->end->format('H:i'), $builder->build($engagement, $monday, $nextMonday));

$all = ['02. 08:00-21:00', '03. 08:00-16:00'];
check('film time: every entry counts at first', [$all, []], [$days(), $builder->leftOutDates($engagement, $monday, $nextMonday)]);

FilmTime::leaveOut($office, FilmTime::stored($office));
FilmTime::leaveOut($sick, FilmTime::stored($sick));
check('film time: switched off', ['02. 08:00-18:00'], $days());
check('film time: no shooting day for AZV', 1, $builder->shootingDays($engagement, $monday, $nextMonday));
check('film time: dates left out', ['2026-03-02', '2026-03-03'], $builder->leftOutDates($engagement, $monday, $nextMonday));

FilmTime::include($office, FilmTime::stored($office));
FilmTime::include($sick, FilmTime::stored($sick));
FilmTime::include($shoot, FilmTime::stored($shoot));
check('film time: switched on again', [$all, null], [$days(), FilmTime::stored($shoot)]);
