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

    'dates stay the same for a viewer in another time zone' => static function (World $world): void {
        $world->entry('mia', '2026-03-02 00:15', '2026-03-02 10:00');
        $world->run('DELETE FROM kimai2_user_preferences WHERE user_id = ? AND name = "timezone"', [$world->userId('lea')]);
        $world->run('INSERT INTO kimai2_user_preferences (user_id, name, value) VALUES (?, "timezone", "Europe/London")', [$world->userId('lea')]);
        $lea = $world->browser('lea');
        $base = '/de/drehzettel/' . $world->engagement('mia');

        $month = $lea->get("$base/month/2026/3")['body'];
        same(true, str_contains($month, '01.03.2026 – 31.03.2026'), 'month');
        same(true, str_contains($month, '02.03.2026'), 'week in the month');
        same(true, str_contains($lea->get("$base/week/2026/10")['body'], '02.03.2026 – 08.03.2026'), 'week');
    },
];
