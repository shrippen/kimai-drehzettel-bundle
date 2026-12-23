<?php

// A note is stored in Kimai's entry. Saving it must not touch the entry's times and amounts.

const KEPT = 'start_time, end_time, duration, rate, internal_rate, hourly_rate, fixed_rate, billable, timezone, date_tz';

// Like an import: an amount without its hourly rate, or seconds in the times and a duration of its own.
function oddEntries(World $world): array
{
    $noRate = $world->entry('mia', '2026-03-02 08:00', '2026-03-02 18:00');
    $world->change('kimai2_timesheet', $noRate, ['hourly_rate' => null, 'rate' => 160, 'internal_rate' => 160]);

    $seconds = $world->entry('mia', '2026-03-03 08:00:07', '2026-03-03 18:00:42');
    // Entered in another time zone than the user's.
    $world->change('kimai2_timesheet', $seconds, ['duration' => 5400, 'rate' => 240.5, 'timezone' => 'Europe/London']);

    return [$noRate, $seconds];
}

return [
    'week page: note keeps times and amounts' => static function (World $world): void {
        $ids = oddEntries($world);
        $before = array_map(static fn (int $id): array => $world->row('kimai2_timesheet', $id, KEPT), $ids);

        $world->browser('mia')->saveWeek($world->engagement('mia'), 2026, 10, ['2026-03-02' => ['note' => 'Regen'], '2026-03-03' => ['note' => 'Umbau']]);

        same(['Regen', 'Umbau'], array_map(static fn (int $id): string => (string) $world->row('kimai2_timesheet', $id)['description'], $ids), 'notes stored');
        same($before, array_map(static fn (int $id): array => $world->row('kimai2_timesheet', $id, KEPT), $ids), 'times and amounts');
    },

    'api: note keeps times and amounts' => static function (World $world): void {
        [$id] = oddEntries($world);
        $before = $world->row('kimai2_timesheet', $id, KEPT);

        $answer = $world->browser('mia')->put('/api/drehzettel/v1/film-days/2026-03-02?project=' . $world->projectId(), ['note' => 'Regen']);

        same([200, 'Regen'], [$answer['status'], $answer['json']['note'] ?? null], 'answer');
        same($before, $world->row('kimai2_timesheet', $id, KEPT), 'times and amounts');
    },
];
