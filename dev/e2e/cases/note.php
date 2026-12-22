<?php

use KimaiPlugin\DrehzettelBundle\Domain\DayNote;

// The day's note has one limit: what the week page takes, the API takes too.

return [
    'note limit is the same in week page and API' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:00');
        $mia = $world->browser('mia');
        $film = '/api/drehzettel/v1/film-days/2026-03-02?project=' . $world->projectId();
        $longest = str_repeat('ä', DayNote::MAX_LENGTH);

        $page = $mia->get('/de/drehzettel/' . $world->engagement('mia') . '/week/2026/10')['body'];
        same(1, substr_count($page, 'maxlength="' . DayNote::MAX_LENGTH . '"'), 'limit of the field');

        $mia->saveWeek($world->engagement('mia'), 2026, 10, ['2026-03-02' => ['note' => $longest]]);
        same($longest, $world->row('kimai2_timesheet', $id)['description'], 'week page stores the longest note');

        $answer = $mia->put($film, ['note' => $mia->get($film)['json']['note'], 'breakMinutes' => 30]);
        same(200, $answer['status'], 'API takes back the note it gave');
        same([400, 'invalid_value'], (static fn (array $a): array => [$a['status'], $a['json']['code'] ?? null])($mia->put($film, ['note' => $longest . 'x'])), 'one character more');
    },

    'a longer description stays whole until the note is edited' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:00');
        $long = str_repeat('ä', DayNote::MAX_LENGTH + 100);
        $world->change('kimai2_timesheet', $id, ['description' => $long]);

        $world->browser('mia')->saveWeek($world->engagement('mia'), 2026, 10, ['2026-03-02' => ['note' => $long, 'break' => '30']]);
        same($long, $world->row('kimai2_timesheet', $id)['description'], 'another field saved');
    },
];
