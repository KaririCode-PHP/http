# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Security

- `TrailingSlashMiddleware` keeps the extra leading slashes of a path it
  rewrites (`redirect: false`, or a method other than GET and HEAD):
  `//admin/` continues as `//admin`. It used to continue as `/admin`, so a
  middleware in front of it that decides by the path could be bypassed with
  the other spelling. A redirect still collapses them (ADR-002, amendment).
  Up to 6.0.2, kariricode/router itself matches `//admin` as `/admin`; the
  bypass is closed only with the router release that follows it.

### Changed

- Name the HTTP trust boundaries and residual deployment obligations in
  the security record, map the existing trusted-proxy and fail-secure
  controls, and select the existing negative tests for the DevKit
  fail-closed suite. Verify HTTPS peer trust and hostname using disposable
  local TLS certificates and the real PSR-18 transport, with no external
  service. ASVS L2 and G6 remain pending independently verified evidence.


- Adopt the signed, admitted DevKit 1.14.0 with first-party E-099
  cognitive complexity checks and unchanged analysis scope and ceilings.
  Remove the abandoned engineering dependency without runtime changes.
- Extract two conformance-test predicates to meet the existing cognitive
  ceiling without changing assertions or coverage.
- Make the runnable HTTP client example independent of external DNS and
  services by using the existing real loopback fixture.
- Recalibrate the unchanged instruction workload from main
  `e03b6a41dec6175c3c95ea3fbf73c0368faed357`, with the historical PHP
  8.4.28 and Valgrind 3.24.0. Same-path main and migration measurements
  agree exactly: message OPcache/JIT 196,498,580/146,148,471 and
  dispatch OPcache/JIT 72,899,235/56,623,355. The historical OPcache
  measurements exceeded the existing 1% budget on main itself; the
  workload and tolerance are unchanged.
- SECURITY.md describes the redirect of the router with and without the
  collapse of leading slashes, and the suite passes with both.

## [6.2.0] — 2026-12-21

### Added

- `HttpClient`, a PSR-18 client over PHP's http and https stream wrappers:
  4xx and 5xx come back as responses, redirects are not followed, interim
  answers are skipped and a body shorter than its Content-Length is a
  network failure (SPEC-001 §16, ADR-013).
- `ClientException` and its failures: `UnsendableRequestException` (1780),
  `NetworkFailureException` (1781) and `UnparsableResponseException` (1782);
  `InvalidTimeoutException` (1767) for a timeout that is not positive.
- `psr/http-client` ^1.0 is required and `psr/http-client-implementation`
  provided.

## [6.1.1] — 2026-12-20

### Changed

- SECURITY.md: private vulnerability reports go to security@kariricode.org,
  and a "Policy boundaries" section states what the policy covers.
  Documentation only; no runtime changes.

## [6.1.0] — 2026-12-18

Routing answers as HTTP says, and the client a trusted proxy forwards
(ADR-011, ADR-012).

### Changed

- `RouterRequestHandler` answers 404 and 405 as RFC 9457 problem details,
  with the `detail` and `code` of the router's failure (`RO_5010`,
  `RO_5011`), like every other failure of the pipeline; the bodies were
  `{"error", "status"}` in `application/json`.
- The Allow of a 405 lists OPTIONS, which the handler now answers.

### Added

- `RouterRequestHandler` answers an OPTIONS request for a path without an
  OPTIONS route with 204 and Allow, and with Accept-Patch when the path takes
  PATCH and `acceptPatch` names the patch formats (RFC 9110 §9.3.7, RFC 5789
  §3.1). An Accept-Patch entry that is not field content is HTTP_1701.
- A response to HEAD leaves `RouterRequestHandler` without content, with the
  Content-Length GET would send when the size is known (RFC 9110 §8.6,
  §9.3.2).
- `ProblemDetails::encodeAs()`: the body and headers of `encode()` with a
  status the caller chooses.
- `TrustedProxyMiddleware`: the client's address (`client_address`), and the
  scheme, host and port from Forwarded (RFC 7239) or, opt-in, from
  X-Forwarded-*, read from the right and only from a trusted peer.

## [6.0.1] — 2026-12-18

### Changed

- Requires kariricode/router ^6.0, the release of the router that follows
  KaririCode Specification 4.8.1. The package reads only `Router`, `RouteRegistry`, `RouteEntry`, `MatchResult`, `MatchContext`, `TrailingSlashPolicy`, the normalizer contract and the two failures `RouterRequestHandler` answers with 404 and 405, `RouteNotFoundException` and `MethodNotAllowedException` with its `$allowedMethods`, which 6.0 keeps as
  they were, so its behaviour does not change; the lock moves to
  kariricode/router 6.0.0 and kariricode/exception 2.2.1.

## [6.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: one final class per
failure, one named constructor per rule, a family that says who fixes the
failure, and instruction lanes for the request path (ADR-009, ADR-010).

### Changed

- **Breaking:** each `HttpCode` case has its own final class, whose private
  constructor fixes the code: 34 classes and 38 named constructors, such as
  `InvalidHeaderNameException::notAToken()` and
  `StreamOperationFailedException::readFailed()`. `InvalidMessageException`,
  `InvalidUriException`, `StreamException`, `UploadedFileException` and
  `InvalidConfigurationException` become abstract bases that keep the SPL
  types PSR-7 asks for, so a `catch` of them keeps working; their static
  factories are gone, and the README maps each code to its class.
- **Breaking:** the grammar a request carries (HTTP_1700–1704, 1720–1723) is
  `Protocol`, not `Validation`, so `ProblemDetails` answers it with 400, not
  422. What the calling code passed against PSR-7 (HTTP_1705–1712), a stream
  or an upload used against its state (HTTP_1730–1733, 1740, 1741) and output
  sent before the emitter (HTTP_1750) are `Configuration`. `EmitterException`
  now extends kariricode/exception's `ConfigurationException`.
- **Breaking:** a refused CORS origin, trusted proxy or file mode is typed data
  (`$origin`, `$proxy`, `$mode`), no longer text of the message (E-047);
  `EmitterException` keeps where output started in `$outputFile` and
  `$outputLine`.
- The inline override of `src/` names the tool limitation it works around
  (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8); `ExceptionShapeTest`,
  `TestNamesTest` and `NamedConstructorsTest` check §8.4, §19.8 and the code,
  family, message and data of every named constructor.

### Added

- The lanes `http-message` and `http-dispatch` (`composer perf-cachegrind`,
  §13.4, E-078) with their instruction baseline.
- Devkit 1.9.0 in CI, pinned by its SHA-256.

## [5.0.0] — 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Http\Emitter\` | `KaririCode\Http\Core\Emitter\` |
  | `KaririCode\Http\Factory\` | `KaririCode\Http\Core\Factory\` |
  | `KaririCode\Http\Handler\` | `KaririCode\Http\Core\Handler\` |
  | `KaririCode\Http\Message\` | `KaririCode\Http\Core\Message\` |
  | `KaririCode\Http\Middleware\` | `KaririCode\Http\Core\Middleware\` |
  | `KaririCode\Http\Problem\` | `KaririCode\Http\Core\Problem\` |
  | `KaririCode\Http\Security\` | `KaririCode\Http\Core\Security\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 37 calls.
- Requires kariricode/router ^5.0, which moved its folders the same way.
- **Breaking for implementations:** a `Router` given to
  `RouterRequestHandler` keeps the parameter names of the
  kariricode/router interface: the handler calls `Router::match()` with
  named arguments (§30), and PHP binds a named argument by the name the
  implementation gives.
- The lock moves to kariricode/contract 2.16.1, kariricode/exception
  2.1.12 and kariricode/router 5.0.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.2.0] — 2026-12-12

### Added

- `Middleware\ProblemDetailsMiddleware`, the error boundary of a PSR-15
  pipeline: any Throwable from the layers inside is classified by
  kariricode/exception's `Failure::of()` and answered as RFC 9457; faults of
  the server go to a report closure and never show their message or code
  (ADR-008, KaririCode Specification ADR-001).
- `Problem\ProblemDetails`, which encodes a `Failure` with the status of
  its category, `code`, `errors` with JSON Pointers, `correlationId`,
  `Retry-After` for 429 and 503 and a configured `WWW-Authenticate` for
  401.

### Changed

- Requires kariricode/exception `^2.1` (and through it kariricode/contract
  `^2.14.1`).

## [4.1.0] — 2026-12-07

### Changed

- `RouterRequestHandler` follows kariricode/router 4.2, now required
  (`^4.2`): the request URI's host and scheme reach `match()` as a
  `MatchContext`, so routes bound with `host:` or `scheme:` match. Through
  this handler they never matched before, because the router fails closed
  without a context (router ADR-005).

### Added

- A redirect result of the router's `TrailingSlashPolicy::Redirect` answers
  301 for GET and HEAD and 308 for other methods, which keeps the method and
  the body, with the query string kept and no middleware or handler run
  (RFC 9110 §15.4.2 and §15.4.9). The router builds the target from the
  request path with its leading slashes collapsed, and the URI keeps a
  backslash percent-encoded, so the Location never names another host.
- A fallback result (`RouteRegistry::fallback()`) runs the fallback route
  with its middleware and answers 404.

## [4.0.0] — 2026-11-27

First published release, under the package name kariricode/http (the
repository was a placeholder named http-handler). The code is the reviewed
4.0 (kariricode-http-v4.0, 2026-03-03), brought to KaririCode Spec V4.3.3
before publication; the fixes below were found on the way.

### Security

- **Header and response splitting.** Header names and values, methods,
  request targets and reason phrases were stored as given, so
  `withHeader('Location', "/x\r\nSet-Cookie: admin=1")` reached the client as
  two headers. They are now checked against RFC 9110 and RFC 9112 when they
  enter a message (1700–1706, ADR-005).
- **Host header injection.** `ServerRequest::fromGlobals()` copied `HTTP_HOST`
  into the URI, so `good.example@evil.example` or `evil.example/x` changed the
  authority. Host now counts only when it is `host[:port]`, and `Uri` refuses
  hosts that could move the authority (1722).
- **Client-certificate spoofing.** `ClientCertificateMiddleware` read the
  `X-SSL-Client-*` headers from every client, treated a missing
  `X-SSL-Client-Verify` as success and let a certificate without fingerprint
  pass fingerprint pinning. Headers now count only from configured trusted
  proxies and are removed for everyone else, verification must read
  `SUCCESS`, and pinning refuses a missing fingerprint (ADR-007).
- **DN spoofing.** `commonName()` read the subject with a regular
  expression, so `O=a\,CN=admin` gave `admin`. DNs are now parsed with RFC
  4514 escapes and quotes.
- **Certificates that never expired.** Dates went through
  `new \DateTimeImmutable()`, which accepts `now` and `+10 years`, and
  unreadable dates became 1970. Only the formats servers write are read now;
  unknown dates stay unknown, and the validity period is checked against an
  injected PSR-20 clock.
- **Credentialed CORS for every origin.** `allowedOrigins: ['*']` with
  credentials echoed any Origin with `Access-Control-Allow-Credentials:
  true`. That configuration is now refused (1760), origins must be
  serialised origins (1761), and listed policies send `Vary: Origin` on every
  response (ADR-006).
- **Fail-open route middleware.** `RouterRequestHandler` skipped a
  middleware name that did not resolve, so a typo removed `auth` from a
  route. It now throws 1766 (ADR-002).
- **Host reflected in redirects.** `TrailingSlashMiddleware` redirected to
  the full request URI, whose host comes from the Host header. The Location
  is now a path, with leading slashes collapsed so `//evil.example/` cannot
  become protocol-relative.
- `UploadedFile::moveTo()` used `rename()` under the built-in web server
  (`cli-server`), skipping `move_uploaded_file()`'s check; it now renames
  only under the CLI, and refuses empty or NUL target paths (1709).

### Fixed

- `Stream` decided readable and writable from a fixed table of modes, so
  modes PHP accepts outside it (`rb+`, `re`, `wbe`) were neither. Abilities
  now follow PHP's own reading of the mode: the first letter, plus `+`.
- `Stream::read(0)` threw PHP's `ValueError` and negative lengths reached
  `fread()`; `read(0)` returns `""` and a negative length throws 1734.
- A failed read or write let PHP's warning escape before the exception; it
  is now only the exception.
- `UploadedFile` copied a stream without checking short writes; a full disk
  produced a truncated file and no error.
- `ServerRequest` accepted any value as uploaded files or parsed body.
- `HttpFactory::createStreamFromFile()` opened `rw` read-only without a word,
  reported an invalid mode as a file it could not open, and failed with a
  `ValueError` on empty or NUL file names. It now throws 1712
  (`\InvalidArgumentException`, as PSR-17 asks) for a mode PHP would misread
  and 1735 when the file cannot be opened.
- `Uri` did not encode user info, and its withers rebuilt the whole string
  and parsed it again, so one component could change another:
  `withHost('evil.example/x')` moved part of the host into the path. Withers
  now replace one checked component.
- ADR-002 and the README described a PSR-11 container the code never used.
- `StatusCode::phrases()` memoised its table in a static variable; the enum
  is now backed by the code (errata E-003) and keeps no state.
- README examples used classes and arguments that did not exist
  (`Security\CorsConfiguration`, a container argument to
  `MiddlewareDispatcher`, a normalizer argument to `RouterRequestHandler`).

### Changed

- **Breaking.** `HttpException` and `InvalidHeaderException`, which nothing
  threw, are replaced by six final classes in kariricode/contract families
  with codes 1700–1799 under the prefix HTTP (ADR-003).
- **Breaking.** `StatusCode` is a backed enum; `PayloadTooLarge` and
  `UnprocessableEntity` are `ContentTooLarge` and `UnprocessableContent`,
  with the RFC 9110 phrases; 208 and 226 were added.
- **Breaking.** `ClientCertificate` dates are nullable, and `isExpired()`,
  `isNotYetValid()` and `isWithinValidityPeriod()` take the current time.
  `ClientCertificateMiddleware` takes an optional PSR-20 clock.
- **Breaking.** `RouterRequestHandler` takes a `Closure` resolver for route
  handlers and middleware names.
- `TlsConfiguration` gained `trustedProxies`, `withTrustedProxies()` and
  `isTrustedProxy()`, validates the verify depth (1765) and captures the
  peer certificate whenever it verifies peers (the optional mode left it
  out, so PHP servers saw no certificate there).
- `SystemClock` reads the time in UTC.
- Host is placed first among the headers (RFC 9112 §3.2).

### Added

- `ServerRequest::fromServer()` builds a request from a `$_SERVER`-shaped
  array; `UploadedFile::treeFromGlobals()` reads `$_FILES`, including
  multiple and nested uploads.
- `NetworkRange` and `DistinguishedName` value objects.
- Spec V4.3.3 toolchain through KaririCode Devkit, CI, conformance and
  registry tests, SBOM, ADR-001 to ADR-007, SPEC-001, the quality report and
  the security policy.

[Unreleased]: https://github.com/KaririCode-PHP/http/compare/v6.2.0...HEAD
[6.2.0]: https://github.com/KaririCode-PHP/http/compare/v6.1.1...v6.2.0
[6.1.1]: https://github.com/KaririCode-PHP/http/compare/v6.1.0...v6.1.1
[6.1.0]: https://github.com/KaririCode-PHP/http/compare/v6.0.1...v6.1.0
[6.0.1]: https://github.com/KaririCode-PHP/http/compare/v6.0.0...v6.0.1
[6.0.0]: https://github.com/KaririCode-PHP/http/compare/v4.0.0...v6.0.0
[4.0.0]: https://github.com/KaririCode-PHP/http/releases/tag/v4.0.0
