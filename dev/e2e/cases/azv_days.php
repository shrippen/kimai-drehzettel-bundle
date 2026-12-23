<?php

// AZV days taken on the week page.

$week = static fn (World $world, int $week = 10): string => '/de/drehzettel/' . $world->engagement('mia') . "/week/2026/$week";
$press = static function (Browser $browser, string $page, array $button): array {
    return $browser->post("$page/azv", ['_token' => $browser->field($browser->get($page)['body'], '_token')] + $button);
};
$count = static fn (World $world): int => (int) $world->run('SELECT COUNT(*) FROM kimai2_ext_drehzettel_azv_day WHERE engagement_id = ?', [$world->engagement('mia')])->fetchColumn();

return [
    'an AZV day is taken and given back' => static function (World $world) use ($week, $press, $count): void {
        foreach (['02', '03', '04', '05'] as $day) {
            $world->entry('mia', "2026-03-$day 08:00", "2026-03-$day 18:45");
        }
        $mia = $world->browser('mia');
        $page = $mia->get($week($world))['body'];
        // Free days are Friday to Sunday, only the Friday can be one (TZ 6.3).
        same([1, 0], [substr_count($page, 'name="take"'), substr_count($page, 'name="give_back"')], 'buttons');

        $body = $press($mia, $week($world), ['take' => '2026-03-06'])['body'];
        same([0, 1], [substr_count($body, 'name="take"'), substr_count($body, 'name="give_back"')], 'taken');
        same(true, str_contains($body, '-10:00 · Vorgriff'), 'credit below zero');
        same(true, str_contains(textAt($body, '//tfoot'), '1.500,00'), 'pay of the full week');
        $press($mia, $week($world), ['take' => '2026-03-06']);
        same(1, $count($world), 'taken twice');

        $month = $mia->get('/de/drehzettel/' . $world->engagement('mia') . '/month/2026/3')['body'];
        same(true, str_contains($month, '1 AZV-Tag'), 'month');
        $api = $mia->get('/api/drehzettel/v1/engagements/' . $world->engagement('mia') . '/azv?date=2026-03-08')['json'];
        same([1, -600], [$api['takenDays'], $api['balanceMinutes']], 'API');

        $press($mia, $week($world), ['give_back' => '2026-03-06']);
        same(0, $count($world), 'given back');
    },

    'an entry wins over an AZV day' => static function (World $world) use ($week, $press): void {
        $mia = $world->browser('mia');
        $press($mia, $week($world), ['take' => '2026-03-06']);
        $id = $world->entry('mia', '2026-03-06 08:00', '2026-03-06 18:45');
        $body = $mia->get($week($world))['body'];
        same([0, true], [substr_count($body, 'name="give_back"'), str_contains(textAt($body, '//tfoot'), '300,00')], 'the entry is paid');

        $world->run('DELETE FROM kimai2_timesheet WHERE id = ?', [$id]);
        same(1, substr_count($mia->get($week($world))['body'], 'name="give_back"'), 'back without the entry');
    },

    'only allowed days become AZV days' => static function (World $world) use ($week, $press, $count): void {
        $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45');
        $mia = $world->browser('mia');
        foreach (['Saturday' => '2026-03-07', 'day with an entry' => '2026-03-02', 'another week' => '2026-03-13', 'no date' => 'x'] as $name => $date) {
            $press($mia, $week($world), ['take' => $date]);
            same(0, $count($world), $name);
        }
        $mia->post($week($world) . '/azv', ['_token' => 'wrong', 'take' => '2026-03-06']);
        same(0, $count($world), 'wrong token');

        $ben = $world->browser('ben');
        $answer = $ben->post($week($world) . '/azv', ['_token' => 'x', 'take' => '2026-03-06']);
        same([403, 0], [$answer['status'], $count($world)], 'someone else');
    },

    'updating from 0.3.0 adds the table and keeps the data' => static function (World $world) use ($week, $press, $count): void {
        $entry = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45');
        $mia = $world->browser('mia');
        $mia->saveWeek($world->engagement('mia'), 2026, 10, ['2026-03-02' => ['break' => '30', 'note' => 'Regen']]);
        $before = $world->run('SELECT * FROM kimai2_ext_drehzettel_day')->fetchAll(PDO::FETCH_ASSOC);
        // 0.4.0 has one migration more than 0.3.0.
        $world->run('DROP TABLE kimai2_ext_drehzettel_azv_day');
        $world->run("DELETE FROM bundle_migration_drehzettel WHERE version LIKE '%Version20261222000000'");

        exec('/opt/kimai/bin/console kimai:bundle:drehzettel:install --no-interaction 2>&1', $output, $code);
        same(0, $code, implode("\n", $output));
        same($before, $world->run('SELECT * FROM kimai2_ext_drehzettel_day')->fetchAll(PDO::FETCH_ASSOC), 'film days');
        same('Regen', $world->row('kimai2_timesheet', $entry)['description'], 'entry');
        $press($mia, $week($world), ['take' => '2026-03-06']);
        same(1, $count($world), 'AZV day');
    },
];
