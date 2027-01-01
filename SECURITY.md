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
issue. Include the affected version, the expected and the observed behaviour,
and a minimal reproduction with synthetic data.

## Threat model

The package sits on the boundary where client bytes become PHP objects and
PHP objects become response bytes. Assets include HTTP message integrity,
client-certificate identities, trusted proxy metadata, outbound request data,
and diagnostic confidentiality. Actors are remote clients, application
handlers, configured reverse proxies, and configured upstream services.
The PHP SAPI and stream wrapper parse wire messages and provide transport
security; application policy authorizes destinations, routes and identities.
Only explicitly configured trusted peers cross a proxy trust boundary.

The threats are hypotheses drawn from these boundaries, not confirmed exploits.

| Threat | Control | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Response splitting and header injection: CR or LF in a header value, method, request target or reason phrase starts a field or a response of its own | every value is checked when it enters a message: tokens for names and methods, the RFC 9110 field-value rule for values and reason phrases, one word for request targets (1700–1706, ADR-005); `HttpClient` checks the request of another package by the same grammar before it sends it (1780) | a response of another PSR-7 package has its own rules; PHP's `header()` still refuses a line break | V1.2.1, V1.3.3 |
| A forged Host header changes the URI's authority (`good.example@evil.example`, `evil.example/x`) | `fromGlobals()` uses Host only when it is `host[:port]`; `Uri` refuses hosts with `@`, `/`, `?`, `#` or `:` (1722) | any well-formed name passes: the web server decides which hosts reach the application | V1.2.2, V2.2.1 |
| A client claims an address, a scheme or a host through forwarding headers | `fromGlobals()` takes its scheme from server variables. `TrustedProxyMiddleware` reads the fields only from a listed peer, at most their last 8 KiB and 32 members, from the trusted side, and reports an unknown client (null), never a proxy, for a member or a field it cannot read (ADR-012) | a field the proxies do not write is the client's: overwrite it at the edge, and name the family they do write (`ForwardingFields`). A client inside a listed range counts as a proxy | V4.1.3, V15.3.4 |
| A client forges `X-SSL-Client-DN: CN=admin` and passes as authenticated | proxy headers count only from `TlsConfiguration::$trustedProxies` (by `REMOTE_ADDR`) and are removed for everyone else; verification must read `SUCCESS` (ADR-007) | behind a listed proxy, a header it neither sets nor removes is the client's, and a pin can be answered with it: the proxy owns all eleven (ADR-007, amendment) | V4.1.3, V12.1.3 |
| Pinning bypass with a certificate that has no fingerprint | refused when fingerprints are pinned; fingerprints compare with `hash_equals()` and are computed from the PEM, never read from a header; a pin is a SHA-256 digest (1769) | pinning needs ext-openssl and a proxy that forwards the certificate | V11.4.1, V12.1.3 |
| DN spoofing through escapes (`O=a\,CN=admin`) | `DistinguishedName` reads RFC 4514 escapes and quotes; an escaped separator stays in its value | the allow-list compares the whole subject, in the form the server writes it | V12.1.3 |
| Certificates that never expire through unreadable or relative dates (`now`, `+10 years`) | only the formats servers write are read; the validity period is checked against an injected clock | a certificate whose dates are unknown passes this check: the TLS layer made it during the handshake | V12.1.3 |
| Credentialed CORS readable by any site | credentials with `*` are refused (1760); origins must be serialised origins (1761); listed policies send `Vary: Origin` on every response (ADR-006) | CORS hides an answer, it does not stop a request: one from an origin outside the list still reaches the handler | V3.4.2, V3.5.1 |
| A route loses its guard when a middleware name does not resolve | `RouterRequestHandler` throws 1766 instead of skipping it (ADR-002) | a route declared without its guard has none | V16.5.3 |
| A middleware that decides by the path is passed with another spelling (`//admin/`) | `TrailingSlashMiddleware` keeps the extra leading slashes of a path it rewrites (ADR-002, amendment) | kariricode/router matches the path as given from 6.0.3 on, the earliest release that Composer installs with this one; a middleware of yours may still compare it another way: put guards on the route, not on the path | V1.1.1 |
| Open redirect through the trailing-slash redirect (`//evil.example/`, `/%5Cevil.example/`, forged Host) | the Location is a path that starts with a single `/` and keeps a backslash percent-encoded; it never names a host. `TrailingSlashMiddleware` collapses the leading slashes; the router's redirect result does so up to router 6.0.2, and later releases give no redirect for a path that starts with `//` | redirects a handler builds are its own | V3.7.2 |
| A route bound to a host taken for access control | a host binding matches the Host the client sent (as `host[:port]` only): it separates applications, it does not authorize | guard such routes with authentication | V8.2.1 |
| An uploaded file path with NUL or an empty target | refused (1709); outside the CLI, `move_uploaded_file()` checks PHP received the file | the name, the type and the content of the file are the client's | V5.3.2 |
| Another server answers in place of the one named, or the connection is weakened | `HttpClient` verifies the chain and the host name, speaks TLS 1.2 or later and offers the suites RFC 9325 recommends; a connection that fails is a failure, never a response | every CA of the trust store of the process can issue for the host | V12.1.1, V12.1.2, V12.3.2 |
| An answer that is cut, or that two readers would end in different places | the body ends where its one framing says; two lengths, a broken chunk or another coding are refused, and a body that stops early is a network failure (ADR-013) | an answer with neither Content-Length nor chunks ends with the connection: a cut one cannot be told from a whole one | V4.2.1, V16.5.2 |
| A server that never ends its answer, or sends it slowly | one timeout bounds the connection and each read; `maxResponseBytes` bounds the content (1783); the header sections the client reads itself, after interim answers, take at most 64 KiB (1782) | there is no limit of the content unless the caller sets one; PHP reads the header section whole, so only `memory_limit` bounds it; and the timeout bounds each wait, not the whole call | V15.1.3, V15.2.2 |
| A request sent where a user chose (SSRF) | the client sends to http and https hosts only and follows no redirect | it keeps no list of destinations: the application allows them | V1.3.6, V13.2.4, V15.3.2 |
| A fault shows the inside of the application to a client | `ProblemDetails` answers a fault of the server with a generic text, without its message or its code (ADR-008) | `debug: true` shows the class and the message of the cause | V13.4.2, V16.5.1 |
| Client data in logs, or a forged log line | exception messages are fixed text; identifiers the application chose go through `quote()` (E-047); the cause of a failed connection is one line without the URL | the typed data of a failure and its request hold what was refused: log the message and the code, not the object | V16.2.5, V16.4.1 |
| A replaced dependency or tool | committed and audited locks, a pinned toolchain, signed tags (see [Supply chain](#supply-chain)) | the application verifies what it installs | V15.1.2, V15.2.1 |

Out of scope, by design:

- Request body parsing beyond PHP's `$_POST`, size limits and rate limits:
  the web server and the application set them.
- HTML escaping of what a handler returns as a string: `CallableHandler`
  sends it as given.
- Selecting trusted reverse proxies: the middleware implements the configured
  policy, but the application restricts the immediate peers, and its proxies
  own the fields they send (ADR-007, ADR-012).
- Outbound destination authorization: the generic PSR-18 client is not an
  allowlist policy. Applications must authorize destinations before calling it
  and must not pass an untrusted URI directly.
- The framing of the messages PHP receives, HTTPS-only deployment, and
  certificate trust-store provisioning: these require web-server, proxy, PHP
  runtime and deployment assurance.
- Browser security headers, cookie attributes, CSRF, endpoint authentication,
  authorization and content-context policy: response and middleware contracts
  carry these decisions but the application or its security adapters enforce
  them. Do not infer application ASVS conformance from a PSR message object.

## Connections and resources

The package opens one kind of connection: `HttpClient` connects to the host and
port of the URI its caller gives, over http or https. No class listens on a
port, resolves a name or reads a URL of its own accord.
`HttpFactory::createStreamFromFile()` opens any name `fopen()` accepts, URLs
among them (PSR-17), so never give it a name from a request. When a user can
choose where a request goes, check the host against a list first.

| Work | What it costs | What bounds it |
|---|---|---|
| `HttpClient::sendRequest()` | the request and the answer are held in memory, and the process waits for the connection and each read | `timeout`, 30 seconds for each wait by default; `maxResponseBytes` for the content, no limit by default; `memory_limit` for the header section. The time the system takes to resolve the name is not counted |
| `ServerRequest::fromGlobals()` | PHP has read the form fields and the uploads before it runs | `post_max_size`, `max_input_vars`, `upload_max_filesize` and `max_file_uploads` |
| Message bodies | up to 64 KiB stay in memory; a longer one goes to `php://temp`, which uses a file past 2 MiB; `(string) $body` reads it whole | the handler that builds or reads the body |
| `UploadedFile::moveTo()` | copies the file when it is a stream, 8 KiB at a time | the size PHP accepted |
| `SapiEmitter::emit()` | sends the body 8 KiB at a time | stops when the client goes away |
| `TrustedProxyMiddleware` | reads the forwarded fields | the last 8 KiB of a field, its last 32 members |

A call made while a response is being built can last longer than the client that
waits for it. Give `HttpClient` a timeout shorter than that client's, or make
the call from a queue.

## ASVS 5.0 requirement map

The package declares level 2 (`extra.kariricode.asvs`), the level the
Specification §22 asks of HTTP. Every level 1 and level 2 requirement of
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0_release/5.0) has
one place below: verified by the package, left to the application, left to the
deployment, or not applicable. A requirement is verified only for what the
package itself implements, configures or defaults, and only with evidence that
runs. `AsvsMapTest` fails when a requirement is missing or placed twice, when
the evidence named does not exist, or when its level is wrong.

An application does not meet a requirement because this package does: the
fourth column says what is left to it.

### Verified by the package

| Requirement | Level | What the package does | Left to the application or its deployment | Evidence |
|---|---|---|---|---|
| V1.1.1 decoding once | 2 | URI components keep valid percent-encoded sequences and encode other characters once, for their component; an escaped certificate and the escapes of a distinguished name are decoded once, before any check reads them | decode what it reads from a path or a field once, before validating it | `UriValidationTest::charactersOutsideAComponentAreEncodedOnce`, `UriValidationTest::aParsedUriIsEncodedTheSameWay`, `ClientCertificateTest::anEscapedPemIsDecodedOnce`, `ClientCertificateTest::anEscapedPemIsDecodedAndItsFingerprintIsComputed` |
| V1.1.2 encoding as the last step | 2 | JSON bodies are encoded from data when the response is built; the emitter gives PHP the checked field values as they are | escape HTML where it is written | `ProblemDetailsTest::theBodyKeepsSlashesAndAccentsAndReplacesInvalidUtf8`, `CallableHandlerTest::whatTheHandlerReturnsBecomesAResponse` |
| V1.2.1 encoding for HTTP header fields | 1 | header names, methods, request targets, values and reason phrases are checked when they enter a message; CR, LF and other bytes outside the RFC 9110 grammar are refused (1700–1706) | escape the HTML a handler returns: `CallableHandler` sends a string as a page, as given | `MessageValidationTest::headerNamesMustBeTokens`, `MessageValidationTest::headerValuesMustBeFieldValues`, `MessageValidationTest::requestTargetsAreOneWordWithoutControls`, `MessageValidationTest::reasonPhrasesCannotBreakTheStatusLine` |
| V1.2.2 building URLs | 1 | each part of a URI is checked or encoded by its RFC 3986 grammar, and the HTTP client accepts only http and https | give each value to its own component, encoded for the place it takes there | `UriValidationTest::aHostIsARegisteredNameOrAnIpLiteral`, `UriValidationTest::charactersOutsideAComponentAreEncodedOnce`, `HttpClientTest::refusesARequestItCannotSend` |
| V1.2.3 building JSON | 1 | `json_encode()` writes every JSON body; a value it cannot encode throws, so no half document is sent | — | `ProblemDetailsTest::theBodyKeepsSlashesAndAccentsAndReplacesInvalidUtf8`, `CallableHandlerTest::aValueThatCannotBeEncodedThrows` |
| V1.2.9 regular expressions | 2 | every pattern is written in the source, so no value is read as one | — | `SecurityRulesTest::everyPatternAndFormatIsWrittenInTheSource` |
| V1.3.2 no dynamic code | 1 | no `eval()`, no included name, no shell, no expression language; a route runs the callable the application registered | resolve route targets and middleware names from its own table, never from the request | `SecurityRulesTest::noStringIsRunAsCodeAsAProgramOrAsAQuery`, `SecurityRulesTest::aCallWithoutANameStandsOnlyWhereTheApplicationOrTheClassGivesTheCallable` |
| V1.3.3 values for a dangerous context | 2 | what goes into a request line, a header or a URI is held to its grammar, also when `HttpClient` sends the request of another package; of a forwarded field the last 8 KiB and 32 members are read; a path with NUL is refused | bound the size of what it accepts | `MessageValidationTest::headerValuesMustBeFieldValues`, `HttpClientTest::refusesARequestOfAnotherPackageThatIsOutOfTheGrammar`, `TrustedProxyMiddlewareTest::onlyTheEndOfAFieldIsReadAndWhatIsLeftUnreadNamesNobody`, `UploadedFileMovesTest::theTargetPathMustBeAPath` |
| V1.3.10 format strings | 2 | every format is written in the source | — | `SecurityRulesTest::everyPatternAndFormatIsWrittenInTheSource` |
| V1.4.2 integer overflow | 2 | lengths, chunk sizes, ports and status codes are read only in the range PHP counts exactly, and refused outside it | — | `ResponseContentTest::aContentLengthWithoutOneReadingIsRefused`, `ResponseContentTest::aChunkThatBreaksTheCodingIsRefused`, `UriValidationTest::aPortIsBetween0And65535`, `MessageValidationTest::statusCodesRunFrom100To599` |
| V1.4.3 releasing resources | 2 | the client closes its connection whatever happens to the answer; a stream closes its resource when it goes away, and a detached one refuses every operation | — | `HttpClientTest::closesTheConnectionWhetherItReturnsTheAnswerOrRefusesIt`, `StreamModesTest::closingTwiceIsHarmlessAndTheDestructorClosesTheResource`, `StreamModesTest::everyOperationOnADetachedStreamFails` |
| V2.1.1 documented validation rules | 1 | SPEC-001 (§3–§6, §8, §9, §15, §16) and ADR-005 state the structure of each value and the code of its refusal, and the suites hold the code to them | document the rules of its own data | `MessageValidationTest::headerValuesMustBeFieldValues`, `NamedConstructorsTest::aNamedConstructorWritesItsRuleAndKeepsItsData` |
| V2.1.2 documented rules for combined data | 2 | the rules for values that depend on each other are written: credentials and a wildcard origin (ADR-006), Content-Length and Transfer-Encoding (ADR-013), a forwarded host and its port (ADR-012) | document the rules of its own data | `CorsConfigurationTest::credentialsWithAWildcardOriginAreRefused`, `ResponseContentTest::theCodingOverridesAContentLengthAndBothLeaveTheResponse` |
| V2.2.1, V2.2.2 input validated at a trusted layer | 1 | the constructors and withers of messages, all on the server, refuse values outside the field grammar, method, status and authority structure; what PHP received is read by the same rules | validate its business data, on the server too | `MessageValidationTest::methodsMustBeTokens`, `ServerRequestFromServerTest::aHostHeaderThatIsNotHostAndPortIsIgnoredForTheUri`, `ServerRequestFromServerTest::headersThatBreakTheGrammarAreSkippedInsteadOfFailingTheRequest` |
| V2.2.3 combined data | 2 | combinations that contradict each other are refused or resolved by one rule | check the combinations of its own data | `CorsConfigurationTest::credentialsWithAWildcardOriginAreRefused`, `ResponseContentTest::aContentLengthWithoutOneReadingIsRefused`, `ServerRequestFromServerTest::anUnusableServerPortLeavesThePortOut` |
| V3.4.2 CORS origin allowlist | 1 | `CorsConfiguration` takes serialised origins only (1761), refuses credentials with `*` (1760) and sends `Vary: Origin` with listed origins | list the origins, and use `*` only for answers without sensitive data | `CorsConfigurationTest::originsMustBeSerialisedOrigins`, `CorsConfigurationTest::credentialsWithAWildcardOriginAreRefused`, `CorsMiddlewareTest::disallowedOriginPassesThroughWithoutCorsHeaders`, `CorsMiddlewareTest::aResponseForAnOriginOutsideTheListStillVariesOnOrigin` |
| V3.7.2 no open redirect | 2 | the trailing-slash redirects, of `TrailingSlashMiddleware` and of the router's `Redirect` policy, send a path that starts with a single `/`, with a backslash percent-encoded, never a host: the middleware collapses the leading slashes, and the router, after 6.0.2, does not redirect a path that starts with `//` | validate any redirect target of its own against an allowlist | `TrailingSlashMiddlewareTest::theLocationNeverNamesTheHostTheClientSent`, `RouterRequestHandlerTest::aRedirectNeverNamesAnotherHost` |
| V4.1.1 Content-Type of a body | 1 | every body the package writes carries its type, and text its charset: problem details, refusals and what `CallableHandler` builds | set it on the responses it builds: PHP labels a body without one as `text/html` | `CallableHandlerTest::whatTheHandlerReturnsBecomesAResponse`, `RouterRequestHandlerTest::anUnknownPathIsA404InProblemDetails`, `ClientCertificateMiddlewareTest::refusalsAreJson` |
| V4.1.3 headers of an intermediary | 2 | client-certificate and forwarding headers count only from listed peers, and the certificate headers are removed for everyone else; only the family of fields the proxies write is read (`ForwardingFields`); a forwarded host, scheme or port counts in the place of the client's address | list only its proxies; each sets or removes every field the middleware reads and drops names with an underscore (ADR-007, ADR-012) | `ClientCertificateMiddlewareTest::proxyHeadersFromAnUntrustedPeerAreIgnoredAndRemoved`, `ClientCertificateMiddlewareTest::aCertificateHeaderSentAloneByAnUntrustedPeerIsRemoved`, `ClientCertificateMiddlewareTest::forgedProxyHeadersCannotSatisfyRequireMode`, `TrustedProxyMiddlewareTest::aRequestFromAPeerThatIsNotTrustedKeepsItsUriAndItsPeer`, `TrustedProxyMiddlewareTest::aForwardedFieldTheProxyDoesNotWriteIsTheClientsAndIsIgnored`, `TrustedProxyMiddlewareTest::onlyTheFamilyTheProxiesWriteIsRead`, `TrustedProxyMiddlewareTest::theHostTheSchemeAndThePortStandInThePlaceOfTheAddress` |
| V4.2.1 message boundaries | 2 | the client ends an answer where its one framing says, lets chunks override a length, refuses what has no single reading, and frames its own request with one Content-Length | the web server and PHP frame the requests the application receives | `ResponseContentTest::theCodingOverridesAContentLengthAndBothLeaveTheResponse`, `ResponseContentTest::aContentLengthWithoutOneReadingIsRefused`, `HttpClientTest::framesTheRequestItselfAndNeverInTwoWays`, `HttpClientTest::framesARequestOfAnotherPackageOnlyOnce`, `HttpClientTest::reportsAnAnswerItCannotUse` |
| V5.3.2 trusted file paths | 1 | the package builds no path: it opens the temporary file PHP names and writes where `moveTo()` is told, never to the client's file name; an empty path or one with NUL is refused (1709) and, outside the CLI, `move_uploaded_file()` confirms PHP received the file | build target paths itself, and give `createStreamFromFile()` no name from a request | `UploadedFileMovesTest::aFileNeverLandsUnderTheNameTheClientGaveIt`, `UploadedFileMovesTest::theTargetPathMustBeAPath`, `UploadedFileMovesTest::missingOrMistypedFieldsAreNotTrusted`, `SecurityRulesTest::onlyTheClientOpensAConnection` |
| V11.2.1 validated cryptography | 2 | the only cryptography is OpenSSL's, through PHP, and `hash_equals()` | — | `SecurityRulesTest::theOnlyCryptographyReadsCertificatesAndDigestsThemWithSha256` |
| V11.2.2 cryptographic agility | 2 | the TLS 1.2 suites are a setting of the client and of the server options, over one default constant; `ClientCertificate` alone names the digest of a fingerprint | take the releases that move the defaults, and plan the change of its keys and certificates | `HttpClientTlsTest::aServerWithoutARecommendedSuiteIsRefusedUnlessTheCallerNamesItsSuites`, `TlsConfigurationTest::aServerTakesOtherSuitesOnlyWhenItsConfigurationNamesThem` |
| V11.2.3 strength of 128 bits | 2 | the suites and the digest the package names have at least that: AES-GCM, ChaCha20-Poly1305 and SHA-256 | the keys of its certificates, and the groups and signatures `openssl.cnf` allows | `TlsConfigurationTest::theRecommendedSuitesHaveForwardSecrecyAndAuthenticatedEncryptionStrongestFirst`, `SecurityRulesTest::theOnlyCryptographyReadsCertificatesAndDigestsThemWithSha256` |
| V11.4.1, V11.4.3 hash functions | 1, 2 | a fingerprint is a SHA-256 digest, computed from the certificate; a pin of another length is refused | have the proxy forward the certificate | `SecurityRulesTest::theOnlyCryptographyReadsCertificatesAndDigestsThemWithSha256`, `ClientCertificateTest::theFingerprintIsComputedFromTheServerPem`, `ClientCertificateTest::anEscapedPemIsDecodedAndItsFingerprintIsComputed` |
| V12.1.1 TLS versions | 1 | the client and the server options of `TlsConfiguration` accept TLS 1.2 and later and prefer the latest; no parameter lowers it | set the same floor where a web server or a proxy terminates TLS | `HttpClientTlsTest::theLatestProtocolIsPreferred`, `HttpClientTlsTest::aServerThatSpeaksNothingAboveTls11IsRefused`, `TlsConfigurationTest::aServerPrefersTheLatestProtocol`, `TlsConfigurationTest::aServerRefusesAClientBelowTls12` |
| V12.1.2 cipher suites | 2 | over TLS 1.2 both use ECDHE with AES-GCM or ChaCha20-Poly1305 unless others are named, strongest first, and a server keeps its own order | keep the default, and set the same where a web server or a proxy terminates TLS | `TlsConfigurationTest::theRecommendedSuitesHaveForwardSecrecyAndAuthenticatedEncryptionStrongestFirst`, `TlsConfigurationTest::aServerPrefersTheStrongestSuiteOverTheOrderOfTheClient`, `HttpClientTlsTest::aServerWithoutARecommendedSuiteIsRefusedUnlessTheCallerNamesItsSuites` |
| V12.1.3 trusted mTLS certificates | 2 | a client certificate counts only when verification reads `SUCCESS`; its period, its subject and its fingerprint are checked against the configured policy; RFC 4514 escapes keep a forged separator inside its value | configure the client CA where TLS terminates | `ClientCertificateMiddlewareTest::requireModeRefusesARequestWithoutCertificate`, `ClientCertificateMiddlewareTest::anyResultOtherThanSuccessIsAFailedVerification`, `ClientCertificateMiddlewareTest::theValidityPeriodIsCheckedAgainstTheClock`, `ClientCertificateMiddlewareTest::theDnAllowListIsEnforced`, `ClientCertificateMiddlewareTest::pinnedFingerprintsAreEnforced`, `ClientCertificateTest::anEscapedSeparatorCannotSmuggleACommonName` |
| V12.3.2 server certificate validation | 2 | the client verifies the chain and the host name before it sends the request, and no parameter turns that off | provision the trust store | `HttpClientTlsTest::aTrustedCertificateForTheRequestedHostIsAccepted`, `HttpClientTlsTest::anUntrustedCertificateIsRefused`, `HttpClientTlsTest::aTrustedCertificateForAnotherHostIsRefused` |
| V13.1.1 documented communication | 2 | [Connections and resources](#connections-and-resources) names the one connection the package opens and the calls that take a destination | document the services it calls, and where a user can name one | `SecurityRulesTest::onlyTheClientOpensAConnection` |
| V13.4.2 debug mode off | 2 | `ProblemDetails` shows a cause only when it is built with `debug: true` | keep it off in production builds | `ProblemDetailsTest::debugAddsTheCauseAndOnlyWhenThereIsOne`, `ProblemDetailsTest::aFaultOfTheServerShowsNeitherItsMessageNorItsCode` |
| V13.4.4 TRACE method | 2 | no class answers TRACE: the router handler refuses it with 405 on a path it serves and repeats nothing of the request | register no route for it, and refuse it in the web server | `RouterRequestHandlerTest::traceIsRefusedAndNeverRepeatsTheRequest` |
| V15.1.1 documented remediation times | 1 | [Remediation](#remediation) sets a time for each risk | set its own | `AsvsMapTest::theRemediationTargetsNameATimeForEachRisk` |
| V15.1.2 component inventory | 2 | `composer.lock` fixes every runtime package, all from the organization or from the publisher of the PSRs; `composer sbom` writes the CycloneDX inventory | list the package in its own inventory | `SecurityRulesTest::everyLockedPackageComesFromTheOrganizationOrFromThePublisherOfThePsrs`, `composer sbom` |
| V15.1.3 documented resource use | 2 | [Connections and resources](#connections-and-resources) names the work that costs time or memory, its bounds, and how a call outlasts the client that waits | document its own | `HttpClientTest::isAClientWithAThirtySecondDefault`, `SapiEmitterTest::theDefaultBufferIs8KiB`, `TrustedProxyMiddlewareTest::onlyTheEndOfAFieldIsReadAndWhatIsLeftUnreadNamesNobody` |
| V15.2.1 no component past its remediation time | 1 | the gate audits both locks and fails on an advisory | audit its own lock | `composer security` |
| V15.2.2 defence against exhaustion | 2 | a read past the timeout fails; a content over `maxResponseBytes` is refused, unread when its size was announced; the emitter stops when the client goes away | set `maxResponseBytes` for a server it does not control, keep a `memory_limit`, and limit requests in the web server | `HttpClientTest::reportsAReadPastTheTimeout`, `HttpClientTest::keepsAnAnswerAtTheLimitAndRefusesOneOverIt`, `ResponseContentTest::anEndlessContentIsReadNoFurtherThanOneByteOverTheLimit`, `SapiEmitterTest::sendingStopsWhenTheClientGoesAway` |
| V15.2.3 nothing extraneous in production | 2 | the archive composer installs has `src/`, the manifest and the documents of its reader | install without development packages | `ProjectStructureTest::theArchiveLeavesOutTestsToolsAndDevelopmentFiles` |
| V15.3.2 no automatic redirects | 2 | the client returns a redirect and does not follow it | authorize any further request on its own | `HttpClientTest::returnsARedirectWithoutFollowingIt` |
| V15.3.4 trusted client address | 2 | the immediate peer must match a configured range; the chain is read from that side, at most its last 8 KiB and 32 members, so what a client adds names nobody else; an unreadable member, or a Forwarded or X-Forwarded-For with a character no field may hold, is an unknown client, never a proxy; an X-Forwarded-Host, -Proto or -Port with one is ignored; a field the application removed is not read again; the address goes to the `client_address` attribute | list its proxies and nothing else, use the attribute for logs and rate limits, and give null no access | `TrustedProxyMiddlewareTest::theChainIsReadFromTheRightPastEveryTrustedProxy`, `TrustedProxyMiddlewareTest::anEntryTheClientForgedStaysLeftOfTheOneTheProxyAppended`, `TrustedProxyMiddlewareTest::aRequestFromAPeerThatIsNotTrustedKeepsItsUriAndItsPeer`, `TrustedProxyMiddlewareTest::nothingAClientSendsMovesTheClientTheProxiesName`, `TrustedProxyMiddlewareTest::randomTextInFrontOfTheProxiesNamesNobodyElse`, `TrustedProxyMiddlewareTest::aFieldTheApplicationRemovedIsNotReadAgain`, `TrustedProxyMiddlewareTest::aChainThatCannotBeReadHasAnUnknownClientNeverAProxy` |
| V15.3.5 types and strict comparison | 2 | every file declares strict types and every comparison is strict; a server variable or an upload field of the wrong type counts as missing | — | `SecurityRulesTest::everyComparisonIsStrict`, `SpecConformanceTest::eachFileDeclaresStrictTypesItsNamespaceAndOneTypeNamedAfterIt`, `ServerRequestFromServerTest::variablesOfTheWrongTypeCountAsMissing`, `UploadedFileMovesTest::missingOrMistypedFieldsAreNotTrusted` |
| V15.3.7 parameter sources kept apart | 2 | query, cookies, parsed body, uploads and server parameters come from their own superglobal and keep their own methods; nothing reads `$_REQUEST` | say which source a parameter comes from | `SecurityRulesTest::theSuperglobalsAreReadInOnePlaceAndNeverMerged`, `ServerRequestFromServerTest::fromGlobalsReadsEverySuperglobal` |
| V16.2.5 sensitive data in logs | 2 | the package writes no log; the message of a failure is fixed text that adds at most a name (of a header, a middleware or the file that sent output), never the refused value nor the URL of a failed call; the reason PHP gives for a failed connection, which can name the host, is in `$cause` | log the message and the code: the typed data of a failure and its `getRequest()` hold those values, credentials included | `MessageValidationTest::theRejectedValueNeverReachesTheMessage`, `HttpClientTest::reportsAServerItCannotReachWithoutTheUrl` |
| V16.3.4 unexpected errors recorded | 2 | `ProblemDetailsMiddleware` hands each fault of the server it catches to its `report` closure, and no fault of the caller | give it that closure and log what it receives: without one nothing records the fault. `CallableHandler` answers 500 for a route target that is not callable without raising anything, so watch the 500s too | `ProblemDetailsMiddlewareTest::onlyAFaultOfTheServerIsReported` |
| V16.4.1 no log injection | 2 | control characters are escaped in a quoted identifier, and the cause of a failed connection is one line | encode what it adds to an entry | `ExceptionCatalogueTest::controlCharactersInAQuotedIdentifierAreEscaped`, `HttpClientTlsTest::aRefusedCertificateSaysWhyWithoutTheUrl` |
| V16.5.1 generic error messages | 2 | `ProblemDetailsMiddleware` answers a fault of the server with a generic text, without its message or code, and quotes a correlation ID (ADR-008) | place it outside everything that can fail, with a middleware that adds response headers outside it | `ProblemDetailsTest::aFaultOfTheServerShowsNeitherItsMessageNorItsCode`, `ProblemDetailsMiddlewareTest::aThrowableFromInsideIsAnsweredAsProblemDetails`, `ProblemDetailsMiddlewareTest::theResponseQuotesTheCorrelationIdOfTheRequest` |
| V16.5.2 failure of an external resource | 2 | a failed connection, an incomplete answer or a read past the timeout is a failure, never a response | decide whether to retry or to go on without the answer | `HttpClientTest::reportsAnAnswerItCannotUse`, `HttpClientTest::reportsAReadPastTheTimeout`, `HttpClientTest::reportsAServerItCannotReachWithoutTheUrl`, `HttpClientTlsTest::aConnectionResetWhileTheBodyArrivesIsNeverAShorterAnswer` |
| V16.5.3 failing closed | 2 | a certificate check that does not pass refuses the request; a route middleware that does not resolve fails instead of being skipped; a failed upload has no stream | put the required middleware before the protected actions, and do not turn a failure into a grant | `ClientCertificateMiddlewareTest::anyResultOtherThanSuccessIsAFailedVerification`, `RouterRequestHandlerTest::middlewareThatDoesNotResolveFailsInsteadOfBeingSkipped`, `UploadedFileMovesTest::aFailedUploadHasNoStreamAndCannotMove` |

### Left to the application

The package takes part in these, but the application makes the decision.

| Requirements | What the application decides | What the package gives, or leaves as it is |
|---|---|---|
| V1.3.1, V1.3.4, V1.3.5 | how it sanitizes the HTML, SVG and markup of its users | `CallableHandler` sends a returned string as a page, unchanged |
| V1.3.6, V13.2.4 | the hosts, paths and ports a request may go to | the client sends to http and https hosts only (`HttpClientTest::refusesARequestItCannotSend`) and follows no redirect; it keeps no list |
| V2.1.3, V2.3.1–V2.3.4 | the limits, order and transactions of its business logic | — |
| V2.4.1 | its rate limits | the client's address to key them by (V15.3.4) |
| V3.2.1, V3.2.2, V3.4.1, V3.4.3–V3.4.6 | the headers that tell a browser what it may do with a response | messages carry the headers they are given, and the package adds none of these: pipe the middleware that adds them before `ProblemDetailsMiddleware`, or its answers leave without them |
| V3.3.1–V3.3.4 | the attributes and prefixes of its cookies | the package writes no cookie |
| V3.5.1–V3.5.3 | how it recognises a forged request | CORS is not that control: a request from an origin outside the list reaches the handler (`CorsMiddlewareTest::disallowedOriginPassesThroughWithoutCorsHeaders`) |
| V5.1.1, V5.2.1–V5.2.3, V5.4.1–V5.4.3 | the types, sizes, contents and names of the files it takes and serves | the client's file name and type as untrusted data; an upload PHP refused, for its size for one, cannot be read or moved (1740) |
| V6.1.3, V6.3.3, V6.3.4 | which ways to authenticate it offers, and how strong each is | the client certificate, as one of them (V12.1.3) |
| V8 | who may do what: functions, records, fields and tenants | a route whose guard does not resolve fails (1766); a host binding is no access control |
| V11.1.1, V11.1.2 | the policy for its keys, and its cryptographic inventory | for that inventory: TLS 1.2 and later with `TlsConfiguration::RECOMMENDED_CIPHERS`, and SHA-256 fingerprints; `TlsConfiguration` holds the paths of keys, never a key |
| V12.2.1 | that its services and the URIs it calls are https | the client never goes from an https URI to http |
| V13.2.1–V13.2.3, V13.3.1, V13.3.2 | the accounts, credentials and secrets of its services | a request carries the credentials its caller sets; the package stores none |
| V14 | what data is sensitive, where it goes and how long it stays | the message of a failed call leaves out the URL; no anti-caching header is added |
| V15.3.1, V15.3.3 | which fields go out and which it accepts | `CallableHandler` encodes every public property of an object it is given |
| V16.1.1, V16.2.1–V16.2.4, V16.3.1–V16.3.3 | what it logs, how and where | a refused certificate is a 403 whose body names the failed check, so a middleware in front can log it |

### Left to the deployment

| Requirements | What the deployment decides | What to know about the package |
|---|---|---|
| V3.5.4 | a host name for each application | — |
| V4.1.2 | which endpoints redirect from http to https | the package redirects paths, never schemes |
| V5.3.1 | that uploads are not executed: store them outside the document root | — |
| V12.2.2, V12.3.1, V12.3.3 | certificates and TLS on every hop | — |
| V12.3.4 | which internal CAs its services trust | the client has no trust store of its own: it trusts the CAs in `openssl.cafile` of `php.ini`, or those of the system, as every client of the process does. To trust the internal CA alone for internal calls, make them from a process with its own `openssl.cafile`, such as a separate PHP-FPM pool, or with a PSR-18 client that takes a CA file |
| V13.2.5 | which systems the server may reach | — |
| V13.4.1, V13.4.3, V13.4.5 | what the document root exposes | — |
| V16.4.2, V16.4.3 | who can read or change the logs, and where they go | — |

### Not applicable

| Requirements | Why |
|---|---|
| V1.2.4–V1.2.8, V1.3.7–V1.3.9, V1.3.11 | the package builds no query, shell command, LDAP or XPath expression, LaTeX, template, JNDI or memcache key, and no mail (`SecurityRulesTest::noStringIsRunAsCodeAsAProgramOrAsAQuery`) |
| V1.4.1 | PHP manages the memory, and the package calls no foreign function |
| V1.5.1, V1.5.2 | it parses no XML and calls no `unserialize()` (same test) |
| V3.5.5, V3.7.1, V15.3.6 | it has no code for browsers |
| V4.3, V4.4 | GraphQL and WebSocket belong to other packages |
| V6.1.1, V6.1.2, V6.2, V6.3.1, V6.3.2, V6.4, V6.5, V6.6, V6.8 | it keeps no account, password or second factor, and trusts no identity provider |
| V7 | it keeps no session |
| V9 | it issues and reads no self-contained token |
| V10 | it takes no OAuth or OpenID Connect role |
| V11.3, V11.4.2, V11.4.4, V11.5.1, V11.6.1 | it encrypts no data, stores no password, derives and generates no key and draws no random value (`SecurityRulesTest::theOnlyCryptographyReadsCertificatesAndDigestsThemWithSha256`) |
| V17 | it has no WebRTC |

## Fail-closed evidence

The dedicated negative controls are grouped under `fail-closed` and run using
`kcode test --group=fail-closed`. This is a test selection, not a substitute
for the complete suite or the six independently required security checks
(§24.2), which a release needs besides this map.

## Supply chain

The runtime dependency on `kariricode/exception` provides the governed error
family; `kariricode/router` provides route integration; PSR interfaces provide
clock, HTTP message, factory, client, server-handler and middleware contracts.
The committed `composer.lock` and `devkit.lock` fix runtime and engineering
dependencies. `composer security` validates the manifest, audits both locks
and checks the secret scanner. `composer sbom` emits CycloneDX from the
committed dependency inventory. Releases require a signed tag on the
verified revision (§32.2).

## Remediation

Reports are handled as the Specification §24.6 says: acknowledged within 7
calendar days, assessed within 14, fixed in private with a regression test, and
released with an advisory. An exploited vulnerability or an exposed credential
comes first.

A vulnerability in this package, in a runtime dependency or in the toolchain is
fixed, or the component updated, within these times, in calendar days from the
day it is known to apply. They are the ones of `kariricode/exception` and
`kariricode/contract`, which this package builds on.

| Risk | Time |
|---|---|
| Exploited or critical | 7 days |
| High | 30 days |
| Medium | 90 days |
| Low, and updates without an advisory | 180 days |

These are targets, not guarantees. When one cannot be met, the maintainer
records the reason, the mitigation and a new date. An exception waives no
security gate of a release.
