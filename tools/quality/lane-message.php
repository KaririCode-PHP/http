<?php

declare(strict_types=1);

/*
 * The workload of the lane http-message, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): every request an application serves
 * becomes a ServerRequest, and every answer a Response. Devkit passes the
 * number of passes in $argv[1] and counts the instructions of one steady
 * pass. A pass builds 1,000 server requests as ServerRequest::fromGlobals()
 * does, from the variables a web server sets (one in four a POST with a JSON
 * body type; 11 header fields, a query of two parameters and two cookies,
 * HTTPS on port 443), reads the method, the path, the Accept field and the
 * query, adds a route attribute, and answers each with a JSON response of
 * two header fields and a body of 27 bytes. A run whose totals differ
 * from the expected ones fails.
 */

namespace KaririCode\Http\Tools\Quality;

use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the messages, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 1_000;

$inputs = [];
for ($i = 0; $i < LANE_REQUESTS; ++$i) {
    $post   = $i % 4 === 3;
    $page   = (string) ($i % 7 + 1);
    $server = [
        'REQUEST_METHOD'       => $post ? 'POST' : 'GET',
        'REQUEST_URI'          => '/api/orders/' . (1000 + $i) . '?page=' . $page . '&sort=desc',
        'SERVER_PROTOCOL'      => 'HTTP/1.1',
        'HTTPS'                => 'on',
        'SERVER_PORT'          => '443',
        'REMOTE_ADDR'          => '203.0.113.' . ($i % 250 + 1),
        'HTTP_HOST'            => 'api.example.com',
        'HTTP_ACCEPT'          => 'application/json',
        'HTTP_ACCEPT_ENCODING' => 'gzip, deflate, br',
        'HTTP_ACCEPT_LANGUAGE' => 'pt-BR,pt;q=0.9,en;q=0.8',
        'HTTP_USER_AGENT'      => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
        'HTTP_COOKIE'          => 'session=' . sprintf('%032x', $i) . '; theme=dark',
        'HTTP_X_REQUEST_ID'    => sprintf('%08x-%04x', $i, $i % 65536),
        'HTTP_CACHE_CONTROL'   => 'no-cache',
        'HTTP_CONNECTION'      => 'keep-alive',
    ];

    if ($post) {
        $server['CONTENT_TYPE']   = 'application/json';
        $server['CONTENT_LENGTH'] = '27';
    }

    $inputs[] = [$server, ['page' => $page, 'sort' => 'desc'], ['session' => sprintf('%032x', $i), 'theme' => 'dark']];
}

$passes = (int) ($argv[1] ?? 1);
$posts = $pages = $bytes = $json = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($inputs as [$server, $query, $cookies]) {
        $request = ServerRequest::fromServer($server)
            ->withQueryParams($query)
            ->withCookieParams($cookies)
            ->withAttribute('route', 'orders.show');

        $posts += $request->getMethod() === 'POST' ? 1 : 0;
        $pages += (int) ($request->getQueryParams()['page'] ?? 0);
        $json  += $request->getHeaderLine('Accept') === 'application/json' && str_starts_with($request->getUri()->getPath(), '/api/orders/') ? 1 : 0;

        $response = (new Response(200))
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody(Stream::fromString('{"id":' . substr($request->getUri()->getPath(), 12) . ',"status":"paid"}'));

        $bytes += (int) $response->getBody()->getSize() + ($response->getStatusCode() === 200 && $response->hasHeader('content-type') ? 0 : 1_000_000);
    }
}

$expected = [250 * $passes, 3_997 * $passes, 1_000 * $passes, 27_000 * $passes];

if ([$posts, $pages, $json, $bytes] !== $expected) {
    fwrite(STDERR, sprintf("http-message: %d posts, %d pages, %d JSON requests, %d bytes over %d passes\n", $posts, $pages, $json, $bytes, $passes));
    exit(1);
}
