<?php

declare(strict_types=1);

/*
 * A loopback HTTP server for the HttpClient tests: it listens on 127.0.0.1
 * at the port given as the first argument and answers each path with one
 * known raw response, byte for byte, so the tests see what the client does
 * with well-formed, interim, chunked, slow and broken answers.
 *
 * Run by LoopbackServer; one connection at a time, closed after the answer.
 */

$port = (int) ($argv[1] ?? 0);
$certificate = (string) ($argv[2] ?? '');
$context = stream_context_create($certificate === '' ? [] : ['ssl' => ['local_cert' => $certificate]]);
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
    $body = $length > 0 ? (string) stream_get_contents($connection, $length) : '';

    foreach (answer($requestLine, $method, $target, $head, $body) as $piece) {
        if (is_int($piece)) {
            usleep($piece);

            continue;
        }

        fwrite($connection, $piece);
        fflush($connection);
    }

    fclose($connection);
}

/**
 * The raw bytes of the answer to one path; an int is a pause in microseconds.
 *
 * @return list<int|string>
 */
function answer(string $requestLine, string $method, string $target, string $head, string $body): array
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
        '/http10' => ["HTTP/1.0 200 OK\r\nContent-Length: 2\r\n\r\nok"],
        '/slow' => ["HTTP/1.1 200 OK\r\nContent-Length: 4\r\nConnection: close\r\n\r\n", 1_500_000, 'late'],
        '/early-hints' => ["HTTP/1.1 103 Early Hints\r\nLink: </style.css>; rel=preload\r\n\r\n" . complete('200 OK', ['X-Final: yes'], 'done')],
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

/** @param list<string> $headers */
function complete(string $status, array $headers, string $body): string
{
    $headers[] = 'Content-Length: ' . strlen($body);
    $headers[] = 'Connection: close';

    return 'HTTP/1.1 ' . $status . "\r\n" . implode("\r\n", $headers) . "\r\n\r\n" . $body;
}
