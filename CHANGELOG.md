# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Fixed

- `ServerRequest::fromGlobals()` takes the `SERVER_NAME` when the `Host` field has a
  broken percent-escape, such as `a%zz.com`, as it does for any other malformed one.
  It threw before the first middleware ran, which the client saw as a 500.
- `HttpClient` sends a `+` in the user or the password of a URI as it is; PHP sent a
  space.
- `HttpClient` sends the target of `withRequestTarget()` when that is a path with its
  query. It ignored it. Any other form, such as the `*` of `OPTIONS *`, which went out
  as `/`, is refused before a connection is opened (1780).
- `SapiEmitter` adds every `Set-Cookie` of the response. The first one replaced
  the cookies that PHP had set before, so a response with a cookie of its own
  lost the `PHPSESSID` of `session_start()`, and the user the session, or a cookie
  of `setcookie()`. Other fields still replace what PHP set.

### Changed

- **Breaking:** `UnparsableResponseException` (1782) is a `Runtime` failure and no
  longer a `Protocol` one. The server that `HttpClient` called broke the protocol, not
  the client of your application, but `ProblemDetails` answered that one with 400, no
  error was logged and a queue did not run the job again. Code that catches `Protocol`
  for it catches `ClientException` or the class itself.
- **Breaking:** `TrustedProxyMiddleware` takes `ForwardingFields::Forwarded`, the
  default, or `ForwardingFields::XForwarded` in place of the flags `legacyHeaders` and
  `forwarded`, and reads only the family of fields it names.
- **Breaking:** `TlsConfiguration` refuses a pin that is not a SHA-256 digest (1769,
  `InvalidFingerprintException`), and the fingerprint of a client certificate is
  computed from the certificate, never read from a header. With pins, the proxy
  forwards `X-SSL-Client-Cert`.
- `NetworkRange`, and with it the trusted proxies, holds the IPv4-mapped IPv6 form of
  the addresses of an IPv4 range: `::ffff:10.0.0.5` is in `10.0.0.0/8`.

### Documentation

- The README, under *Compatibility*, ADR-002, ADR-012 and ADR-013 name what 6.3.0 refuses
  and 6.2 accepted, in the client, in TLS, behind a proxy and in a path with extra slashes, as
  exceptions to the compatibility promise.

## [6.3.0] — 2026-12-28

Read these before you update:

- `HttpClient` and the TLS server options of
  `TlsConfiguration::toStreamContextOptions()` speak TLS 1.2 or later, over 1.2
  with the suites RFC 9325 recommends. A server that has none of them, such as
  one with static RSA or DHE only, is now a failed connection (1781): name its
  suites in `cipherList`, or pass null for PHP's list. A TLS server built from
  those options, as kariricode/websocket does, now refuses a client that has
  none of them: name its suites with `withCipherList()`, or pass
  `OPENSSL_DEFAULT_STREAM_CIPHERS` for PHP's list. There is no way back to
  TLS 1.0 and 1.1 (ADR-013, amendments).
- The `client_address` attribute of `TrustedProxyMiddleware` is null where the
  chain a trusted proxy forwards cannot be read. Give null no access, and count
  those requests together in a rate limit (ADR-012, amendment). If a middleware
  of yours removes Forwarded, pass `forwarded: false` instead.
- X-Forwarded-Host, -Proto and -Port are read in the same place from the right
  as the client's address, or as their only value. Check that each proxy either
  overwrites them or adds to them as it adds to X-Forwarded-For; otherwise the
  scheme or the host of the URI can change with this update.
- `HttpClient` fails where it used to return a body that was cut or could be
  read in two ways (1781, 1782), and refuses the malformed request of another
  PSR-7 package (1780).
- `kariricode/exception` ^3.0 is required, and with it kariricode/router 6.0.3 or
  later (see *Changed*).

### Security

- `TrustedProxyMiddleware` reads a forwarded field from its end, where the
  proxies write, so what a client sent before their entries names nobody else.
  An entry it cannot read, or a Forwarded or X-Forwarded-For with a character no
  field may hold, is an unknown client, never a proxy.
- X-Forwarded-Host, -Proto and -Port give the value in the same place from the
  right as the client's address, or their only value.
- `HttpClient` refuses a request whose method, target, header name or header
  value is out of the grammar of HTTP, before it connects (1780). The messages
  of this package never hold one; those of another package can (ADR-013,
  amendment).
- `HttpClient` reads an answer to the end its header fields frame, and no
  further. A chunked body cut before its last chunk is a network failure (1781);
  a malformed chunk, two different lengths, a length that is not a decimal
  number and a transfer coding other than chunked are an unparsable response
  (1782). The response no longer carries the Transfer-Encoding, or the
  Content-Length that chunks replaced (ADR-013, amendment).
- `HttpClient` drops a Transfer-Encoding the caller wrote, as it does with a
  Content-Length, so a request never has two framings.
- `HttpClient` and the TLS server options refuse TLS 1.0 and 1.1, which PHP
  accepts where the security level of the system allows them, and no longer
  offer suites with static RSA, CBC or SHA-1 over TLS 1.2.
- `TrailingSlashMiddleware` keeps the extra leading slashes of a path it
  rewrites (`redirect: false`, or a method other than GET and HEAD):
  `//admin/` continues as `//admin`, not as `/admin`, so a middleware in front
  of it that decides by the path sees the same path. A redirect still collapses
  them. kariricode/router follows the same rule from 6.0.3 on, the earliest
  release that Composer installs with this one (ADR-002, amendment).

### Added

- `HttpClient` takes `maxResponseBytes`, the most bytes of a body to keep
  (`ResponseTooLargeException`, 1783; `InvalidResponseLimitException`, 1768,
  for a limit below one byte). Without it there is no limit, as before
  (ADR-013, amendment).
- `HttpClient` takes `cipherList`, the TLS 1.2 suites it offers.
- `TlsConfiguration::RECOMMENDED_CIPHERS`, the TLS 1.2 suites with forward
  secrecy and authenticated encryption that RFC 9325 recommends, and those
  with ChaCha20-Poly1305.
- `TrustedProxyMiddleware` takes `forwarded: false`, for proxies that write
  X-Forwarded-* only and pass a client's Forwarded through, as nginx is usually
  set up to: use `legacyHeaders: true, forwarded: false` (ADR-012, amendment).

### Fixed

- `HttpClient` returns the final answer of a server that sends several interim
  ones, such as 100 and then 103; the second one came back as the response.
- A deprecation raised while `HttpClient` reads a complete answer no longer
  turns it into a network failure.
- The `cause` of a failed connection keeps every reason PHP gave, such as a
  certificate that does not verify, and not only the last one.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
- The package declares OWASP ASVS 5.0 level 2 (`extra.kariricode.asvs`); it
  declared level 1. SECURITY.md gives each requirement of levels 1 and 2 one
  place: verified here, with the tests that prove it, left to the application
  or the deployment, or not applicable.
- SECURITY.md also names the residual risk of each control, what the package
  connects to, what its work costs, and the times to remediate a vulnerability.
- The README, ADR-007 and ADR-012 name each header a trusted proxy must set or
  remove, and ask it to drop field names with an underscore, which PHP reads as
  the same field. They say that a pin is a SHA-256 fingerprint: the one nginx
  writes is SHA-1.
- The README says to list the IPv4-mapped IPv6 range too when the server or a
  proxy reports addresses such as `::ffff:10.0.0.5`.
- The README, SPEC-001 and `ProblemDetailsMiddleware` say that without its
  `report` closure nothing records a fault of the server. SECURITY.md says to
  pipe a middleware that adds response headers before it, or its answers leave
  without them.
- The archive composer installs leaves out `composer.lock` and `devkit.lock`,
  which only the development of the package reads.
- Tests that inject hostile input and expect a refusal run alone with
  `kcode test --group=fail-closed`, and `composer security` runs them.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101). *Limits* also says which bodies
  the package does not parse and which two answers are not problem details, and
  *Requirements* names `allow_url_fopen`, which `HttpClient` needs.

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

[Unreleased]: https://github.com/KaririCode-PHP/http/compare/v6.3.0...HEAD
[6.3.0]: https://github.com/KaririCode-PHP/http/compare/v6.2.0...v6.3.0
[5.0.0]: https://github.com/KaririCode-PHP/http/compare/v4.2.0...v5.0.0
[4.2.0]: https://github.com/KaririCode-PHP/http/compare/v4.1.0...v4.2.0
[4.1.0]: https://github.com/KaririCode-PHP/http/compare/v4.0.0...v4.1.0
[6.2.0]: https://github.com/KaririCode-PHP/http/compare/v6.1.1...v6.2.0
[6.1.1]: https://github.com/KaririCode-PHP/http/compare/v6.1.0...v6.1.1
[6.1.0]: https://github.com/KaririCode-PHP/http/compare/v6.0.1...v6.1.0
[6.0.1]: https://github.com/KaririCode-PHP/http/compare/v6.0.0...v6.0.1
[6.0.0]: https://github.com/KaririCode-PHP/http/compare/v4.0.0...v6.0.0
[4.0.0]: https://github.com/KaririCode-PHP/http/releases/tag/v4.0.0
