<?php

require_once __DIR__ . '/support.php';

use KimaiPlugin\DrehzettelBundle\Domain\DayInput;
use KimaiPlugin\DrehzettelBundle\Domain\PayTerms;
use KimaiPlugin\DrehzettelBundle\Domain\Ruleset;
use KimaiPlugin\DrehzettelBundle\Domain\Rulesets;
use KimaiPlugin\DrehzettelBundle\Domain\Share;
use KimaiPlugin\DrehzettelBundle\Domain\WeekResult;
use KimaiPlugin\DrehzettelBundle\Enum\Catering;
use KimaiPlugin\DrehzettelBundle\Enum\DayCategory;
use KimaiPlugin\DrehzettelBundle\Enum\DayType;
use KimaiPlugin\DrehzettelBundle\Enum\PayKind;

/*
 * Weeks as a production settled them, set against the plugin's result (fixtures/ABGLEICH.md).
 * Times are "H:MM", amounts are in the contract's currency (1987.50).
 */

const WEEK_NEEDED = ['name', 'ruleset', 'days', 'expected'];
const WEEK_KEYS = [...WEEK_NEEDED, 'source', 'weekly_gage', 'daily_gage', 'catering_deduction', 'holidays'];
const DAY_NEEDED = ['date', 'begin', 'end'];
const DAY_KEYS = [...DAY_NEEDED, 'break', 'catering', 'travel', 'extra_pay'];

/** @return list<array<string, mixed>> */
function productionWeeks(string $file): array
{
    $data = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    checkKeys($data, ['weeks'], ['weeks']);

    return $data['weeks'];
}

/**
 * Only what the production's sheet shows is compared.
 *
 * @param array<string, mixed> $week
 * @return array<string, array{mixed, mixed}> value name => [production, plugin]
 */
function compareWeek(array $week): array
{
    checkKeys($week, WEEK_NEEDED, WEEK_KEYS);
    $result = weekCalc()->calc(settledDays($week), weekRules($week), weekTerms($week));
    $actual = weekValues($result);
    checkKeys($week['expected'], [], array_keys($actual));

    $pairs = [];
    foreach ($week['expected'] as $key => $expected) {
        $pairs[$key] = [is_numeric($expected) ? number_format($expected, 2, '.', '') : $expected, $actual[$key]];
    }

    return $pairs;
}

// A typing error must not pass as "nothing to compare", and a name must not slip in.
function checkKeys(array $data, array $needed, array $known): void
{
    $missing = array_diff($needed, array_keys($data));
    if ($missing !== []) {
        throw new InvalidArgumentException('Missing: ' . implode(', ', $missing) . '.');
    }

    $unknown = array_diff(array_keys($data), $known);
    if ($unknown !== []) {
        throw new InvalidArgumentException('Unknown: ' . implode(', ', $unknown) . '. Known: ' . implode(', ', $known) . '.');
    }
}

function weekRules(array $week): Ruleset
{
    return match ($week['ruleset']) {
        'tv_ffs_2024' => Rulesets::tvFfs2024(),
        'tv_ffs_2024_reduced' => Rulesets::tvFfs2024Reduced(),
        'quarter_hour' => Rulesets::quarterHour(),
        default => throw new InvalidArgumentException("Unknown ruleset '{$week['ruleset']}'. Known: tv_ffs_2024, tv_ffs_2024_reduced, quarter_hour."),
    };
}

function weekTerms(array $week): PayTerms
{
    if (isset($week['daily_gage']) === isset($week['weekly_gage'])) {
        throw new InvalidArgumentException('Give weekly_gage or daily_gage.');
    }

    $kind = isset($week['daily_gage']) ? PayKind::DAILY : PayKind::WEEKLY;

    return new PayTerms($kind, cents($week['daily_gage'] ?? $week['weekly_gage']), cents($week['catering_deduction'] ?? 0));
}

/** @return list<DayInput> */
function settledDays(array $week): array
{
    // Dates, not a mark on the day: a night can end in a holiday on which no day begins.
    $holidays = $week['holidays'] ?? [];
    foreach ($holidays as $date) {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new InvalidArgumentException("Holiday '$date': write it as 2026-05-01.");
        }
    }

    return array_map(static function (array $day) use ($holidays): DayInput {
        checkKeys($day, DAY_NEEDED, DAY_KEYS);
        $shift = shift($day['date'], $day['begin'], $day['end'], $day['break'] ?? null);
        $next = $shift->begin->setTime(0, 0)->modify('+1 day');

        return new DayInput(
            $shift->begin,
            $shift->end,
            dateCategory($shift->begin, $holidays),
            ($day['travel'] ?? false) ? DayType::TRAVEL : DayType::WORKDAY,
            ($day['catering'] ?? false) ? Catering::YES : Catering::NO,
            $shift->breakMinutes,
            extraPayCents: cents($day['extra_pay'] ?? 0),
            nextCategory: $shift->end > $next ? dateCategory($next, $holidays) : null,
        );
    }, $week['days']);
}

/** @param list<string> $holidays dates */
function dateCategory(DateTimeImmutable $date, array $holidays): DayCategory
{
    if (in_array($date->format('Y-m-d'), $holidays, true)) {
        return DayCategory::HOLIDAY;
    }

    return match ($date->format('N')) {
        '6' => DayCategory::SATURDAY,
        '7' => DayCategory::SUNDAY,
        default => DayCategory::WORKDAY,
    };
}

/** @return array<string, mixed> */
function weekValues(WeekResult $result): array
{
    $daily = array_merge(...array_map(static fn ($day): array => $day->dailyShares, $result->days));

    return [
        'work' => hours($result->workMinutes),
        'night' => hours($result->nightMinutes),
        'daily_overtime' => hoursByRate($daily),
        'weekly_overtime' => hoursByRate($result->weeklyShares),
        'day_pay' => array_map(static fn ($day): float => $day->amountCents / 100, $result->days),
        'pay' => number_format($result->totalCents / 100, 2, '.', ''),
    ];
}

/**
 * @param list<Share> $shares
 * @return array<string, string> {"25 %": "5:00"}, rates without time left out
 */
function hoursByRate(array $shares): array
{
    $minutes = [];
    foreach ($shares as $share) {
        $rate = $share->basisPoints / 100 . ' %';
        $minutes[$rate] = ($minutes[$rate] ?? 0) + $share->minutes;
    }

    return array_map('hours', array_filter($minutes));
}

function hours(int $minutes): string
{
    return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function cents(int|float $amount): int
{
    return (int) round($amount * 100);
}
