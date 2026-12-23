<?php

/**
 * One signed-in person. Sends requests to the Kimai in this container and keeps the cookies.
 *
 *   $mia->get('/de/drehzettel/')                      -> ['status' => 200, 'body' => '<html>…', 'json' => null, 'url' => …]
 *   $mia->put('/api/drehzettel/v1/film-days/…', […])  -> JSON body, decoded answer under 'json'
 */
final class Browser
{
    private const BASE = 'http://127.0.0.1:8001';

    private readonly CurlHandle $curl;

    public function __construct(string $user, string $password)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60]);

        $token = $this->field($this->get('/de/login')['body'], '_csrf_token');
        $answer = $this->post('/de/login_check', ['_username' => $user, '_password' => $password, '_csrf_token' => $token]);
        if (str_contains($answer['url'], '/login')) {
            throw new RuntimeException("login of $user failed");
        }
    }

    public function get(string $path): array
    {
        return $this->send('GET', $path, null, []);
    }

    public function post(string $path, array $fields): array
    {
        return $this->send('POST', $path, http_build_query($fields), ['Content-Type: application/x-www-form-urlencoded']);
    }

    public function put(string $path, mixed $json): array
    {
        return $this->send('PUT', $path, json_encode($json), ['Content-Type: application/json']);
    }

    /** Value of a hidden or text input in a page. */
    public function field(string $html, string $name): string
    {
        $page = new DOMDocument();
        @$page->loadHTML('<?xml encoding="utf-8"?>' . $html);
        $input = (new DOMXPath($page))->query(sprintf('//input[@name="%s"]', $name))->item(0);
        if (!$input instanceof DOMElement) {
            throw new RuntimeException("no field $name");
        }

        return $input->getAttribute('value');
    }

    /** Saves the week page with changed fields, as its form does: ['2026-03-02' => ['note' => 'Regen']]. */
    public function saveWeek(int $engagement, int $year, int $week, array $days): array
    {
        $page = $this->get("/de/drehzettel/$engagement/week/$year/$week");

        return $this->post("/de/drehzettel/$engagement/week/$year/$week/save", ['_token' => $this->field($page['body'], '_token'), 'day' => $days]);
    }

    /** @return array{status: int, body: string, json: mixed, url: string} */
    private function send(string $method, string $path, ?string $body, array $headers): array
    {
        curl_setopt_array($this->curl, [
            CURLOPT_URL => self::BASE . $path,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body ?? '',
            CURLOPT_CUSTOMREQUEST => null,
        ]);
        if ($method === 'GET') {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        } elseif ($method !== 'POST') {
            curl_setopt($this->curl, CURLOPT_CUSTOMREQUEST, $method);
        }

        $text = (string) curl_exec($this->curl);

        return [
            'status' => curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            'body' => $text,
            'json' => json_decode($text, true),
            'url' => curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL),
        ];
    }
}
