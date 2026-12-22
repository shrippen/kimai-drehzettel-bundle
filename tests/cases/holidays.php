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
$lookup = static fn (int $group): HolidayBundleLookup => new HolidayBundleLookup(new UserWorkContract(new PublicHolidayGroup($group)), $holidays);
$ask = static fn (HolidayBundleLookup $lookup, string $day): bool => $lookup->isHoliday(new App\Entity\User(), new DateTimeImmutable($day));

$berlin = $lookup(1);
check('holiday, asked twice', [true, true], [$ask($berlin, '2026-05-01 07:00'), $ask($berlin, '2026-05-01 09:00')]);
check('no holiday, asked twice', [false, false], [$ask($berlin, '2026-05-04'), $ask($berlin, '2026-05-04')]);
check('one query per day', 2, $holidays->queries);
check('another group', false, $ask($lookup(2), '2026-05-01'));
