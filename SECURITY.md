# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 6.x | yes |
| < 6.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/http/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Threat model

The package sits on the boundary where client bytes become PHP objects and
PHP objects become response bytes.

| Threat | Defence |
|---|---|
| Response splitting / header injection: CR or LF in a header value, method, request target or reason phrase starts a field or a response of its own | every value is checked when it enters a message: tokens for names and methods, the RFC 9110 field-value rule for values and reason phrases, one word for request targets (1700–1706, ADR-005) |
| A forged Host header changes the URI's authority (`good.example@evil.example`, `evil.example/x`) | `fromGlobals()` uses Host only when it is `host[:port]`; `Uri` refuses hosts with `@`, `/`, `?`, `#` or `:` (1722) |
| A client claims HTTPS with `X-Forwarded-Proto` | the scheme comes from `HTTPS` or `REQUEST_SCHEME` only |
| A client forges `X-SSL-Client-DN: CN=admin` and passes as authenticated | proxy headers count only from `TlsConfiguration::$trustedProxies` (by `REMOTE_ADDR`) and are removed for everyone else; verification must read `SUCCESS` (ADR-007) |
| Pinning bypass with a certificate that has no fingerprint | refused when fingerprints are pinned; fingerprints compare with `hash_equals()` and are computed from the PEM when ext-openssl is loaded |
| DN spoofing through escapes (`O=a\,CN=admin`) | `DistinguishedName` reads RFC 4514 escapes and quotes; an escaped separator stays in its value |
| Certificates that never expire through unreadable or relative dates (`now`, `+10 years`) | only the formats servers write are read; the validity period is checked against an injected clock |
| Credentialed CORS readable by any site | credentials with `*` are refused (1760); origins must be serialised origins (1761); listed policies send `Vary: Origin` on every response (ADR-006) |
| A route loses its guard when a middleware name does not resolve | `RouterRequestHandler` throws 1766 instead of skipping it (ADR-002) |
| Open redirect through the trailing-slash redirect (`//evil.example/`, `/%5Cevil.example/`, forged Host) | the Location is a path that starts with a single `/` and keeps a backslash percent-encoded; it never names a host. `TrailingSlashMiddleware` collapses the leading slashes; the router's redirect result does so up to router 6.0.2, and later releases give no redirect for a path that starts with `//` |
| A route bound to a host taken for access control | a host binding matches the Host the client sent (as `host[:port]` only): it separates applications, it does not authorize; guard such routes with authentication |
| An uploaded file path with NUL or an empty target | refused (1709); outside the CLI, `move_uploaded_file()` checks PHP received the file |
| Client data in logs | exception messages are fixed text; identifiers the application chose go through `quote()` (E-047) |

Out of scope, by design:

- Request body parsing beyond PHP's `$_POST`, size limits and rate limits:
  the web server and the application set them.
- HTML escaping of what a handler returns as a string: `CallableHandler`
  sends it as given.
- Trusting proxies for client addresses or schemes (`X-Forwarded-For`,
  `Forwarded`): an application that needs it decides which proxies to trust.
- TLS itself: the web server, proxy or PHP stream verifies the chain; this
  package reads the result.

## ASVS 5.0 requirement map

The target is level 1 (`extra.kariricode.asvs`). ASVS verifies
applications, so each row names what the package does toward a requirement
and what stays with the application; rows at level 2 are controls the
package has anyway. The package stores no credentials and keeps no
sessions. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.2.1 encoding for HTTP header fields | 1 | header names, methods, request targets, values and reason phrases are checked when they enter a message; CR, LF and other bytes outside the RFC 9110 grammar are refused (1700–1706) | — | `MessageValidationTest`, `UriValidationTest` |
| V3.2.1 content in the right context | 1 | — | set a `Content-Type` that matches every body; `CallableHandler` sends a returned string as given | `CallableHandlerTest` |
| V3.4.2 CORS origin allowlist | 1 | `CorsConfiguration` takes serialised origins only (1761), refuses credentials with `*` (1760) and sends `Vary: Origin` with listed origins | list the origins | `CorsConfigurationTest`, `CorsMiddlewareTest` |
| V3.7.2 no open redirect | 2 | the trailing-slash redirects, of `TrailingSlashMiddleware` and of the router's `Redirect` policy, send a path that starts with a single `/`, with a backslash percent-encoded, never a host: the middleware collapses the leading slashes, and the router, after 6.0.2, does not redirect a path that starts with `//` | validate any redirect target of its own against an allowlist | `TrailingSlashMiddlewareTest`, `RouterRequestHandlerTest::aRedirectNeverNamesAnotherHost` |
| V4.1.3 intermediary headers | 2 | client-certificate headers count only from `TlsConfiguration::$trustedProxies` and are removed for everyone else; the scheme never comes from `X-Forwarded-Proto` | decide which proxies to trust for addresses (`X-Forwarded-For`, `Forwarded`) | `ClientCertificateMiddlewareTest`, `ServerRequestFromServerTest` |
| V5.3.2 trusted file paths | 1 | `UploadedFile::moveTo()` refuses an empty target or one with NUL (1709) and, outside the CLI, lets `move_uploaded_file()` confirm PHP received the file | build target paths itself, never from the client's file name | `UploadedFileTest`, `UploadedFileMovesTest` |
| V12.1.3 trusted mTLS certificates | 2 | a client certificate counts only when verification reads `SUCCESS`; pinned fingerprints compare with `hash_equals()`; validity is checked against an injected clock; RFC 4514 escapes keep a forged separator inside its value | configure TLS and the trusted CAs in the server or proxy | `ClientCertificateTest`, `DistinguishedNameTest`, `TlsConfigurationTest` |
| V16.5.1 generic error messages | 2 | exception messages are fixed text; identifiers the application chose are quoted (E-047); `ProblemDetailsMiddleware` answers a fault of the server with a generic text, without its message or code, and quotes a correlation ID (ADR-008) | keep `ProblemDetails` debug off in production builds | `ExceptionCatalogueTest`, `ProblemDetailsTest::aFaultOfTheServerShowsNeitherItsMessageNorItsCode` |
