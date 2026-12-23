<?php

require_once dirname(__DIR__) . '/support.php';
require_once dirname(__DIR__) . '/kimai.php';
require_once dirname(__DIR__) . '/holidays.php';

use KimaiPlugin\DrehzettelBundle\Service\Holiday\HolidayBundleLookup;
use KimaiPlugin\HolidayBundle\Entity\PublicHolidayGroup;
use KimaiPlugin\HolidayBundle\Repository\PublicHolidayRepository;
use KimaiPlugin\HolidayBundle\Service\UserWorkContract;

// The overview asks for the same days once per engagement: one query per day and group is enough.
$holidays = new PublicHolidayRepository(['1|2026-05-01']);
$contract = new UserWorkContract(new PublicHolidayGroup(1));
$lookup = new HolidayBundleLookup($contract, $holidays);
$ask = static fn (string $day): bool => $lookup->isHoliday(new App\Entity\User(), new DateTimeImmutable($day));

check('holiday, asked twice', [true, true], [$ask('2026-05-01 07:00'), $ask('2026-05-01 09:00')]);
check('no holiday, asked twice', [false, false], [$ask('2026-05-04'), $ask('2026-05-04')]);
check('one query per day', 2, $holidays->queries);

// The next engagement in the list belongs to somebody with another group.
$contract->group = new PublicHolidayGroup(2);
check('another group', false, $ask('2026-05-01'));
