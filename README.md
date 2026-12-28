# KaririCode HTTP

[![CI](https://github.com/KaririCode-PHP/http/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/http/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/http)](https://packagist.org/packages/kariricode/http)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

PSR-7 messages, PSR-17 factories, PSR-15 dispatch and a PSR-18 client, with CORS, mTLS, trusted proxies and a handler backed by kariricode/router.

Every message validates what it holds, so a header value, method or reason
phrase cannot split the response on the wire. A SAPI emitter writes the
response, and the bridge to
[kariricode/router](https://github.com/KaririCode-PHP/router) runs each route's
middleware and handler.

## Contents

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

## Requirements

- PHP ^8.4
- [kariricode/exception](https://github.com/KaririCode-PHP/exception) ^2.1
- [kariricode/router](https://github.com/KaririCode-PHP/router) ^6.0
- [psr/clock](https://packagist.org/packages/psr/clock) ^1.0
- [psr/http-factory](https://packagist.org/packages/psr/http-factory) ^1.1
- [psr/http-message](https://packagist.org/packages/psr/http-message) ^2.0
- [psr/http-server-handler](https://packagist.org/packages/psr/http-server-handler)
  ^1.0
- [psr/http-server-middleware](https://packagist.org/packages/psr/http-server-middleware)
  ^1.0
- `ext-openssl`, suggested: certificate fingerprints are then computed from the
  PEM instead of taken from a header

## Installation

```bash
composer require kariricode/http
```

## Usage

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
  bound with `host:` or `scheme:` (kariricode/router 4.2) match.
- With the router's `TrailingSlashPolicy::Redirect`, a near miss answers 301
  (GET, HEAD) or 308 to the other spelling, query kept; a route set with
  `fallback()` answers what no route matches, with status 404.
- A route middleware name that does not resolve to a PSR-15 middleware throws
  (`HTTP_1766`) instead of being skipped, so `auth` cannot silently drop out.
- A handler may return a response, `null` (204), a string (HTML), an array or
  object (JSON) or another scalar (text).
- `TrailingSlashMiddleware` redirects `GET /users/` to `/users` with a
  host-free Location.
- What no route matches is answered as RFC 9457 problem details, like every
  other failure of the pipeline: 404, or 405 with Allow
  ([ADR-011](docs/adr/ADR-011-routing-answers-as-http-says.md)).
- An OPTIONS request for a path without an OPTIONS route is 204 with Allow;
  given the patch formats the application reads, the path that takes PATCH
  also gets Accept-Patch (RFC 5789 §3.1). A response to HEAD leaves without
  content, with the Content-Length GET would send.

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
wrappers and returns the answer as a PSR-7 response (PSR-18). The runnable
example uses the repository's existing loopback test server after
`composer install`; it requires no external service. In application code,
pass your service's URI instead of the fixture URL. For protected requests,
authorize the destination and require HTTPS in the calling application. The
client verifies the TLS peer and its hostname via PHP's HTTPS stream and
returns redirects without following them. The caller supplies the trust store
and independently authorizes any later request.

```php
use KaririCode\Http\Core\Client\HttpClient;
use KaririCode\Http\Core\Message\Request;
use KaririCode\Http\Tests\Support\LoopbackServer;

$server = LoopbackServer::start();
try {
    $client = new HttpClient(timeout: 5.0);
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

A 4xx or 5xx is a response, a redirect is returned and not followed, and the
body is read into memory. A request it cannot send is 1780, a network failure
1781 and an answer it cannot read 1782, all under `ClientException`
([ADR-013](docs/adr/ADR-013-http-client.md)).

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
  code; the `report` closure receives it first, so the application logs it.
  `correlate` gives the ID the response quotes as `correlationId`.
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
    ->withTrustedFingerprints(['3f:2a:…']);

$app->pipe(new ClientCertificateMiddleware($tls));
// handlers read $request->getAttribute('client_certificate')
```

The certificate is believed only from the web server's `SSL_CLIENT_*`
variables, or from `X-SSL-Client-*` headers when `REMOTE_ADDR` is a trusted
proxy; from anyone else those headers are removed. Verification must read
`SUCCESS`, and with pinning a certificate without a fingerprint is refused.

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
- Forwarded (RFC 7239) is read by default; `legacyHeaders: true` also reads
  X-Forwarded-For and the first value of X-Forwarded-Proto, -Host and -Port,
  which the edge proxy must overwrite, never append (OWASP ASVS 5.0 V4.1.3).
- From a peer you do not list, the fields are ignored and the client is the
  peer. A field out of the grammar, over 8 KiB or over 32 hops moves nothing.
- Pass the attribute to kariricode/rate-limiter's `keyOf`, and place the
  middleware in front of anything that reads the host or the scheme.

## Limits

- The exceptions carry no HTTP status: a failure's status comes from its category, as Specification ADR-001 sets and `ProblemDetails` encodes ([ADR-003](docs/adr/ADR-003-exception-families-and-code-block.md), [ADR-008](docs/adr/ADR-008-problem-details.md)).
- Messages are immutable but the body stream is shared between copies, as PSR-7 intends: reading one copy's body moves the others' position ([ADR-001](docs/adr/ADR-001-psr-messages.md)).
- There is no HTTP server here: the package gives PSR-7, PSR-15 and PSR-17 building blocks to the runtime that serves requests.
- `HttpClient` keeps the whole body in memory, speaks HTTP/1.0 and HTTP/1.1 only, does not follow redirects and has no proxy setting; a body sent without Content-Type goes out as application/x-www-form-urlencoded, PHP's default ([ADR-013](docs/adr/ADR-013-http-client.md)).
- A middleware name that does not resolve fails the request; it is never skipped, since it may be a security control ([ADR-002](docs/adr/ADR-002-router-integration.md)).

## Errors

Codes come from block 1700–1799, which `CODE-BLOCKS.md` of
`kariricode/exception` registers for kariricode/http under the prefix HTTP;
`$e->errorCode` is the `HttpCode` case and `getCode()` its integer. Each
failure is a final class whose private constructor fixes its code, and each
named constructor states one rule. Its family says who fixes it: the grammar
a request carries is `Protocol` (a 400 through `ProblemDetails`), what the
calling code passed or a setting is `Configuration`, a resource that failed is
`Runtime`. Messages name the rule and never repeat a value the client or the
configuration gave: that is typed data on the failure (`$headerName`, `$mode`,
`$origin`, `$proxy`, …). PSR-7 asks for `\InvalidArgumentException` and
`\RuntimeException`, so the six abstract bases extend those types and carry
the code through `CarriesErrorCode`; a `catch` of the 5.x names keeps working
([ADR-009](docs/adr/ADR-009-one-class-per-failure.md)).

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
| HTTP_1780 | `UnsendableRequestException` | `ClientException` | Configuration | `withoutHost()`, `unsupportedScheme()`, `unsupportedProtocolVersion()` |
| HTTP_1781 | `NetworkFailureException` | `ClientException` | Runtime | `unreachable()`, `noAnswer()`, `timedOut()`, `cutShort()` |
| HTTP_1782 | `UnparsableResponseException` | `ClientException` | Protocol | `withoutStatusLine()`, `malformedHeader()`, `rejected()` |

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

This revision retains the historical KaririCode Specification 4.8.1, ARFA 1.3
level 1 and ASVS 5.0 level 1 declarations (`composer.json`, `extra.kariricode`).
Specification §22 requires ASVS L2 for HTTP; the component-owned security
controls and fail-closed tests are tracked in [SECURITY.md](SECURITY.md), but
L2 admission remains pending independently verified evidence. The historical
quality record is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md);
records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | HTTP 1700–1799 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 71 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8.1 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Development

```bash
composer install
kcode init          # KaririCode Devkit 1.14.0: installs the pinned toolchain into .kcode/
composer check      # style, PHPStan (max), Psalm (1), complexity, tests, mutation
composer security   # composer audit (runtime and toolchain), secret scan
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
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [Quality report](docs/quality/QD-V433-COMPLIANCE.md) | Specification V4.3.3 gates and deviations |
| [Security policy](SECURITY.md) | reporting, threat model |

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
