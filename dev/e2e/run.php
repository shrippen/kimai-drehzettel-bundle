<?php

/*
 * End-to-end tests: the plugin inside a running Kimai, over HTTP, as invented people.
 *
 *   dev/reset.sh                                      once, starts Kimai on :8091
 *   dev/e2e.sh [filter]                               all cases, or those whose name contains the filter
 *
 * Each cases/<topic>.php returns named closures. World sets up fresh data before each one.
 */

require '/opt/kimai/vendor/autoload.php';
require __DIR__ . '/World.php';
require __DIR__ . '/Browser.php';

final class Checks
{
    public static int $done = 0;
    public static int $failed = 0;
    public static string $case = '';
}

/** Text of the first element with the XPath. */
function textAt(string $html, string $path): string
{
    $page = new DOMDocument();
    @$page->loadHTML('<?xml encoding="utf-8"?>' . $html);

    return trim((string) (new DOMXPath($page))->query($path)->item(0)?->textContent);
}

function same(mixed $expected, mixed $actual, string $what): void
{
    Checks::$done++;
    if ($expected === $actual) {
        return;
    }

    Checks::$failed++;
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    echo 'FAIL ' . Checks::$case . ": $what\n  expected: " . json_encode($expected, $flags) . "\n  actual:   " . json_encode($actual, $flags) . "\n";
}

$filter = $argv[1] ?? '';
$world = new World();
foreach (glob(__DIR__ . '/cases/*.php') as $file) {
    foreach (require $file as $name => $case) {
        if ($filter !== '' && !str_contains(basename($file, '.php') . ' ' . $name, $filter)) {
            continue;
        }

        Checks::$case = $name;
        $world->reset();
        try {
            $case($world);
        } catch (Throwable $e) {
            same('no exception', $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine(), 'ran');
        }
    }
}
$world->clear();

echo "\n" . Checks::$done . ' checks, ' . Checks::$failed . " failures\n";
exit(Checks::$failed === 0 ? 0 : 1);
