<?php

// The overview's totals are the sum of the week pages.

// "59:45" -> 3585; the pay a phone shows in the same cell may follow
function minutesOf(string $text): int
{
    preg_match('/^(\d+):(\d\d)/', $text, $time);

    return 60 * (int) $time[1] + (int) $time[2];
}

// "2.012,50 €" -> 201250
function centsOf(string $text): int
{
    return (int) preg_replace('/\D/', '', $text);
}

/** Minutes of work and surcharges and cents of the calendar weeks 10 to 15, added up from the week pages. */
function weekPages(Browser $browser, int $engagement): array
{
    $work = $surcharges = $cents = 0;
    foreach (range(10, 15) as $week) {
        $html = $browser->get("/de/drehzettel/$engagement/week/2026/$week")['body'];
        $work += minutesOf(textAt($html, '//tfoot//td[3]'));
        $surcharges += minutesOf(textAt($html, '//div[contains(@class, "kpu-kpi-label")][. = "Zuschläge"]/following-sibling::div[1]'));
        $cents += centsOf(textAt($html, '//tfoot//td[last()]'));
    }

    return [$work, $surcharges, $cents];
}

/** The same three figures from the overview's columns. */
function overviewTotals(Browser $browser): array
{
    $html = $browser->get('/de/drehzettel/')['body'];

    return [minutesOf(textAt($html, '//td[contains(@class, "col_work")]')), minutesOf(textAt($html, '//td[contains(@class, "col_surcharges")]')), centsOf(textAt($html, '//td[contains(@class, "col_pay")]'))];
}

return [
    'overview totals are the sum of the weeks' => static function (World $world): void {
        foreach (['03-02', '03-03', '03-30', '03-31', '04-01', '04-02', '04-03', '04-04', '04-07'] as $day) {
            $world->entry('mia', "2026-$day 08:00", "2026-$day 20:45");
        }
        $engagement = $world->engagement('mia');
        $mia = $world->browser('mia');

        $weeks = weekPages($mia, $engagement);
        same(true, min($weeks) > 0, 'there are hours and pay');
        same($weeks, overviewTotals($mia), 'open-ended');

        // Next week does not count yet.
        $later = date('Y-m-d', strtotime('next monday'));
        $world->entry('mia', "$later 08:00", "$later 20:45");
        same($weeks, overviewTotals($mia), 'next week');

        // Ends in the middle of week 14: later days count on neither side.
        $world->change('kimai2_ext_drehzettel_engagement', $engagement, ['valid_to' => '2026-04-01']);
        $ended = weekPages($mia, $engagement);
        same(true, $ended[0] < $weeks[0], 'fewer hours');
        same($ended, overviewTotals($mia), 'contract over');

        $world->change('kimai2_ext_drehzettel_engagement', $engagement, ['valid_from' => date('Y-m-d', strtotime('+1 month')), 'valid_to' => null]);
        same([0, 0, 0], overviewTotals($mia), 'not started');
    },
    'one engagement that cannot be calculated leaves the overview open' => static function (World $world): void {
        foreach (['mia', 'ben'] as $person) {
            $world->entry($person, '2026-03-02 08:00', '2026-03-02 20:45');
        }
        $broken = $world->engagement('mia');
        $rules = json_decode($world->row('kimai2_ext_drehzettel_engagement', $broken, 'rules')['rules'], true);
        $world->change('kimai2_ext_drehzettel_engagement', $broken, ['rules' => json_encode(['weeklyGageHours' => 0] + $rules)]);

        $page = $world->browser('kim')->get('/de/drehzettel/');
        same(200, $page['status'], 'status');
        same('–', textAt($page['body'], "//tr[.//a[contains(@href, '/drehzettel/$broken/week')]]/td[contains(@class, 'col_work')]"), 'hours of the broken one');
        $healthy = $world->engagement('ben');
        same(true, minutesOf(textAt($page['body'], "//tr[.//a[contains(@href, '/drehzettel/$healthy/week')]]/td[contains(@class, 'col_work')]")) > 0, 'hours of the other');

        // The rules form no longer takes 0: the hourly rate is gage / hours.
        $form = $world->browser('kim')->get("/de/drehzettel/engagement/$broken/rules")['body'];
        same(1, preg_match('/<input(?=[^>]*weeklyGageHours)[^>]*min="1"/', $form), 'least gage hours');
    },
    'rules with a gage for 0 hours: pages say what to correct' => static function (World $world): void {
        $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45');
        $id = $world->engagement('mia');
        $rules = json_decode($world->row('kimai2_ext_drehzettel_engagement', $id, 'rules')['rules'], true);
        $world->change('kimai2_ext_drehzettel_engagement', $id, ['rules' => json_encode(['weeklyGageHours' => 0] + $rules)]);

        $mia = $world->browser('mia');
        $kim = $world->browser('kim');
        foreach (['week/2026/10', 'month/2026/3', 'pdf/2026/10', 'pdf/month/2026/3'] as $path) {
            $page = $mia->get("/de/drehzettel/$id/$path");
            same([409, true], [$page['status'], str_contains($page['body'], 'Wochengage-Stunden')], $path);
        }
        $link = "/de/drehzettel/engagement/$id/rules";
        same([false, true], [str_contains($mia->get("/de/drehzettel/$id/week/2026/10")['body'], $link), str_contains($kim->get("/de/drehzettel/$id/week/2026/10")['body'], $link)], 'link for those who may');

        $answer = $mia->get('/api/drehzettel/v1/days/2026-03-02/summary?project=' . $world->projectId());
        same([409, 'invalid_rules'], [$answer['status'], $answer['json']['code'] ?? null], 'API');
    },
    'five short days show the full weekly gage' => static function (World $world): void {
        foreach (range(2, 6) as $day) {
            $world->entry('mia', "2026-03-0$day 08:00", "2026-03-0$day 16:45");
        }
        $page = $world->browser('mia')->get('/de/drehzettel/' . $world->engagement('mia') . '/week/2026/10')['body'];
        same(150000, centsOf(textAt($page, '//tfoot//td[last()]')), 'pay of the week');
        same(1, preg_match('/aufgefüllt: 10:00 h, 300,00\s€/u', $page), 'hours filled up');

        // Rules without weekly overtime and only four days: nothing to say, the footer is empty and hidden.
        $id = $world->engagement('ben');
        $rules = json_decode($world->row('kimai2_ext_drehzettel_engagement', $id, 'rules')['rules'], true);
        $world->change('kimai2_ext_drehzettel_engagement', $id, ['ruleset_name' => 'Eigenes', 'rules' => json_encode(['weeklyTiers' => []] + $rules)]);
        $world->entry('ben', '2026-03-02 08:00', '2026-03-02 16:45');
        $page = $world->browser('ben')->get("/de/drehzettel/$id/week/2026/10")['body'];
        same(1, preg_match('/data-dz-live="weekly"><\/div>/', $page), 'empty footer');
    },
    'a short day is paid as 8 h, unless the rules say otherwise' => static function (World $world): void {
        $world->entry('mia', '2026-03-02 08:00', '2026-03-02 12:45');
        $id = $world->engagement('mia');
        // Rules as 0.3.0 stored them.
        $rules = json_decode($world->row('kimai2_ext_drehzettel_engagement', $id, 'rules')['rules'], true);
        $world->change('kimai2_ext_drehzettel_engagement', $id, ['rules' => json_encode(array_diff_key($rules, ['shortDays' => true]))]);
        $mia = $world->browser('mia');
        $page = $mia->get("/de/drehzettel/$id/week/2026/10")['body'];
        same(24000, centsOf(textAt($page, '//tfoot//td[last()]')), 'pay of 4 h');
        same(1, preg_match('/zählen mit den Mindest-Tagesstunden \(TV FFS TZ 5.2.4\): 4:00 h mehr/u', $page), 'line below the table');

        $form = $world->browser('kim')->get("/de/drehzettel/engagement/$id/rules")['body'];
        same('Mindest-Tagesstunden bezahlen (Tarif, TZ 5.2.4)', textAt($form, '//select[contains(@name, "shortDays")]/option[@selected]'), 'rules form');

        $world->change('kimai2_ext_drehzettel_engagement', $id, ['rules' => json_encode(['shortDays' => 'worked'] + $rules)]);
        same(12000, centsOf(textAt($mia->get("/de/drehzettel/$id/week/2026/10")['body'], '//tfoot//td[last()]')), 'as worked');

        $world->change('kimai2_ext_drehzettel_engagement', $id, ['rules' => json_encode($rules), 'gage_cents' => 0]);
        same(1, preg_match('/Mindest-Tagesstunden.*: 4:00 h mehr/u', $mia->get("/de/drehzettel/$id/week/2026/10")['body']), 'line without a gage');
    },
    'time account stands on the week page, in the overview and the PDF' => static function (World $world): void {
        // Six days of 10 h: 13:45 h. A week of 5 x 11 h before it: 6:15 h.
        foreach (['02', '03', '04', '05', '06'] as $day) {
            $world->entry('mia', "2026-03-$day 08:00", "2026-03-$day 19:45");
        }
        foreach (['09', '10', '11', '12', '13', '14'] as $day) {
            $world->entry('mia', "2026-03-$day 08:00", "2026-03-$day 18:45");
        }
        $id = $world->engagement('mia');
        $mia = $world->browser('mia');
        $week = $mia->get("/de/drehzettel/$id/week/2026/11")['body'];
        same(1, preg_match('/Zeitkonto: 20:00 h = 600,00\s€, davon 13:45 h aus dieser Woche/u', $week), 'week page');
        same('20:00', substr(textAt($mia->get('/de/drehzettel/')['body'], '//td[contains(@class, "col_account")]'), 0, 5), 'overview');

        // Daily gage: no account, neither line nor column.
        $world->change('kimai2_ext_drehzettel_engagement', $id, ['pay_kind' => 'daily']);
        same(false, str_contains($mia->get("/de/drehzettel/$id/week/2026/11")['body'], 'Zeitkonto'), 'daily gage');
    },
];
