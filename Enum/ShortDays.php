<?php

namespace KimaiPlugin\DrehzettelBundle\Enum;

/**
 * How a begun working day shorter than the minimum day is paid.
 *
 * MINIMUM: "Jeder angefangene Arbeitstag [...] wird mit mindestens 8 Stunden
 * berechnet" (TV FFS TZ 5.2.4), for pay and overtime.
 * WORKED: the worked time; what is missing is only shown as under-time.
 */
enum ShortDays: string
{
    case MINIMUM = 'minimum';
    case WORKED = 'worked';
}
