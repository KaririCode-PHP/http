# KaririCode HTTP

[![CI](https://github.com/KaririCode-PHP/http/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/http/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/http)](https://packagist.org/packages/kariricode/http)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

PSR-7 messages, PSR-17 factories, PSR-15 middleware and routing, and a PSR-18 client, with CORS, mTLS and proxy support.

PHP gives an application its request as superglobals and takes the answer
through `header()` and `echo`, so every part that reads or changes them depends
on global state. This library gives you the request and the response as objects
of the PSR interfaces, runs middleware around your handler, picks the handler by
route, sends the answer, and calls other services. With it you build a JSON API
or a site without a framework, the backend of a browser application on another
domain, an API that only partners with a client certificate can call, or a
package that needs PSR-7 objects to work with.

It needs no framework and no running service: PHP-FPM behind your web server, or
PHP's built-in server while you develop, is enough. Every value is checked when
it enters a message, so a header value, a method or a reason phrase cannot start
a line of its own in what is sent.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Client](#client)
- [Problem details](#problem-details)
- [CORS](#cors)
- [Client certificates (mTLS)](#client-certificates-mtls)
- [Trusted proxies](#trusted-proxies)
- [Limits](#limits)
- [Errors](#errors)
- [Upgrading from 6.2](#upgrading-from-62)
- [Upgrading from 6.0](#upgrading-from-60)
- [Upgrading from 5.x](#upgrading-from-5x)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

A request goes through a queue of middleware to one handler, and the response
comes back through the same queue. Each middleware either answers or passes the
request on. You choose which ones run and in which order; this order meets the
preconditions of all of them:

```text
ServerRequest::fromGlobals()
  -> TrustedProxyMiddleware        the client's address, scheme and host
  -> CorsMiddleware                preflights, and the CORS fields of the answers
  -> ProblemDetailsMiddleware      a failure below becomes an error answer
  -> ClientCertificateMiddleware   403 without an accepted certificate
  -> TrailingSlashMiddleware       /users/ and /users reach one route
  -> RouterRequestHandler          the route's own middleware, then its handler
SapiEmitter::emit()
```

| You want to | Use | See |
|---|---|---|
| serve an API or a site without a framework | `MiddlewareDispatcher`, `RouterRequestHandler` and `SapiEmitter` | [Usage](#usage) |
| put a guard on some routes only | the route's `middleware` list | [Dispatch and routing](#dispatch-and-routing) |
| answer failures in one JSON format, without showing the inside of the application | `ProblemDetailsMiddleware` | [Problem details](#problem-details) |
| let a browser application on another domain call your API | `CorsMiddleware` | [CORS](#cors) |
| accept only callers with a known certificate | `ClientCertificateMiddleware` | [Client certificates](#client-certificates-mtls) |
| know who the client is behind a load balancer | `TrustedProxyMiddleware` | [Trusted proxies](#trusted-proxies) |
| call another service over HTTP | `HttpClient` | [Client](#client) |
| give a library the PSR-17 factories it asks for | `HttpFactory` | [Messages](#messages) |

**Boundaries.** The parts meet through the PSR interfaces, so middleware and
handlers of other packages fit in the same queue, and each part here works with
the messages of another package. Your web server terminates TLS and decides
which hosts reach PHP. Your application supplies the handlers and the container
lookup, decodes JSON bodies, escapes the HTML it returns, and does its own
authentication and sessions. These KaririCode packages cover the needs next to
this one:

- [`kariricode/rest-api`](https://github.com/KaririCode-PHP/rest-api): JSON
  request bodies within a size limit, content negotiation and entity tags.
- [`kariricode/runtime`](https://github.com/KaririCode-PHP/runtime): the same
  handler under FrankenPHP, RoadRunner or Swoole.
- [`kariricode/authenticator`](https://github.com/KaririCode-PHP/authenticator)
  and [`kariricode/rate-limiter`](https://github.com/KaririCode-PHP/rate-limiter):
  PSR-15 middleware for who calls, and how often.
- [`kariricode/service-client`](https://github.com/KaririCode-PHP/service-client):
  outbound calls with retries, a circuit breaker and tracing.

## Features

**Messages and factories**

- **PSR-7 messages.** Requests, responses, server requests, URIs, streams and
  uploaded files. Each `with…()` call returns a copy. Header fields, methods,
  request targets, status codes and URI parts are checked when they enter.
  [Messages](#messages), [ADR-005](docs/adr/ADR-005-message-validation.md)
- **The request PHP received.** Built from the superglobals or from an array in
  the shape of `$_SERVER`. A malformed Host does not reach the URI, and the
  scheme never comes from a header. [Messages](#messages)
- **Uploads.** `$_FILES`, nested fields included, as a tree of files; under a web
  server a file moves only when PHP received it as an upload.
  [SPEC-001 §5](docs/spec/SPEC-001-http-architecture.md#5-streams-and-uploads)
- **PSR-17 factories.** All six interfaces in one object, `HttpFactory`, for code
  that must not name an implementation. [Messages](#messages)
- **Status codes.** An enum with the codes of RFC 9110 and the IANA registry,
  their reason phrases and their classes, such as client or server error.
  [StatusCode](src/Enum/StatusCode.php)
- **Parts for your own messages.** The grammar checks (`HttpGrammar`), the traits
  that the messages share (`MessageState`, `RequestLine`), and a helper that runs
  one PHP call without its warnings (`Silently`).
  [SPEC-001 §3](docs/spec/SPEC-001-http-architecture.md#3-messages)

**Serving a request**

- **Middleware queue.** PSR-15: the first middleware piped is the outermost. A
  middleware may call the rest of the queue more than once, for a retry; for one
  run of a fixed list there is `MiddlewareStep`.
  [Dispatch and routing](#dispatch-and-routing)
- **Routing.** A handler over
  [kariricode/router](https://github.com/KaririCode-PHP/router): route
  parameters as request attributes, middleware for each route, routes bound to a
  host or a scheme, redirects for a trailing slash, a fallback route, and the
  answers to 404, 405, OPTIONS and HEAD. `HttpNormalizer` gives the router a
  PSR-7 request when you call it yourself.
  [Dispatch and routing](#dispatch-and-routing)
- **Plain handlers.** A closure or any callable returns a response, an array or
  object (JSON), a string (HTML), another scalar (text) or `null` (204).
  `CallableHandler` does the same without a router.
  [Dispatch and routing](#dispatch-and-routing)
- **Trailing slashes.** Redirect GET and HEAD to the path without the slash, or
  only rewrite the path (`redirect: false`); the other methods are always
  rewritten. [Dispatch and routing](#dispatch-and-routing)
- **Sending the response.** The status line, every header field, and the body in
  chunks of 8 KiB, a size you can change, until the client goes away.
  [SPEC-001 §11](docs/spec/SPEC-001-http-architecture.md#11-emitter)

**Failures, browsers, proxies and certificates**

- **Error answers.** RFC 9457 problem details, with the status taken from the
  category of the exception and one entry for each invalid field. A closure of
  yours receives each fault of the server, and another gives the correlation ID.
  The encoder also works alone, for a failure that is not an exception or a
  status you choose. [Problem details](#problem-details)
- **CORS.** A public policy, one origin with credentials, or a list of origins,
  with the methods, the header fields and the time a browser keeps a preflight.
  [CORS](#cors)
- **Client certificates.** Required, optional or not asked for; an allow-list of
  subjects, pinned SHA-256 fingerprints and the validity period, with the
  certificate read from the web server's variables or from the headers of a
  proxy you trust. The accepted certificate is a request attribute with its
  subject, issuer, serial and dates.
  [Client certificates](#client-certificates-mtls)
- **TLS settings for a PHP stream server.** `TlsConfiguration` gives the stream
  options: TLS 1.2 or later, and the suites RFC 9325 recommends unless you name
  others. kariricode/websocket uses it for `wss://`.
  [SPEC-001 §9](docs/spec/SPEC-001-http-architecture.md#9-client-certificates)
- **Trusted proxies.** The client's address, scheme and host from `Forwarded`,
  or from `X-Forwarded-*`, whichever your proxies write, and only when a proxy
  you list connects.
  `NetworkRange` tells whether an IPv4 or IPv6 address is in a CIDR range.
  [Trusted proxies](#trusted-proxies)

**Calling another service**

- **PSR-18 client.** http and https over PHP's own streams, without ext-curl. It
  verifies the server's certificate and name, and takes a timeout, a limit for
  the body and the TLS 1.2 suites. A 4xx, a 5xx and a redirect come back as
  responses. [Client](#client)

**Across the package**

- **Coded exceptions.** One final class and one code for each failure; the
  PSR-18 interfaces are implemented for the client's. [Errors](#errors)
- **A clock you can replace.** The certificate check takes any PSR-20 clock;
  `SystemClock` is the default. [ADR-007](docs/adr/ADR-007-client-certificate-trust.md)

## Requirements

- PHP ^8.4
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^3.0
- [kariricode/router](https://github.com/KaririCode-PHP/router) ^6.0
- [psr/clock](https://packagist.org/packages/psr/clock) ^1.0
- [psr/http-client](https://packagist.org/packages/psr/http-client) ^1.0
- [psr/http-factory](https://packagist.org/packages/psr/http-factory) ^1.1
- [psr/http-message](https://packagist.org/packages/psr/http-message) ^2.0
- [psr/http-server-handler](https://packagist.org/packages/psr/http-server-handler)
  ^1.0
- [psr/http-server-middleware](https://packagist.org/packages/psr/http-server-middleware)
  ^1.0
- `ext-openssl`, suggested: `HttpClient` needs it for https, and certificate
  fingerprints are computed with it
- `allow_url_fopen=1`, PHP's default, for `HttpClient`

## Installation

```bash
composer require kariricode/http
```

## Usage

An API with one route, run without a web server. In a project where the package
is installed, save this as `orders.php` and run
`php -d zend.assertions=1 -d assert.exception=1 orders.php`:

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Http\Core\Handler\MiddlewareDispatcher;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;
use Psr\Http\Message\ServerRequestInterface;

$routes = (new RouteRegistry())->get(
    '/orders/{id:int}',
    static fn(ServerRequestInterface $request): array => ['id' => (int) $request->getAttribute('id'), 'status' => 'paid'],
);

// The second argument turns a route's handler into a callable: here it is one already.
$router = new RouterRequestHandler($routes, static fn(mixed $target): mixed => $target);
$app = (new MiddlewareDispatcher($router))->pipe(new ProblemDetailsMiddleware());

$found = $app->handle(new ServerRequest('GET', '/orders/42'));
assert($found->getStatusCode() === 200);
assert((string) $found->getBody() === '{"id":42,"status":"paid"}');

$missing = $app->handle(new ServerRequest('GET', '/invoices/7'));
assert($missing->getStatusCode() === 404);
assert($missing->getHeaderLine('Content-Type') === 'application/problem+json');

echo $found->getBody(), PHP_EOL;
```

It prints `{"id":42,"status":"paid"}`. To serve it, replace the lines from
`$found` on with one that reads the real request and sends the answer:
`(new SapiEmitter())->emit($app->handle(ServerRequest::fromGlobals()));`, with
`use KaririCode\Http\Core\Emitter\SapiEmitter;` above. Then
`php -S localhost:8000 orders.php` answers on `http://localhost:8000/orders/42`.

The cookies of a response go out next to those that PHP has set itself, with
`setcookie()` or `session_start()`.

### Messages

```php
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;

$request = ServerRequest::fromGlobals();
$page = (int) ($request->getQueryParams()['page'] ?? 1);

$response = (new Response(201))
    ->withHeader('Location', '/orders/42')
    ->withBody(Stream::fromString('{"id":42}'));
```

Values are checked when they enter a message:

```php
// illustrative — shows the exception an invalid header value throws
$response->withHeader('Location', "/x\r\nSet-Cookie: admin=1");
// InvalidHeaderValueException [HTTP_1701]: Header "Location" needs a string value
// without CR, LF or other control characters.
```

`ServerRequest::fromGlobals()` treats the client's input as untrusted: a Host
header that is not `host[:port]` does not reach the URI, the scheme comes from
the server (`HTTPS`), never from `X-Forwarded-Proto`, and malformed header
fields are skipped instead of failing the request.

A library that asks for PSR-17 factories takes one object for all six:

```php
use KaririCode\Http\Core\Factory\HttpFactory;

$factory = new HttpFactory();
$response = $factory->createResponse(404)->withBody($factory->createStream('{"error":"not found"}'));

assert($response->getReasonPhrase() === 'Not Found');
assert((string) $response->getBody() === '{"error":"not found"}');
```

### Dispatch and routing

```php
// illustrative — needs kariricode/router, your container and your ShowUser handler
use KaririCode\Http\Core\Emitter\SapiEmitter;
use KaririCode\Http\Core\Handler\MiddlewareDispatcher;
use KaririCode\Http\Core\Middleware\CorsConfiguration;
use KaririCode\Http\Core\Middleware\CorsMiddleware;
use KaririCode\Http\Core\Middleware\TrailingSlashMiddleware;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;

$routes = (new RouteRegistry())
    ->get('/users/{id}', ShowUser::class, name: 'user.show', middleware: ['auth']);

$router = new RouterRequestHandler($routes, static fn(mixed $target): mixed => $container->get($target));

$app = (new MiddlewareDispatcher($router))
    ->pipe(new CorsMiddleware(CorsConfiguration::singleOrigin('https://app.example.com')))
    ->pipe(new TrailingSlashMiddleware());

(new SapiEmitter())->emit($app->handle(ServerRequest::fromGlobals()));
```

- Route parameters and `_route` become request attributes.
- The URI's host and scheme go to the router as a `MatchContext`, so routes
  bound with `host:` or `scheme:` match.
- With the router's `TrailingSlashPolicy::Redirect`, a near miss answers 301
  (GET, HEAD) or 308 to the other spelling, query kept; a route set with
  `fallback()` answers what no route matches, with status 404.
- A route middleware name that does not resolve to a PSR-15 middleware throws
  (`HTTP_1766`) instead of being skipped, so `auth` cannot silently drop out.
- A handler may return a response, `null` (204), a string (HTML), an array or
  object (JSON) or another scalar (text).
- `TrailingSlashMiddleware` redirects `GET /users/` to `/users` with a
  host-free Location.
- What no route matches is answered as RFC 9457 problem details, in the format
  `ProblemDetailsMiddleware` gives a failure: 404, or 405 with Allow
  ([ADR-011](docs/adr/ADR-011-routing-answers-as-http-says.md)).
- An OPTIONS request for a path without an OPTIONS route is 204 with Allow;
  given the patch formats the application reads, the path that takes PATCH
  also gets Accept-Patch (RFC 5789 §3.1). A response to HEAD leaves without
  content, with the Content-Length GET would send when the size is known.

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Integration\RouterRequestHandler;
use KaririCode\Router\Core\RouteRegistry;

$routes = (new RouteRegistry())->get('/orders/{id}', 'show')->patch('/orders/{id}', 'update');
$handler = new RouterRequestHandler($routes, static fn(mixed $target): \Closure => static fn(): array => ['id' => 7], acceptPatch: ['application/merge-patch+json']);

$options = $handler->handle(new ServerRequest('OPTIONS', '/orders/7'));
echo $options->getStatusCode(), ' ', $options->getHeaderLine('Allow'), ' | ', $options->getHeaderLine('Accept-Patch'), "\n";
// 204 GET, HEAD, PATCH, OPTIONS | application/merge-patch+json

$refused = $handler->handle(new ServerRequest('DELETE', '/orders/7'));
echo $refused->getStatusCode(), ' ', $refused->getHeaderLine('Content-Type'), ' ', $refused->getHeaderLine('Allow'), "\n";
// 405 application/problem+json GET, HEAD, PATCH, OPTIONS

$head = $handler->handle(new ServerRequest('HEAD', '/orders/7'));
echo '[', $head->getBody(), '] ', $head->getHeaderLine('Content-Length'), "\n";
// [] 8
```

## Client

`HttpClient` sends a PSR-7 request through PHP's http and https stream
wrappers and returns the answer as a PSR-7 response (PSR-18). The example runs
in a checkout of this repository, against its loopback test server, which the
installed package leaves out: in an application, pass your service's URI
instead of the fixture URL. For protected requests,
authorize the destination and require HTTPS in the calling application. The
client verifies the TLS peer and its hostname via PHP's HTTPS stream, speaks
TLS 1.2 or later with the suites RFC 9325 recommends, and returns redirects
without following them. The caller supplies the trust store and independently
authorizes any later request.

```php
use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Tests\Support\LoopbackServer;

$server = LoopbackServer::start();
try {
    $client = new HttpClient(timeout: 5.0, maxResponseBytes: 1_048_576);
    $response = $client->sendRequest(new Request('GET', $server->url('/http10')));
    if ($response->getStatusCode() !== 200 || (string) $response->getBody() !== 'ok') {
        throw new RuntimeException('Unexpected loopback response.');
    }
    echo $response->getStatusCode(), ' ', (string) $response->getBody(), "\n";
    // 200 ok
} finally {
    $server->stop();
}
```

The target of `withRequestTarget()` goes out as it is when it is a path with its
query; any other form, such as the `*` of `OPTIONS *`, is refused before a
connection is opened (HTTP_1780).
A 4xx or 5xx is a response, a redirect is returned and not followed, and the
body is read into memory, to the end its header fields frame. A request it
cannot send, one of another package with a header out of the grammar of HTTP
included, is 1780; a network failure, or a body that stops before its end,
1781; an answer it cannot read in one way 1782; a body over
`maxResponseBytes` 1783. All are under `ClientException`
([ADR-013](docs/adr/ADR-013-http-client.md)). Without `maxResponseBytes` the
body has no limit: set one for a server you do not control, and keep a
`memory_limit`, the only bound of its header section.

## Problem details

`ProblemDetailsMiddleware` is the error boundary of the pipeline: any
Throwable from the layers inside is classified by kariricode/exception
(`Failure::of()`) and answered as RFC 9457, with the status
[Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
sets for its category. The same exception gets the same meaning here as on
gRPC, GraphQL or the console ([ADR-008](docs/adr/ADR-008-problem-details.md)).

```php
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\ProblemDetailsMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class InvoiceNotFound extends \OutOfBoundsException implements NotFound {}

$handler = new class () implements RequestHandlerInterface {
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        throw new InvoiceNotFound('[IV_7210] No invoice has that number.');
    }
};

$response = (new ProblemDetailsMiddleware())->process(new ServerRequest('GET', '/invoices/7'), $handler);

assert($response->getStatusCode() === 404);
assert($response->getHeaderLine('Content-Type') === 'application/problem+json');
assert(json_decode((string) $response->getBody(), true) === [
    'type' => 'about:blank',
    'title' => 'Not Found',
    'status' => 404,
    'detail' => 'No invoice has that number.',
    'code' => 'IV_7210',
]);
```

| Category | Status |
|---|---|
| Validation | 422, with `errors[]` (`detail`, `pointer`, `code`) for a `Failure::invalid()` |
| Protocol | 400 |
| NotFound | 404 |
| Unauthenticated | 401, with the configured `WWW-Authenticate` challenge |
| PermissionDenied | 403 |
| Conflict | 409 |
| ResourceExhausted | 429, with `Retry-After` when the delay is known |
| DeadlineExceeded | 504 |
| Runtime | 503 with `Retry-After` when the delay is known, 500 otherwise |
| Configuration, ContainerFailure, any other Throwable | 500 |

- A fault of the server shows a generic text, never its message or its
  code. Pass a `report` closure that logs it, such as
  `report: static fn(\Throwable $error) => $logger->error('Request failed', ['exception' => $error])`:
  the middleware caught the exception, so without one nothing records the
  fault, not even PHP's error log. `correlate` gives the ID the response
  quotes as `correlationId`.
- Pipe a middleware that adds response headers, such as `CorsMiddleware`, before
  this one. Piped after it, that middleware never sees the error answer, which
  leaves without those headers.
- `Core\Problem\ProblemDetails::encode()` answers a `Failure` that did not come
  from an exception, such as `Failure::invalid($validationResult)`;
  `encodeAs()` writes the same body with a status the caller chooses, for one
  a category cannot name: the 405 of routing, the 406, 412 or 415 of a REST
  API ([ADR-011](docs/adr/ADR-011-routing-answers-as-http-says.md)).
- `new ProblemDetails(debug: true)` adds the cause's class and message; keep
  it off in production builds (Spec §23.6).

## CORS

```php
use KaririCode\Http\Core\Middleware\CorsConfiguration;

CorsConfiguration::permissive();                         // public API: "*", no credentials
CorsConfiguration::singleOrigin('https://app.example.com'); // one origin, with credentials
new CorsConfiguration(allowedOrigins: ['https://a.example', 'https://b.example'], allowCredentials: true);
```

Credentials with the wildcard origin are refused at construction
(`HTTP_1760`): echoing the request's Origin would let any site read
credentialed responses. Listed policies add `Vary: Origin` to every response.

## Client certificates (mTLS)

```php
// illustrative — needs the application's middleware pipeline and certificates on disk
use KaririCode\Http\Core\Middleware\ClientCertificateMiddleware;
use KaririCode\Http\Core\Security\TlsConfiguration;

$tls = TlsConfiguration::mutual('/etc/tls/server.pem', '/etc/tls/server.key', '/etc/tls/clients-ca.pem')
    ->withTrustedProxies(['10.0.0.0/8'])          // only these peers may send X-SSL-Client-* headers
    ->withAllowedDns(['CN=billing,O=Acme'])
    ->withTrustedFingerprints(['3f:2a:…']);     // SHA-256, 64 digits

$app->pipe(new ClientCertificateMiddleware($tls));
// handlers read $request->getAttribute('client_certificate')
```

The certificate is believed only from the web server's `SSL_CLIENT_*`
variables, or from `X-SSL-Client-*` headers when `REMOTE_ADDR` is a trusted
proxy; from anyone else those headers are removed. Verification must read
`SUCCESS`, and with pinning the certificate itself must arrive.

- A header a trusted proxy does not write is the client's own words. Behind a
  proxy, set or remove on every request `X-SSL-Client-Verify`, `-DN`, `-Issuer`,
  `-Serial`, `-SHA256`, `-Fingerprint`, `-Cert`, `-NotBefore` and `-NotAfter`,
  `X-Client-DN` and `X-Client-Issuer-DN`
  ([ADR-007](docs/adr/ADR-007-client-certificate-trust.md)).
- To pin fingerprints, forward the certificate (`$ssl_client_escaped_cert` in
  nginx): the package computes its SHA-256 fingerprint, with ext-openssl, and
  reads none from a header. A pin that is not a SHA-256 digest is refused
  (1769); the `$ssl_client_fingerprint` of nginx is SHA-1.
- Have the proxy drop field names with an underscore, as nginx does by default:
  PHP reads `X_SSL_Client_DN` as `X-SSL-Client-DN`.

## Trusted proxies

Behind a load balancer, PHP sees the proxy: its address, often `http` and
an internal port. `TrustedProxyMiddleware` gives the request back what the
client asked for, only when the peer that connected is a proxy you list:

```php
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Middleware\TrustedProxyMiddleware;
use KaririCode\Http\Integration\CallableHandler;
use Psr\Http\Message\ServerRequestInterface;

$request = new ServerRequest(
    method: 'GET',
    uri: 'http://app.internal:8080/orders',
    headers: ['Forwarded' => 'for=198.51.100.66;host=forged.example, for=203.0.113.7;proto=https;host=shop.example'],
    serverParams: ['REMOTE_ADDR' => '10.0.0.5'],
);
$handler = new CallableHandler(static fn(ServerRequestInterface $seen): string => $seen->getUri() . ' ' . $seen->getAttribute(TrustedProxyMiddleware::CLIENT_ADDRESS));

echo (new TrustedProxyMiddleware(['10.0.0.0/8']))->process($request, $handler)->getBody(), "\n";
// https://shop.example/orders 203.0.113.7
```

- The chain is read from the right, past every trusted proxy: the first
  address that is not one is the client, so what a client writes to its left
  is never believed ([ADR-012](docs/adr/ADR-012-trusted-proxies.md)).
- A field your proxies do not write is the client's own words, so say which
  family they write (OWASP ASVS 5.0 V4.1.3): `ForwardingFields::Forwarded`
  (RFC 7239), the default, or `ForwardingFields::XForwarded` for proxies that
  write X-Forwarded-*, as nginx is usually set up to. The other family is not
  read.
- Of X-Forwarded-Proto, -Host and -Port the value in the same place from the
  right as the client's address is read, or the only value. Each proxy either
  overwrites them or adds to them as it adds to X-Forwarded-For. The edge proxy
  drops names with an underscore: PHP reads `X_Forwarded_For` as
  `X-Forwarded-For`.
- From a peer you do not list, the fields are ignored and the client is the
  peer. From one you list, the last 8 KiB and the last 32 members of a field
  are read, from the right. When the walk reaches a member out of the grammar,
  or what a limit left unread, the client is unknown: the attribute is null,
  never the address of a proxy. The same holds for a Forwarded or
  X-Forwarded-For with a character no field may hold; an X-Forwarded-Proto,
  -Host or -Port with one is ignored. Give null no access, and count those
  requests together in a rate limit.
- List proxies only: a client whose address is in a listed range is read as a
  proxy, and what it wrote is believed.
- An IPv4 range also holds the IPv4-mapped IPv6 form of its addresses, such as
  `::ffff:10.0.0.5`, which a server that listens on both families reports.
- Pass the attribute to kariricode/rate-limiter's `keyOf`, and place the
  middleware in front of anything that reads the host or the scheme.

## Limits

- There is no HTTP server here: PHP's SAPI, or a runtime that builds PSR-7
  requests, serves them ([SPEC-001 §1](docs/spec/SPEC-001-http-architecture.md#1-scope)).
- `ServerRequest::fromGlobals()` takes the parsed body from `$_POST`. A JSON body,
  and the form of a PUT or a PATCH, stay in the body stream for the application
  to decode ([SECURITY.md](SECURITY.md#threat-model)).
- Any well-formed Host reaches the URI. The web server decides which hosts reach
  the application, and a route bound to a host is not access control
  ([SECURITY.md](SECURITY.md#threat-model)).
- Two answers are JSON but not problem details: the 403 of
  `ClientCertificateMiddleware`, and the 500 for a route whose handler is not
  callable (SPEC-001
  [§9](docs/spec/SPEC-001-http-architecture.md#9-client-certificates) and
  [§10](docs/spec/SPEC-001-http-architecture.md#10-router-integration)).
- Without a `report` closure, nothing records a fault that
  `ProblemDetailsMiddleware` caught ([ADR-008](docs/adr/ADR-008-problem-details.md)).
- The exceptions carry no HTTP status: a failure's status comes from its
  category, as Specification ADR-001 sets and `ProblemDetails` encodes
  ([ADR-003](docs/adr/ADR-003-exception-families-and-code-block.md),
  [ADR-008](docs/adr/ADR-008-problem-details.md)).
- CORS hides an answer from a page; it does not stop a request. One from an
  origin outside the list still reaches the handler
  ([ADR-006](docs/adr/ADR-006-cors-policy.md)).
- The client-certificate policy checks no signature, chain or revocation: the
  web server or the proxy must. An allowed subject is compared as a whole, in the form
  the server writes it, and a certificate whose dates are unknown passes the
  validity check ([ADR-007](docs/adr/ADR-007-client-certificate-trust.md)).
- The client's address is only as good as your proxies: they must write the
  family of fields you tell the middleware to read, and it can be null
  ([Trusted proxies](#trusted-proxies)).
- Messages are immutable but the body stream is shared between copies, as PSR-7
  intends: reading one copy's body moves the others' position
  ([ADR-001](docs/adr/ADR-001-psr-messages.md)).
- `HttpClient` waits for its answer, opens a connection for each request and does
  not retry. It bounds each wait with its timeout, not the whole call, and
  cannot prove the end of an answer that has neither Content-Length nor chunks.
  It keeps the whole body in memory, with no limit unless you set
  `maxResponseBytes`, speaks HTTP/1.0 and HTTP/1.1 only, does not follow
  redirects and has no proxy setting. It keeps no list of allowed destinations:
  check a host that a user chose. A body sent without Content-Type goes out as
  application/x-www-form-urlencoded, PHP's default, and an `OPTIONS *` request
  goes out as `OPTIONS /` ([ADR-013](docs/adr/ADR-013-http-client.md)).
- A middleware name that does not resolve fails the request; it is never
  skipped, since it may be a security control
  ([ADR-002](docs/adr/ADR-002-router-integration.md)).

## Errors

Codes come from block 1700–1799, which `CODE-BLOCKS.md` of
`kariricode/exception` registers for kariricode/http under the prefix HTTP;
`$e->errorCode` is the `HttpCode` case and `getCode()` its integer. Each
failure is a final class whose private constructor fixes its code, and each
named constructor states one rule. Its family says who fixes it: the grammar
a request carries is `Protocol` (a 400 through `ProblemDetails`), what the
calling code passed or a setting is `Configuration`, a resource that failed is
`Runtime`. Messages name the rule and never repeat the value they refuse: that
is typed data on the failure (`$mode`, `$origin`, `$proxy`, …), so log the
message and the code, not the object. PSR-7 asks for
`\InvalidArgumentException` and `\RuntimeException`, so the six abstract bases
extend those types and carry the code through `CarriesErrorCode`; a `catch` of
the 5.x names keeps working ([ADR-009](docs/adr/ADR-009-one-class-per-failure.md)).

| Code | Exception | Base | Family | Named constructors |
|---|---|---|---|---|
| HTTP_1700 | `InvalidHeaderNameException` | `InvalidMessageException` | Protocol | `notAToken()` |
| HTTP_1701 | `InvalidHeaderValueException` | `InvalidMessageException` | Protocol | `notFieldContent()` |
| HTTP_1702 | `InvalidMethodException` | `InvalidMessageException` | Protocol | `notAToken()` |
| HTTP_1703 | `InvalidProtocolVersionException` | `InvalidMessageException` | Protocol | `malformed()` |
| HTTP_1704 | `InvalidRequestTargetException` | `InvalidMessageException` | Protocol | `malformed()` |
| HTTP_1705 | `InvalidStatusCodeException` | `InvalidMessageException` | Configuration | `outOfRange()` |
| HTTP_1706 | `InvalidReasonPhraseException` | `InvalidMessageException` | Configuration | `withControlCharacters()` |
| HTTP_1707 | `InvalidUploadedFilesException` | `InvalidMessageException` | Configuration | `notATree()` |
| HTTP_1708 | `InvalidParsedBodyException` | `InvalidMessageException` | Configuration | `notArrayObjectOrNull()` |
| HTTP_1709 | `InvalidTargetPathException` | `InvalidMessageException` | Configuration | `emptyOrNul()` |
| HTTP_1710 | `InvalidStreamResourceException` | `InvalidMessageException` | Configuration | `notAnOpenStream()` |
| HTTP_1711 | `UnsupportedRequestException` | `InvalidMessageException` | Configuration | `notAServerRequest()` |
| HTTP_1712 | `InvalidStreamModeException` | `InvalidMessageException` | Configuration | `unknown()` |
| HTTP_1720 | `UnparsableUriException` | `InvalidUriException` | Protocol | `notAUri()` |
| HTTP_1721 | `InvalidSchemeException` | `InvalidUriException` | Protocol | `malformed()` |
| HTTP_1722 | `InvalidHostException` | `InvalidUriException` | Protocol | `malformed()` |
| HTTP_1723 | `InvalidPortException` | `InvalidUriException` | Protocol | `outOfRange()` |
| HTTP_1730 | `StreamDetachedException` | `StreamException` | Configuration | `afterDetach()` |
| HTTP_1731 | `StreamNotSeekableException` | `StreamException` | Configuration | `cannotSeek()` |
| HTTP_1732 | `StreamNotReadableException` | `StreamException` | Configuration | `cannotRead()` |
| HTTP_1733 | `StreamNotWritableException` | `StreamException` | Configuration | `cannotWrite()` |
| HTTP_1734 | `StreamOperationFailedException` | `StreamException` | Runtime | `tellFailed()`, `seekFailed()`, `writeFailed()`, `readFailed()`, `contentsUnreadable()` |
| HTTP_1735 | `StreamOpenFailedException` | `StreamException` | Runtime | `notOpened()` |
| HTTP_1740 | `UploadErrorException` | `UploadedFileException` | Configuration | `failed()` |
| HTTP_1741 | `UploadAlreadyMovedException` | `UploadedFileException` | Configuration | `movedBefore()` |
| HTTP_1742 | `UploadMoveFailedException` | `UploadedFileException` | Runtime | `notMoved()` |
| HTTP_1750 | `EmitterException` | kariricode/exception `ConfigurationException` | Configuration | `headersAlreadySent()` |
| HTTP_1760 | `CorsWildcardWithCredentialsException` | `InvalidConfigurationException` | Configuration | `withCredentials()` |
| HTTP_1761 | `InvalidCorsOriginException` | `InvalidConfigurationException` | Configuration | `malformed()` |
| HTTP_1762 | `NegativeMaxAgeException` | `InvalidConfigurationException` | Configuration | `belowZero()` |
| HTTP_1763 | `InvalidTrustedProxyException` | `InvalidConfigurationException` | Configuration | `malformed()` |
| HTTP_1764 | `InvalidBufferSizeException` | `InvalidConfigurationException` | Configuration | `belowOneByte()` |
| HTTP_1765 | `InvalidVerifyDepthException` | `InvalidConfigurationException` | Configuration | `belowOne()` |
| HTTP_1766 | `UnresolvableMiddlewareException` | `InvalidConfigurationException` | Configuration | `notPsr15()` |
| HTTP_1767 | `InvalidTimeoutException` | `InvalidConfigurationException` | Configuration | `notPositive()` |
| HTTP_1768 | `InvalidResponseLimitException` | `InvalidConfigurationException` | Configuration | `belowOneByte()` |
| HTTP_1769 | `InvalidFingerprintException` | `InvalidConfigurationException` | Configuration | `notSha256()` |
| HTTP_1780 | `UnsendableRequestException` | `ClientException` | Configuration | `withoutHost()`, `unsupportedScheme()`, `unsupportedProtocolVersion()`, `malformed()` |
| HTTP_1781 | `NetworkFailureException` | `ClientException` | Runtime | `unreachable()`, `noAnswer()`, `timedOut()`, `cutShort()` |
| HTTP_1782 | `UnparsableResponseException` | `ClientException` | Runtime | `withoutStatusLine()`, `malformedHeader()`, `rejected()`, `interimsOverLimit()`, `ambiguousLength()`, `unknownTransferCoding()`, `malformedChunk()` |
| HTTP_1783 | `ResponseTooLargeException` | `ClientException` | Runtime | `overLimit()` |

## Upgrading from 6.3

7.0.0 (unreleased) trusts less of what a proxy passes on
([ADR-007](docs/adr/ADR-007-client-certificate-trust.md) and
[ADR-012](docs/adr/ADR-012-trusted-proxies.md), amendments):

- `TrustedProxyMiddleware` takes the one family of fields the proxies write in
  place of two flags: `legacyHeaders: true`, with or without
  `forwarded: false`, becomes `ForwardingFields::XForwarded`, and nothing stays
  `ForwardingFields::Forwarded`. Proxies that write some of each must agree on
  one.
- `TlsConfiguration` refuses a pin that is not a SHA-256 digest (1769), and a
  fingerprint counts only when the certificate arrives with it: have the proxy
  send `X-SSL-Client-Cert`.
- An IPv4 range holds the IPv4-mapped IPv6 form of its addresses: a range such
  as `::ffff:10.0.0.0/104` next to `10.0.0.0/8` is no longer needed.
- A response that `HttpClient` cannot read (1782) is a `Runtime` failure, which
  `ProblemDetails` answers with 500, and no longer a `Protocol` one, which was a
  400 to your own client.
- `HttpClient` refuses a request target that is not a path with its query, such
  as the `*` of `OPTIONS *` (1780); it sent `/` in its place.

## Upgrading from 6.2

Existing calls do not change, but the client's address can be unknown,
`HttpClient` refuses what it used to return, and TLS is stricter
([ADR-012](docs/adr/ADR-012-trusted-proxies.md) and
[ADR-013](docs/adr/ADR-013-http-client.md), amendments):

- `client_address` is null where the chain a trusted proxy forwards cannot be
  read. A rate limit or an access rule keyed by it needs an answer for null.
  If a middleware of yours removes Forwarded, pass `forwarded: false` instead.
- X-Forwarded-Host, -Proto and -Port are read in the same place from the right
  as the client's address, or as their only value. Each proxy overwrites them
  or adds to them as it adds to X-Forwarded-For; otherwise the scheme or the
  host can change.
- A chunked body that stops before its last chunk is a network failure (1781).
  Two different lengths, a length that is not a decimal number, a broken chunk
  and a transfer coding other than chunked are an unparsable response (1782).
- A request of another PSR-7 package whose method, target, header name or header
  value is out of the grammar of HTTP is not sent (1780).
- The client and the server options of `TlsConfiguration` speak TLS 1.2 or
  later, over 1.2 with the suites RFC 9325 recommends. A server that has none of
  them, such as one with static RSA or DHE only, is now a failed connection
  (1781): name its suites in `new HttpClient(cipherList: …)`, or pass null for
  PHP's list, as in 6.2. A TLS server built from `toStreamContextOptions()`, as
  kariricode/websocket does, now refuses a client that has none of them: name
  its suites with `withCipherList()`, or pass `OPENSSL_DEFAULT_STREAM_CIPHERS`
  for PHP's list.
- `kariricode/exception` ^3.0 is required, and Composer installs
  kariricode/router 6.0.3 or later with it. Update them together:
  `composer update kariricode/http --with-all-dependencies`. Code that uses
  `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or
  `InvalidFailureException` of kariricode/exception may have to change
  ([upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30)).

## Upgrading from 6.0

6.1.0 adds to the API and changes two bodies:

- The 404 and 405 of `RouterRequestHandler` are problem details
  (`application/problem+json`, with `type`, `title`, `status`, `detail` and
  `code`), no longer `{"error": …, "status": …}`; a client that read `error`
  reads `title` or `code`.
- The Allow of a 405 lists OPTIONS, which the handler now answers with 204
  for a path without an OPTIONS route. A response to HEAD leaves without
  content.
- `RouterRequestHandler` takes two optional parameters, `acceptPatch` and
  `problems`; `ProblemDetails` gains `encodeAs()`; `TrustedProxyMiddleware`
  is new. Existing calls do not change.

## Upgrading from 5.x

6.0.0 gives each code its own final class, and the families follow who fixes
the failure ([ADR-009](docs/adr/ADR-009-one-class-per-failure.md)):

- `InvalidMessageException`, `InvalidUriException`, `StreamException`,
  `UploadedFileException` and `InvalidConfigurationException` become abstract
  bases; a `catch` of them, and of `\InvalidArgumentException` and
  `\RuntimeException`, keeps working. Their static factories are gone: the
  table above maps each code to its class and named constructor, such as
  `InvalidMessageException::headerName()` to
  `InvalidHeaderNameException::notAToken()` and
  `StreamException::operationFailed('read')` to
  `StreamOperationFailedException::readFailed()`.
- The grammar of a request (HTTP_1700–1704, 1720–1723) is `Protocol`, not
  `Validation`: `ProblemDetails` answers it with 400, not 422. What the
  calling code passed against PSR-7 (HTTP_1705–1712) and a stream or an
  upload used against its state (HTTP_1730–1733, 1740, 1741) is
  `Configuration`, answered with 500. `EmitterException` (HTTP_1750) moves from
  `Runtime` to `Configuration` and now extends `\InvalidArgumentException`.
- `InvalidCorsOriginException`, `InvalidTrustedProxyException` and
  `InvalidStreamModeException` keep the refused value in `$origin`, `$proxy`
  and `$mode`, no longer in the message; `EmitterException` keeps the place
  output started in `$outputFile` and `$outputLine`.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | HTTP 1700–1799 |

The ASVS level covers what the package itself does, not the application around
it. [SECURITY.md](SECURITY.md#asvs-50-requirement-map) gives each level 1 and
level 2 requirement one place: verified here, with the tests behind it, or left
to the application or its deployment, or not applicable.

## Compatibility

The 79 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

6.3.0 makes five exceptions, for security ([Upgrading from 6.2](#upgrading-from-62)
says more about the first four):

- `HttpClient` refuses a request whose method, target, header name or header
  value is out of the grammar of HTTP (`UnsendableRequestException`, 1780). 6.2
  sent it. Only a message of another PSR-7 package can be one: correct it where
  it is built.
- `HttpClient` refuses an answer in chunks that is cut short
  (`NetworkFailureException`, 1781), and one whose length, chunks or transfer
  coding have no single reading (`UnparsableResponseException`, 1782). 6.2
  returned what had arrived.
- `HttpClient` and the server options of `TlsConfiguration` refuse TLS 1.0 and
  1.1 and, over TLS 1.2, a suite outside `TlsConfiguration::RECOMMENDED_CIPHERS`.
  6.2 left both to PHP and the system. Name other suites in `cipherList` or
  `withCipherList()`; there is no way back to the old protocols.
- `TrustedProxyMiddleware` gives null as `client_address` where it cannot read
  the chain a proxy forwards, and takes X-Forwarded-Host, -Proto and -Port only
  from the place of the client's address, or as their only value.
- `TrailingSlashMiddleware` keeps the extra slashes at the start of a path that
  it rewrites, so the router answers 404. 6.2 removed them. If your clients send
  such paths, collapse the slashes in a middleware that runs before every other
  one.

They did not wait for 7.0, because until then a caller could take part of an
answer for the whole, and a connection could use a protocol that RFC 8996
deprecates ([ADR-013](docs/adr/ADR-013-http-client.md),
[ADR-012](docs/adr/ADR-012-trusted-proxies.md),
[ADR-002](docs/adr/ADR-002-router-integration.md)).

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`), which installs the versions that `devkit.php` pins and runs them with
the configs at the root of this repository. Install once the `kcode` release
that [ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then:

```bash
composer install          # runtime, from composer.lock
kcode init                # toolchain into .kcode/
composer check            # style, PHPStan (max), Psalm (1), complexity, tests, mutation
composer security         # composer audit (runtime and toolchain), secret scan, the fail-closed tests
composer perf-cachegrind  # instruction counts of the lanes http-message and http-dispatch (§13.4; needs Valgrind)
```

## Documentation

| Document | Topic |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-http-architecture.md) | architecture and behaviour |
| [ADR-001](docs/adr/ADR-001-psr-messages.md) | PSR-7/15/17, immutability |
| [ADR-002](docs/adr/ADR-002-router-integration.md) | router bridge, fail-closed middleware |
| [ADR-003](docs/adr/ADR-003-exception-families-and-code-block.md) | exception families, codes 1700–1799 |
| [ADR-004](docs/adr/ADR-004-toolchain-through-kcode.md) | quality gates |
| [ADR-005](docs/adr/ADR-005-message-validation.md) | message validation |
| [ADR-006](docs/adr/ADR-006-cors-policy.md) | CORS policy |
| [ADR-007](docs/adr/ADR-007-client-certificate-trust.md) | client-certificate trust |
| [ADR-008](docs/adr/ADR-008-problem-details.md) | problem details, the HTTP encoding of a failure |
| [ADR-009](docs/adr/ADR-009-one-class-per-failure.md) | one class per failure |
| [ADR-010](docs/adr/ADR-010-instruction-lanes.md) | instruction lanes for the request path |
| [ADR-011](docs/adr/ADR-011-routing-answers-as-http-says.md) | what the router handler answers: 404, 405, OPTIONS, HEAD |
| [ADR-012](docs/adr/ADR-012-trusted-proxies.md) | trusted proxies and forwarding headers |
| [ADR-013](docs/adr/ADR-013-http-client.md) | the HTTP client: transport, framing, TLS |
| [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md) | the gates of Specification 4.11.0, measured |
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [Quality report](docs/quality/QD-V433-COMPLIANCE.md) | Specification V4.3.3 gates and deviations |
| [Security policy](SECURITY.md) | reporting, threat model, ASVS requirement map, remediation times |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/http/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
