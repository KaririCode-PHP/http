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
PHP objects become response bytes. Assets include HTTP message integrity,
client-certificate identities, trusted proxy metadata, outbound request data,
and diagnostic confidentiality. Actors are remote clients, application
handlers, configured reverse proxies, and configured upstream services.
The PHP SAPI and stream wrapper parse wire messages and provide transport
security; application policy authorizes destinations, routes and identities.
Only explicitly configured trusted peers cross a proxy trust boundary.

| Threat | Defence |
|---|---|
| Response splitting / header injection: CR or LF in a header value, method, request target or reason phrase starts a field or a response of its own | every value is checked when it enters a message: tokens for names and methods, the RFC 9110 field-value rule for values and reason phrases, one word for request targets (1700–1706, ADR-005) |
| A forged Host header changes the URI's authority (`good.example@evil.example`, `evil.example/x`) | `fromGlobals()` uses Host only when it is `host[:port]`; `Uri` refuses hosts with `@`, `/`, `?`, `#` or `:` (1722) |
| A client claims an origin through forwarding headers | `fromGlobals()` derives its scheme from server variables. The optional `TrustedProxyMiddleware` ignores forwarding headers unless the immediate peer is configured as trusted, validates their grammar and walks the chain from the trusted side |
| A client forges `X-SSL-Client-DN: CN=admin` and passes as authenticated | proxy headers count only from `TlsConfiguration::$trustedProxies` (by `REMOTE_ADDR`) and are removed for everyone else; verification must read `SUCCESS` (ADR-007) |
| Pinning bypass with a certificate that has no fingerprint | refused when fingerprints are pinned; fingerprints compare with `hash_equals()` and are computed from the PEM when ext-openssl is loaded |
| DN spoofing through escapes (`O=a\,CN=admin`) | `DistinguishedName` reads RFC 4514 escapes and quotes; an escaped separator stays in its value |
| Certificates that never expire through unreadable or relative dates (`now`, `+10 years`) | only the formats servers write are read; the validity period is checked against an injected clock |
| Credentialed CORS readable by any site | credentials with `*` are refused (1760); origins must be serialised origins (1761); listed policies send `Vary: Origin` on every response (ADR-006) |
| A route loses its guard when a middleware name does not resolve | `RouterRequestHandler` throws 1766 instead of skipping it (ADR-002) |
| Open redirect through the trailing-slash redirect (`//evil.example/`, `/%5Cevil.example/`, forged Host) | the Location is a path that starts with a single `/` and keeps a backslash percent-encoded; it never names a host. `TrailingSlashMiddleware` collapses the leading slashes; the router's redirect result does so up to router 6.0.2, and later releases give no redirect for a path that starts with `//` |
| A route bound to a host taken for access control | a host binding matches the Host the client sent (as `host[:port]` only): it separates applications, it does not authorize; guard such routes with authentication |
| An uploaded file path with NUL or an empty target | refused (1709); outside the CLI, `move_uploaded_file()` checks PHP received the file |
| A remote HTTPS endpoint cannot establish trust or presents a certificate for another name | the fresh PHP stream context uses peer and hostname verification; the client reports a failed connection instead of a response |
| Client data in logs | exception messages are fixed text; identifiers the application chose go through `quote()` (E-047) |

Out of scope, by design:

- Request body parsing beyond PHP's `$_POST`, size limits and rate limits:
  the web server and the application set them.
- HTML escaping of what a handler returns as a string: `CallableHandler`
  sends it as given.
- Selecting trusted reverse proxies: `TrustedProxyMiddleware` implements the
  configured policy, but the application restricts the immediate peers;
  its edge proxy must rewrite legacy origin headers as specified in ADR-012.
- Outbound destination authorization: the generic PSR-18 client is not an
  allowlist policy. Applications must authorize destinations before calling it
  and must not pass an untrusted URI directly. This component does not follow
  redirects, and accepts only HTTP and HTTPS.
- HTTP message framing before PHP receives the message, TLS protocol and
  cipher policy, HTTPS-only deployment, and certificate trust-store provisioning:
  these require web-server, proxy, PHP runtime and deployment assurance.
- Browser security headers, cookie attributes, CSRF, endpoint authentication,
  authorization and content-context policy: response and middleware contracts
  carry these decisions but the application or its security adapters enforce
  them. Do not infer application ASVS conformance from a PSR message object.
- TLS itself: the web server, proxy or PHP stream verifies the chain; this
  package reads the result.

## ASVS 5.0 requirement map

The current declaration is level 1 (`extra.kariricode.asvs`); the
Specification §22 requires level 2 for HTTP. This review identifies the
component-owned level 2 controls and their tests, independent of application
ASVS conformance. Each row separates what the package implements from what
stays with the application. The package stores no credentials and keeps no
sessions. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.1.1 canonical encoding | 2 | URI components preserve valid percent-encoded sequences and encode other characters for their component without repeated encoding | decode application data only according to the expected format and once, before validation | `UriValidationTest::charactersOutsideAComponentAreEncodedOnce`, `UriValidationTest::aParsedUriIsEncodedTheSameWay` |
| V1.2.1 encoding for HTTP header fields | 1 | header names, methods, request targets, values and reason phrases are checked when they enter a message; CR, LF and other bytes outside the RFC 9110 grammar are refused (1700–1706) | — | `MessageValidationTest`, `UriValidationTest` |
| V1.2.2 context-specific URI building | 1 | URI parts use the corresponding RFC 3986 grammar, and the HTTP client accepts only HTTP or HTTPS | authorize the target and supply values in their intended URI component | `UriValidationTest`, `HttpClientTest::refusesARequestItCannotSend` |
| V2.1.1, V2.2.1, V2.2.2 message validation | 1 | the public message constructors and immutable withers reject values outside the required field grammar, method, status and authority structure (ADR-005) | validate business data and relationships at the trusted application layer | `MessageValidationTest`, `UriValidationTest`, `ServerRequestFromServerTest` |
| V3.2.1 content in the right context | 1 | — | set a `Content-Type` that matches every body; `CallableHandler` sends a returned string as given | `CallableHandlerTest` |
| V3.4.2 CORS origin allowlist | 1 | `CorsConfiguration` takes serialised origins only (1761), refuses credentials with `*` (1760) and sends `Vary: Origin` with listed origins | list the origins | `CorsConfigurationTest`, `CorsMiddlewareTest` |
| V3.7.2 no open redirect | 2 | the trailing-slash redirects, of `TrailingSlashMiddleware` and of the router's `Redirect` policy, send a path that starts with a single `/`, with a backslash percent-encoded, never a host: the middleware collapses the leading slashes, and the router, after 6.0.2, does not redirect a path that starts with `//` | validate any redirect target of its own against an allowlist | `TrailingSlashMiddlewareTest`, `RouterRequestHandlerTest::aRedirectNeverNamesAnotherHost` |
| V4.1.3 intermediary headers | 2 | client-certificate headers count only from `TlsConfiguration::$trustedProxies` and are removed for everyone else; optional `TrustedProxyMiddleware` accepts origin metadata only from configured trusted peers and validates it | configure only trusted peers and require the edge proxy to overwrite legacy origin headers | `ClientCertificateMiddlewareTest`, `ServerRequestFromServerTest`, `TrustedProxyMiddlewareTest` |
| V5.3.2 trusted file paths | 1 | `UploadedFile::moveTo()` refuses an empty target or one with NUL (1709) and, outside the CLI, lets `move_uploaded_file()` confirm PHP received the file | build target paths itself, never from the client's file name | `UploadedFileTest`, `UploadedFileMovesTest` |
| V12.1.3 trusted mTLS certificates | 2 | a client certificate counts only when verification reads `SUCCESS`; pinned fingerprints compare with `hash_equals()`; validity is checked against an injected clock; RFC 4514 escapes keep a forged separator inside its value | configure TLS and the trusted CAs in the server or proxy | `ClientCertificateTest`, `DistinguishedNameTest`, `TlsConfigurationTest` |
| V12.3.2 server certificate validation | 2 | the HTTPS stream verifies peer trust and hostname; the client fails the request if the connection does not verify | provision the trusted CA store and require HTTPS for protected endpoints | `HttpClientTlsTest` (trusted certificate, unrelated trust store, hostname mismatch; real loopback TLS) |
| V15.3.2 explicit redirect behavior | 2 | PSR-18 client returns redirect responses without following their destinations | authorize any subsequent request separately | `HttpClientTest::returnsARedirectWithoutFollowingIt` |
| V15.3.4 trusted client address | 2 | the immediate peer must match a configured range; the forwarding chain is traversed from that side and malformed values are ignored | set trusted ingress, ensure forwarded fields are generated by that ingress and consume the returned client address attribute for application logging or rate limits | `TrustedProxyMiddlewareTest::theChainIsReadFromTheRightPastEveryTrustedProxy`, `TrustedProxyMiddlewareTest::aRequestFromAPeerThatIsNotTrustedKeepsItsUriAndItsPeer` |
| V15.3.7 parameter source separation | 2 | PSR-7 query, cookie, parsed-body and server parameters occupy separate fields and methods; the library does not merge them into a common input map | decide which source an application parameter comes from and reject ambiguous values as appropriate | `ServerRequestTest::withCookieParams`, `ServerRequestTest::withQueryParams`, `ServerRequestTest::withParsedBody` |
| V16.5.1 generic error messages | 2 | exception messages are fixed text; identifiers the application chose are quoted (E-047); `ProblemDetailsMiddleware` answers a fault of the server with a generic text, without its message or code, and quotes a correlation ID (ADR-008) | keep `ProblemDetails` debug off in production builds | `ExceptionCatalogueTest`, `ProblemDetailsTest::aFaultOfTheServerShowsNeitherItsMessageNorItsCode` |
| V16.5.2 secure transport failure | 2 | a failed connection, incomplete response or read timeout raises a network failure rather than manufacturing a successful response | decide whether to retry or degrade gracefully, without accepting the failed request as a successful operation | `HttpClientTest::reportsAnAnswerItCannotUse`, `HttpClientTest::reportsAReadPastTheTimeout`, `HttpClientTest::reportsAServerItCannotReachWithoutTheUrl` |
| V16.5.3 secure failure | 2 | required certificate checks refuse invalid evidence; an unresolved route middleware fails instead of being skipped; malformed client responses do not become successful results | put the required security middleware before protected actions and do not catch failures as authorization | `ClientCertificateMiddlewareTest`, `RouterRequestHandlerTest`, `HttpClientTest` |

## Boundary dispositions for other transport-related requirements

| ASVS requirement | Disposition |
|---|---|
| V4.1.1 content type and V3.4.1, V3.4.3–V3.4.6 browser headers | Application policy; the PSR-7 message and emitter carry application-provided headers, not a universal response policy. |
| V4.1.2 HTTP-to-HTTPS redirects | Deployment policy; this component does not implement automatic scheme-changing redirects. |
| V4.2.1 wire framing | PHP SAPI and HTTP stream-wrapper responsibility. The client checks its parsed response for incomplete bodies and invalid fields (`HttpClientTest`) without claiming validation of the deployment's raw inbound parser. |
| V12.1.1–V12.1.2 protocol and cipher policy; V12.2.1–V12.2.2 and V12.3.1, V12.3.3–V12.3.4 encryption policy and trust stores | Runtime and deployment policy; the client supplies no insecure fallback and the application chooses HTTPS and trusted CAs. |
| V13.4.4 TRACE method | Deployment and application routing policy; the generic message contracts preserve HTTP methods. Disable TRACE in production routing and web-server configuration. |
| V14.2.1 protection of sensitive URLs | Application request construction policy; the HTTP client does not choose which data is sent. Do not place credentials in the URL. |
| V15.1.2 dependency inventory | Component-owned; governed CycloneDX SBOM, dependency locks and dependency audits; independent receipt required for the actual revision. |
| V3.3.* cookies; V3.5.* request forgery; V14.3.2 anti-caching | Application/session policy; there is no session or storage layer in this library. |

No application-level requirement is asserted merely because the message
objects can represent the required headers or status codes.

## Fail-closed evidence

The dedicated negative controls are grouped under `fail-closed` and run using
`kcode test --group=fail-closed`. This is a test selection, not a substitute
for the complete suite or the six independently required security checks
(§24.2). The ASVS L2 review requires verified test evidence and a complete
security-gate verdict; the declaration remains at L1 until reviewed.

## Supply chain

The runtime dependency on `kariricode/exception` provides the governed error
family; `kariricode/router` provides route integration; PSR interfaces provide
clock, HTTP message, factory, client, server-handler and middleware contracts.
The committed `composer.lock` and `devkit.lock` fix runtime and engineering
dependencies. `composer security` validates the manifest, audits both locks
and checks the secret scanner. `kcode sbom sbom.cdx.json` emits CycloneDX
from the committed dependency inventory. Releases require a signed tag on the
verified revision (§32.2).

## Remediation

Reports receive private triage as described above. Dependency and component
findings are handled under the owner-approved vulnerability process; verify
the affected scope and applicable remediation targets before release.
