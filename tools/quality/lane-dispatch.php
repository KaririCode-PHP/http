<?php

declare(strict_types=1);

/*
 * The workload of the lane http-dispatch, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): every request an application serves
 * passes its middleware queue. Devkit passes the number of passes in
 * $argv[1] and counts the instructions of one steady pass. A pass dispatches
 * 1,000 server requests through a MiddlewareDispatcher of six middlewares,
 * the problem-details boundary, CORS for one origin, the trailing-slash
 * redirect and three of the application (a request attribute, a response
 * header, a check of the Accept field), in front of a handler that answers
 * with a JSON response. One request in two comes from the allowed origin,
 * one in twenty is a CORS preflight and one in ten has a trailing slash. A
 * run whose counts of statuses differ from the expected ones fails.
 */

namespace KaririCode\Http\Tools\Quality;

use KaririCode\Http\Core\Handler\MiddlewareDispatcher;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\Http\Core\Middleware\CorsConfiguration;
use KaririCode\Http\Core\Middleware\CorsMiddleware;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Core\Middleware\TrailingSlashMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the dispatch, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 1_000;

$handler = new class implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return (new Response(200))
            ->withHeader('Content-Type', 'application/json')
            ->withBody(Stream::fromString('{"tenant":"' . (string) $request->getAttribute('tenant') . '"}'));
    }
};

$tenant = new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request->withAttribute('tenant', strstr($request->getUri()->getHost(), '.', true)));
    }
};

$requestId = new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('X-Request-Id', $request->getHeaderLine('X-Request-Id'));
    }
};

$accept = new class implements MiddlewareInterface {
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return str_contains($request->getHeaderLine('Accept'), 'json') ? $handler->handle($request) : new Response(406);
    }
};

$dispatcher = (new MiddlewareDispatcher($handler))->pipe(
    new ProblemDetailsMiddleware(),
    new CorsMiddleware(new CorsConfiguration(allowedOrigins: ['https://app.example'], allowCredentials: true)),
    new TrailingSlashMiddleware(),
    $tenant,
    $requestId,
    $accept,
);

$requests = [];
for ($i = 0; $i < LANE_REQUESTS; ++$i) {
    $preflight = $i % 20 === 7;
    $server    = [
        'REQUEST_METHOD'    => $preflight ? 'OPTIONS' : 'GET',
        'REQUEST_URI'       => '/api/orders/' . (1000 + $i) . ($i % 10 === 3 ? '/' : ''),
        'SERVER_PROTOCOL'   => 'HTTP/1.1',
        'HTTPS'             => 'on',
        'SERVER_PORT'       => '443',
        'HTTP_HOST'         => 'acme.api.example',
        'HTTP_ACCEPT'       => 'application/json',
        'HTTP_X_REQUEST_ID' => sprintf('%08x', $i),
    ];

    if ($i % 2 === 1 || $preflight) {
        $server['HTTP_ORIGIN'] = 'https://app.example';
    }

    if ($preflight) {
        $server['HTTP_ACCESS_CONTROL_REQUEST_METHOD'] = 'PUT';
    }

    $requests[] = ServerRequest::fromServer($server);
}

$passes   = (int) ($argv[1] ?? 1);
$statuses = [];
$tagged   = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($requests as $request) {
        $response          = $dispatcher->handle($request);
        $status            = $response->getStatusCode();
        $statuses[$status] = ($statuses[$status] ?? 0) + 1;
        $tagged           += $response->getHeaderLine('X-Request-Id') === '' ? 0 : 1;
    }
}

ksort($statuses);

if ($statuses !== [200 => 850 * $passes, 204 => 50 * $passes, 301 => 100 * $passes] || $tagged !== 850 * $passes) {
    fwrite(STDERR, sprintf("http-dispatch: statuses %s, %d tagged over %d passes\n", json_encode($statuses), $tagged, $passes));
    exit(1);
}
