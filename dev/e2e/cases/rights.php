<?php

// Nobody reads or changes another person's timesheet: ben (ROLE_USER) asks for mia's data on
// every endpoint of the API and every page of an engagement. lea (drehzettel_manage) may.

const RIGHTS_DAY = '2026-03-02';

/** Every v1 request about mia, as [method, path, body]. */
function requestsAboutMia(World $world): array
{
    $user = '?user=' . $world->userId('mia');
    $query = $user . '&project=' . $world->projectId() . '&date=' . RIGHTS_DAY;

    return [
        'engagement-status' => ['get', '/engagement-status' . $query],
        'engagements' => ['get', '/engagements' . $query],
        'azv' => ['get', '/engagements/' . $world->engagement('mia') . '/azv'],
        'film day' => ['get', '/film-days/' . RIGHTS_DAY . $query],
        'save film day' => ['put', '/film-days/' . RIGHTS_DAY . $query, ['extraPayCents' => 100, 'note' => 'fremd']],
        'summary' => ['get', '/days/' . RIGHTS_DAY . '/summary' . $query],
    ];
}

function askApi(Browser $browser, array $request): array
{
    [$method, $path] = $request;
    $path = '/api/drehzettel/v1' . $path;

    return $method === 'put' ? $browser->put($path, $request[2]) : $browser->get($path);
}

/** Number of v1 routes the controller declares, so a new endpoint has to be added above. */
function v1Routes(): int
{
    return substr_count((string) file_get_contents(__DIR__ . '/../../../Controller/Api/DrehzettelApiController.php'), "path: '/v1/");
}

return [
    'API: another user is refused everywhere' => static function (World $world): void {
        $entry = $world->entry('mia', RIGHTS_DAY . ' 08:00', RIGHTS_DAY . ' 18:00', 'Regen');
        $requests = requestsAboutMia($world);
        same(v1Routes(), count($requests), 'every v1 endpoint is asked');

        $ben = $world->browser('ben');
        foreach ($requests as $name => $request) {
            $answer = askApi($ben, $request);
            same([403, ['error', 'code'], 'forbidden'], [$answer['status'], array_keys($answer['json'] ?? []), $answer['json']['code'] ?? null], $name);
        }

        same('Regen', $world->row('kimai2_timesheet', $entry)['description'], 'note unchanged');
        same(0, (int) $world->run('SELECT COUNT(*) FROM kimai2_ext_drehzettel_day WHERE engagement_id = ?', [$world->engagement('mia')])->fetchColumn(), 'no film day stored');
    },

    'API: the manager is answered' => static function (World $world): void {
        $world->entry('mia', RIGHTS_DAY . ' 08:00', RIGHTS_DAY . ' 18:00');
        $lea = $world->browser('lea');

        foreach (requestsAboutMia($world) as $name => $request) {
            same(200, askApi($lea, $request)['status'], $name);
        }
    },

    'API: without a user id one gets one\'s own data' => static function (World $world): void {
        $list = $world->browser('ben')->get('/api/drehzettel/v1/engagements?date=' . RIGHTS_DAY)['json'];

        same([$world->engagement('ben')], array_column($list, 'engagementId'), 'engagements');
    },

    'pages: another user is refused everywhere' => static function (World $world): void {
        $ben = $world->browser('ben');
        $base = '/de/drehzettel/' . $world->engagement('mia');
        $pages = [
            'week' => ['get', '/week/2026/10'],
            'save' => ['post', '/week/2026/10/save'],
            'preview' => ['post', '/week/2026/10/preview'],
            'week PDF' => ['get', '/pdf/2026/10'],
            'month' => ['get', '/month/2026/3'],
            'month PDF' => ['get', '/pdf/month/2026/3'],
            'mail' => ['get', '/week/2026/10/mail'],
            'mail settings' => ['get', '/mail/settings'],
            'send mail' => ['post', '/week/2026/10/mail'],
            'save mail settings' => ['post', '/mail/settings'],
        ];
        foreach (['edit', 'rules', 'delete'] as $page) {
            $pages[$page] = ['get', $page];
            $pages["save $page"] = ['post', $page];
        }

        foreach ($pages as $name => [$method, $path]) {
            $url = $path[0] === '/' ? $base . $path : '/de/drehzettel/engagement/' . $world->engagement('mia') . "/$path";
            $answer = $method === 'post' ? $ben->post($url, []) : $ben->get($url);
            same(403, $answer['status'], $name);
        }
    },
];
