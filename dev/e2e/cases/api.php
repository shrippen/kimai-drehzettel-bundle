<?php

// Answers of the REST API, as a client (e.g. the Plasmai widget) gets them.

return [
    'unknown activity has an error code' => static function (World $world): void {
        $mia = $world->browser('mia');
        $query = '?project=' . $world->projectId() . '&activity=99999999';
        $requests = [
            'engagement-status' => $mia->get('/api/drehzettel/v1/engagement-status' . $query),
            'film day' => $mia->get('/api/drehzettel/v1/film-days/2026-03-02' . $query),
            'save film day' => $mia->put('/api/drehzettel/v1/film-days/2026-03-02' . $query, ['breakMinutes' => 30]),
            'summary' => $mia->get('/api/drehzettel/v1/days/2026-03-02/summary' . $query),
        ];

        foreach ($requests as $name => $answer) {
            same([404, ['error' => 'Unknown activity.', 'code' => 'unknown_activity']], [$answer['status'], $answer['json']], $name);
        }
    },
];
