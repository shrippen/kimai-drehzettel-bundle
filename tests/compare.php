<?php

/*
 * Compares settled weeks with the plugin's result, on your own machine only.
 * Usage: php tests/compare.php reference/weeks.json   (guide: tests/fixtures/ABGLEICH.md)
 */

require __DIR__ . '/autoload.php';
require __DIR__ . '/production.php';

if ($argc !== 2 || !is_file($argv[1])) {
    fwrite(STDERR, "Usage: php tests/compare.php <file>\n");
    exit(2);
}

$differences = 0;
set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
});

foreach (productionWeeks($argv[1]) as $week) {
    echo $week['name'], "\n";
    foreach (compareWeek($week) as $value => [$production, $plugin]) {
        $same = $production == $plugin;
        $differences += $same ? 0 : 1;
        printf("  %s %-16s production %s, plugin %s\n", $same ? 'ok  ' : 'DIFF', $value, json_encode($production), json_encode($plugin));
    }
}

echo "\n$differences differences\n";
exit($differences === 0 ? 0 : 1);
