<?php

/*
 * Every macro the templates call must exist in the vendored kit: Twig finds a missing one
 * only when the page is opened.
 */

$views = dirname(__DIR__, 2) . '/Resources/views';
preg_match_all('/{%-? macro (\w+)/', file_get_contents("$views/_kit/macros.html.twig"), $macros);

$missing = [];
foreach (array_merge(glob("$views/drehzettel/*.twig"), glob("$views/drehzettel/*/*.twig")) as $file) {
    preg_match_all('/\bkit\.(\w+)\(/', file_get_contents($file), $calls);
    foreach (array_diff($calls[1], $macros[1]) as $name) {
        $missing[] = basename($file) . ": $name";
    }
}
check('kit: macros the templates call', [], $missing);
