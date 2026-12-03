<?php
declare(strict_types=1);

$cookie = '';
function request(string $method, string $path, ?array $payload = null): array
{
    global $cookie;
    $headers = ['Content-Type: application/json'];
    if ($cookie !== '') $headers[] = 'Cookie: ' . $cookie;
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers),
        'content' => $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR),
        'ignore_errors' => true, 'timeout' => 3,
    ]]);
    $body = @file_get_contents('http://127.0.0.1:' . getenv('TEST_PORT') . $path, false, $context);
    if ($body === false) throw new RuntimeException("Nessuna risposta: $method $path");
    $responseHeaders = http_get_last_response_headers();
    foreach ($responseHeaders as $header) {
        if (preg_match('/^Set-Cookie:\s*([^;]+)/i', $header, $match)) $cookie = $match[1];
    }
    preg_match('/\s(\d{3})\s/', $responseHeaders[0], $match);
    return [(int) ($match[1] ?? 0), json_decode($body, true), $body];
}
function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
    echo "OK: $message\n";
}
function api(string $method, string $path, int $status, ?array $payload = null): array
{
    [$actual, $json] = request($method, $path, $payload);
    check($actual === $status, "$method $path risponde $status (ricevuto $actual)");
    return $json ?? [];
}

try {
    for ($i = 0; $i < 50; $i++) {
        try { request('GET', '/api/health'); break; } catch (RuntimeException $e) { usleep(100000); }
    }
    api('GET', '/api/children', 401);
    api('POST', '/api/login', 401, ['pin' => 'errato']);
    api('POST', '/api/login', 200, ['pin' => '1234']);
    $children = api('GET', '/api/children', 200);
    check(($children['data']['children'] ?? null) === ['ÀLICE', 'Bob'], 'Nominativi UTF-8 deduplicati');
    $photos = api('GET', '/api/photos', 200);
    check(($photos['data']['photos'][0]['filename'] ?? null) === 'test.jpg', 'Foto disponibile');
    api('POST', '/api/selections', 400, ['child_name' => 'Sconosciuto', 'photo_filename' => 'test.jpg', 'quantity' => 1]);
    api('POST', '/api/selections', 400, ['child_name' => 'ÀLICE', 'photo_filename' => 'test.jpg', 'quantity' => 100]);
    api('POST', '/api/selections', 200, ['child_name' => 'ÀLICE', 'photo_filename' => 'test.jpg', 'quantity' => 2]);
    $summary = api('GET', '/api/summary?child_name=' . rawurlencode('ÀLICE'), 200);
    check(($summary['data']['total_prints'] ?? null) === 2, 'Quantità salvata nel riepilogo');
    api('GET', '/api/admin/export?format=json', 401);
    api('POST', '/api/logout', 200);
    api('POST', '/api/login', 200, ['pin' => '9999']);
    $export = api('GET', '/api/admin/export?format=json', 200);
    check((int) ($export['data']['rows'][0]['quantity'] ?? -1) === 2, 'Ordine disponibile in export');
    echo "Test completati.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "ERRORE: " . $e->getMessage() . "\n");
    exit(1);
}
