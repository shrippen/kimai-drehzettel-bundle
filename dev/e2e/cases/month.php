<?php

// Month page: opens empty and filled, leads to its weeks.

return [
    'month page lists its weeks' => static function (World $world): void {
        $mia = $world->browser('mia');
        $base = '/de/drehzettel/' . $world->engagement('mia');
        same([200, true], [($empty = $mia->get("$base/month/2026/3"))['status'], str_contains($empty['body'], 'Keine Drehtage in diesem Monat.')], 'empty month');

        $world->entry('mia', '2026-03-30 08:00', '2026-03-30 19:45');
        $world->entry('mia', '2026-04-01 08:00', '2026-04-01 19:45');
        foreach (['2026/3', '2026/4'] as $month) {
            $page = $mia->get("$base/month/$month");
            same([200, 1], [$page['status'], substr_count($page['body'], 'class="fw-medium" href="' . $base . '/week/2026/14"')], "$month links week 14");
            same(true, str_contains($page['body'], 'Monatswechsel'), "$month explains the split week");
        }

        same(200, $mia->get("$base/month")['status'], 'current month');
        same(404, $mia->get("$base/month/2026/13")['status'], 'month 13');
        same(true, str_contains($mia->get("$base/week/2026/10")['body'], "$base/month/2026/3"), 'week page links the month');
    },
];
