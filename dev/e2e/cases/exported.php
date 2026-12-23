<?php

// The note of a day follows Kimai's locks: exported entry, lockdown period, project locked until a date.

/** The note field of the page is read-only. */
function noteLocked(string $page, string $date): bool
{
    return preg_match('/<textarea[^>]*name="day\[' . $date . '\]\[note\]"[^>]* readonly/', $page) === 1;
}

/** Kimai prints its messages into a script, escaped: "Notiz\u0020nicht\u0020gespeichert". */
function noteRefused(string $page): bool
{
    $text = preg_replace_callback('/\\\\u([0-9A-Fa-f]{4})/', static fn (array $m): string => mb_chr((int) hexdec($m[1])), $page);

    return str_contains($text, 'Notiz nicht gespeichert');
}

/** Mia, without any special right, cannot change the note on the page or by the API; the break she can. */
function sameNote(World $world, int $entry, string $what): void
{
    $engagement = $world->engagement('mia');
    $mia = $world->browser('mia');
    $film = '/api/drehzettel/v1/film-days/2026-03-02?project=' . $world->projectId();

    same(true, noteLocked($mia->get("/de/drehzettel/$engagement/week/2026/10")['body'], '2026-03-02'), "$what: field is locked");
    $page = $mia->saveWeek($engagement, 2026, 10, ['2026-03-02' => ['note' => 'Umbau', 'break' => '30']])['body'];
    same(['Regen', true], [$world->row('kimai2_timesheet', $entry)['description'], noteRefused($page)], "$what: week page");
    same(30, $mia->get($film)['json']['breakMinutes'], "$what: break");

    $answer = $mia->put($film, ['note' => 'Umbau']);
    same([403, 'note_locked'], [$answer['status'], $answer['json']['code'] ?? null], "$what: API");
    same('Regen', $world->row('kimai2_timesheet', $entry)['description'], "$what: note");
}

/** The person can change the note on the page and by the API. */
function newNote(World $world, string $person, int $entry, string $what): void
{
    $engagement = $world->engagement('mia');
    $browser = $world->browser($person);
    $film = '/api/drehzettel/v1/film-days/2026-03-02?project=' . $world->projectId() . '&user=' . $world->userId('mia');

    same(false, noteLocked($browser->get("/de/drehzettel/$engagement/week/2026/10")['body'], '2026-03-02'), "$what: field is open");
    $browser->saveWeek($engagement, 2026, 10, ['2026-03-02' => ['note' => 'Umbau']]);
    same('Umbau', $world->row('kimai2_timesheet', $entry)['description'], "$what: week page");
    same(200, $browser->put($film, ['note' => 'Nachdreh'])['status'], "$what: API");
    same('Nachdreh', $world->row('kimai2_timesheet', $entry)['description'], "$what: note by API");
}

return [
    'the note of an exported entry stays, other fields are saved' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45', 'Regen');
        $world->change('kimai2_timesheet', $id, ['exported' => 1]);
        $engagement = $world->engagement('mia');
        $mia = $world->browser('mia');
        $film = '/api/drehzettel/v1/film-days/2026-03-02?project=' . $world->projectId();

        same(true, noteLocked($mia->get("/de/drehzettel/$engagement/week/2026/10")['body'], '2026-03-02'), 'field is locked');

        // A page opened before the export.
        $page = $mia->saveWeek($engagement, 2026, 10, ['2026-03-02' => ['note' => 'Umbau', 'break' => '30']])['body'];
        same('Regen', $world->row('kimai2_timesheet', $id)['description'], 'week page: note');
        same(30, $mia->get($film)['json']['breakMinutes'], 'week page: break');
        same(true, noteRefused($page), 'week page: says so');

        $page = $mia->saveWeek($engagement, 2026, 10, ['2026-03-02' => ['note' => 'Regen', 'break' => '20']])['body'];
        same(false, noteRefused($page), 'unchanged note: nothing to say');

        $answer = $mia->put($film, ['note' => 'Umbau', 'breakMinutes' => 50]);
        same([403, 'note_locked'], [$answer['status'], $answer['json']['code'] ?? null], 'API refuses');
        same(['Regen', 20], [$world->row('kimai2_timesheet', $id)['description'], $mia->get($film)['json']['breakMinutes']], 'API: nothing saved');
        same(200, $mia->put($film, ['note' => 'Regen', 'breakMinutes' => 50])['status'], 'API: unchanged note');
    },

    'with the right the note of an exported entry changes' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45', 'Regen');
        $world->change('kimai2_timesheet', $id, ['exported' => 1]);
        $engagement = $world->engagement('mia');
        $lea = $world->browser('lea');

        same(false, noteLocked($lea->get("/de/drehzettel/$engagement/week/2026/10")['body'], '2026-03-02'), 'field is open');
        $lea->saveWeek($engagement, 2026, 10, ['2026-03-02' => ['note' => 'Umbau']]);
        same('Umbau', $world->row('kimai2_timesheet', $id)['description'], 'note');
    },

    'one exported entry locks the note of its day' => static function (World $world): void {
        $world->entry('mia', '2026-03-02 08:00', '2026-03-02 12:00', 'Regen');
        $second = $world->entry('mia', '2026-03-02 13:00', '2026-03-02 18:00', 'Umbau');
        $world->entry('mia', '2026-03-03 08:00', '2026-03-03 18:00');
        $world->change('kimai2_timesheet', $second, ['exported' => 1]);

        $engagement = $world->engagement('mia');
        $page = $world->browser('mia')->get("/de/drehzettel/$engagement/week/2026/10")['body'];
        same([true, false], [noteLocked($page, '2026-03-02'), noteLocked($page, '2026-03-03')], 'fields');
    },

    'a lockdown period locks the note' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45', 'Regen');
        $world->lockMarch();
        sameNote($world, $id, 'lockdown');
        newNote($world, 'kim', $id, 'right to override');
    },

    'the grace period of a lockdown leaves the note open' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45', 'Regen');
        $world->lockMarch('+50 years');
        newNote($world, 'mia', $id, 'grace period');
    },

    'an entry after the lockdown period stays open' => static function (World $world): void {
        $world->entry('mia', '2026-04-01 08:00', '2026-04-01 18:45', 'Regen');
        $world->lockMarch();
        $page = $world->browser('mia')->get('/de/drehzettel/' . $world->engagement('mia') . '/week/2026/14')['body'];
        same(false, noteLocked($page, '2026-04-01'), 'field is open');
    },

    'a locked project locks the note, for everyone' => static function (World $world): void {
        $id = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:45', 'Regen');
        $world->entry('mia', '2026-03-03 08:00', '2026-03-03 18:45', 'Regen');
        $world->change('kimai2_projects', $world->projectId(), ['locked_until' => '2026-03-02']);
        sameNote($world, $id, 'project');

        // Kimai knows no right to get around this lock.
        $page = $world->browser('kim')->get('/de/drehzettel/' . $world->engagement('mia') . '/week/2026/10')['body'];
        same([true, false], [noteLocked($page, '2026-03-02'), noteLocked($page, '2026-03-03')], 'up to that day, admins too');
    },
];
