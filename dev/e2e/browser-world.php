<?php

/*
 * Data for the browser tests (browser.cjs): two shooting days of mia, printed as JSON.
 * With the argument "clear" it removes them again.
 */

require '/opt/kimai/vendor/autoload.php';
require __DIR__ . '/World.php';

$world = new World();
if (($argv[1] ?? '') === 'clear') {
    $world->clear();
    exit(0);
}

$world->reset();
$world->entry('mia', '2026-03-02 08:00', '2026-03-02 19:45', 'Regen');
$world->entry('mia', '2026-03-03 09:00', '2026-03-03 22:30');
echo json_encode(['engagement' => $world->engagement('mia'), 'password' => World::PASSWORD]), "\n";
