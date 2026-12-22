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

$error = '';
try {
    compareWeek(['name' => 'x', 'person' => 'y']);
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
}
check('production: a key it does not know is refused', true, str_starts_with($error, 'Unknown: person.'));
