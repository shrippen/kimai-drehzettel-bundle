<?php

require_once dirname(__DIR__) . '/production.php';

/*
 * Invented weeks for the cases no exported timesheet covers: weekly overtime, 6th and 7th day,
 * Saturday, Sunday, holiday, night into the weekend. The expected amounts are worked out by hand
 * from the tariff text ("source"), not taken from the plugin.
 */

foreach (productionWeeks(dirname(__DIR__) . '/fixtures/production_weeks.json') as $week) {
    foreach (compareWeek($week) as $value => [$production, $plugin]) {
        check("production: {$week['name']}: $value", true, $production == $plugin);
    }
}

$refusal = static function (array $week): string {
    try {
        compareWeek($week);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
};
$empty = ['name' => 'x', 'ruleset' => 'tv_ffs_2024', 'days' => [], 'expected' => []];
check('production: a key it does not know is refused', true, str_starts_with($refusal($empty + ['person' => 'y']), 'Unknown: person.'));
check('production: a missing key is named', 'Missing: days, expected.', $refusal(['name' => 'x', 'ruleset' => 'tv_ffs_2024']));
check('production: no gage', 'Give weekly_gage or daily_gage.', $refusal($empty));
check('production: a holiday in German spelling is refused', "Holiday '01.05.2026': write it as 2026-05-01.", $refusal(['weekly_gage' => 1500, 'holidays' => ['01.05.2026']] + $empty));
