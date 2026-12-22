<?php

date_default_timezone_set('Europe/Berlin');

spl_autoload_register(static function (string $class): void {
    $prefix = 'KimaiPlugin\\DrehzettelBundle\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    require dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
});
