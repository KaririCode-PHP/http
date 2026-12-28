<?php

declare(strict_types=1);

/*
 * A loopback HTTP server for the HttpClient tests: it listens on 127.0.0.1
 * at the port given as the first argument and answers each path with one
 * known raw response, byte for byte, so the tests see what the client does
 * with well-formed, interim, chunked, slow and broken answers. The other
 * arguments are the certificate of a TLS server, the protocols it speaks
 * (a STREAM_CRYPTO_METHOD_* value) and its cipher list.
 *
 * Run by LoopbackServer; one connection at a time, closed after the answer.
 */

$port = (int) ($argv[1] ?? 0);
$certificate = (string) ($argv[2] ?? '');
$context = stream_context_create($certificate === '' ? [] : ['ssl' => array_filter([
    'local_cert' => $certificate,
    'crypto_method' => (int) ($argv[3] ?? 0),
    'ciphers' => (string) ($argv[4] ?? ''),
])]);
$transport = $certificate === '' ? 'tcp' : 'tls';
$server = stream_socket_server($transport . '://127.0.0.1:' . $port, $errorCode, $errorMessage, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);

if ($server === false) {
    fwrite(STDERR, $errorMessage . PHP_EOL);
    exit(1);
}

for (;;) {
    $connection = @stream_socket_accept($server, -1);

    if ($connection === false) {
        continue;
    }

    $head = '';

    while (!str_contains($head, "\r\n\r\n") && ($line = fgets($connection)) !== false) {
        $head .= $line;
    }

    $requestLine = explode("\r\n", $head, 2)[0];
    $parts = explode(' ', $requestLine);
    $method = $parts[0];
    $target = $parts[1] ?? '/';
    $length = preg_match('/^Content-Length:\s*(\d+)/mi', $head, $match) === 1 ? (int) $match[1] : 0;
    $body = $length > 0 && $target !== '/reset' ? (string) stream_get_contents($connection, $length) : '';
    $crypto = stream_get_meta_data($connection)['crypto'] ?? ['protocol' => 'none', 'cipher_name' => ''];

    foreach (answer($requestLine, $method, $target, $head, $body, $crypto['protocol'] . ' ' . $crypto['cipher_name']) as $piece) {
        if (is_int($piece)) {
            usleep($piece);

            continue;
        }

        if ($piece === null) {
            // The kernel closes the connection: no TLS closure alert, and a reset when request bytes were left unread.
            exec('kill -9 ' . getmypid());
            exit(1);
        }

        fwrite($connection, $piece);
        fflush($connection);
    }

    fclose($connection);
}

/**
 * The raw bytes of the answer to one path; an int is a pause in
 * microseconds, and null ends the server on the spot.
 *
 * @return list<int|string|null>
 */
function answer(string $requestLine, string $method, string $target, string $head, string $body, string $tls): array
{
    $lines = array_values(array_filter(explode("\r\n", $head), static fn(string $line): bool => $line !== ''));

    return match ($target) {
        '/echo' => [complete('200 OK', ['Content-Type: application/json', 'X-Echo: yes'], (string) json_encode([
            'line' => $requestLine,
            'method' => $method,
            'target' => $target,
            'headers' => array_slice($lines, 1),
            'body' => $body,
        ]))],
        '/status/404' => [complete('404 Not Found', [], 'missing')],
        '/status/500' => [complete('500 Internal Server Error', [], 'broken')],
        '/redirect' => [complete('302 Found', ['Location: /echo'], '')],
        '/continue' => ["HTTP/1.1 100 Continue\r\n\r\n" . complete('201 Created', ['X-Final: yes'], 'done')],
        '/chunked' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\nConnection: close\r\n\r\n5\r\nhello\r\n6\r\n world\r\n0\r\n\r\n"],
        '/chunked-and-length' => ["HTTP/1.1 200 OK\r\nContent-Length: 3\r\nTransfer-Encoding: chunked\r\n\r\n5\r\nhello\r\n0\r\n\r\n"],
        '/chunked-cut' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n5\r\nhello\r\n"],
        '/chunked-garbage' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: chunked\r\n\r\n5\r\nhello\r\nZZ\r\nworld\r\n0\r\n\r\n"],
        '/gzip' => ["HTTP/1.1 200 OK\r\nTransfer-Encoding: gzip, chunked\r\n\r\n5\r\nhello\r\n0\r\n\r\n"],
        '/two-lengths' => ["HTTP/1.1 200 OK\r\nContent-Length: 5\r\nContent-Length: 9\r\n\r\nhello"],
        '/longer' => ["HTTP/1.1 200 OK\r\nContent-Length: 5\r\n\r\nhello" . complete('200 OK', [], 'a second answer')],
        '/unframed' => ["HTTP/1.1 200 OK\r\n\r\nhello"],
        '/reset' => ["HTTP/1.1 200 OK\r\n\r\nhello", 50_000, null],
        '/tls' => [complete('200 OK', [], $tls)],
        '/http10' => ["HTTP/1.0 200 OK\r\nContent-Length: 2\r\n\r\nok"],
        '/slow' => ["HTTP/1.1 200 OK\r\nContent-Length: 4\r\nConnection: close\r\n\r\n", 1_500_000, 'late'],
        '/early-hints' => ["HTTP/1.1 103 Early Hints\r\nLink: </style.css>; rel=preload\r\n\r\n" . complete('200 OK', ['X-Final: yes'], 'done')],
        '/interims' => [interim(100) . interim(103) . interim(103, "\n") . complete('200 OK', ['X-Final: yes'], 'done')],
        '/interims-and-error' => [interim(102) . interim(102) . complete('500 Internal Server Error', [], 'broken')],
        '/interim-and-101' => [interim(100) . interim(103) . "HTTP/1.1 101 Switching Protocols\r\nUpgrade: other\r\n\r\nother"],
        '/interims-at-the-bound' => [interim(103) . interim(103) . interims(65_536 - strlen(complete('200 OK', [], 'done')) + strlen('done')) . complete('200 OK', [], 'done')],
        '/interims-past-the-bound' => [interim(103) . interim(103) . interims(65_537 - strlen(complete('200 OK', [], 'done')) + strlen('done')) . complete('200 OK', [], 'done')],
        '/interims-only' => [interim(103) . interim(103)],
        '/interims-and-a-cut-head' => [interim(103) . interim(103) . "HTTP/1.1 200 OK\r\nX-Final: yes\r\n"],
        '/interims-and-a-cut-line' => [interim(103) . interim(103) . 'HTTP/1.1 200 OK'],
        '/interims-and-garbage' => [interim(103) . interim(103) . "NOT HTTP AT ALL\r\n\r\n"],
        '/interims-and-silence' => [interim(103) . interim(103), 1_500_000, complete('200 OK', [], 'late')],
        '/truncated' => ["HTTP/1.1 200 OK\r\nContent-Length: 10\r\nConnection: close\r\n\r\nshort"],
        '/not-modified' => ["HTTP/1.1 304 Not Modified\r\nContent-Length: 10\r\nConnection: close\r\n\r\n"],
        '/no-content' => ["HTTP/1.1 204 No Content\r\nContent-Length: 10\r\nConnection: close\r\n\r\n"],
        '/short-status' => ["HTTP/1.1 20 OK\r\nContent-Length: 0\r\nConnection: close\r\n\r\n"],
        '/garbage' => ["NOT HTTP AT ALL\r\n\r\n"],
        '/bad-header' => [complete('200 OK', ["X-Bad: a\x01b"], '')],
        '/no-colon' => [complete('200 OK', ['NoColonHere'], '')],
        '/silent' => [],
        default => [complete('404 Not Found', [], '')],
    };
}

/** An interim answer (RFC 9110 §15.2). */
function interim(int $status, string $end = "\r\n"): string
{
    return 'HTTP/1.1 ' . $status . ' Interim' . $end . 'Link: </style.css>; rel=preload' . $end . $end;
}

/** One interim answer of exactly $length bytes. */
function interims(int $length): string
{
    return str_replace('rel=preload', 'rel=' . str_repeat('p', $length - strlen(interim(103)) + strlen('preload')), interim(103));
}

/** @param list<string> $headers */
function complete(string $status, array $headers, string $body): string
{
    $headers[] = 'Content-Length: ' . strlen($body);
    $headers[] = 'Connection: close';

    return 'HTTP/1.1 ' . $status . "\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body;
}
