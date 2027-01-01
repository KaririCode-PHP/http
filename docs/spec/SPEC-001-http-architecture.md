# SPEC-001 — kariricode/http Architecture

**Version:** 6.3.0 · **Spec:** KaririCode 4.11.0 · **ARFA:** 1.3, level 1 · **ASVS:** 5.0, level 2
**Date:** 2026-12-28 (6.2.0 of 2026-12-21, 6.1.0 of 2026-12-18, 6.0.0 of 2026-12-07, 4.0.0 of 2026-11-27; first written 2026-03-03)

## 1. Scope

kariricode/http implements PSR-7 messages, PSR-17 factories, PSR-15
dispatch and a PSR-18 client (§16) for PHP 8.4, with middleware for CORS, client certificates,
trusted proxies and trailing slashes, a SAPI emitter, and the bridge to
kariricode/router. Every
message validates what it holds, so no value can split the wire format
(ADR-005). It is not an HTTP server and does not parse raw requests: PHP's
SAPI (or a runtime that builds PSR-7 requests) does.

Dependencies: `kariricode/exception` ^3.0 (family bases, code table),
`kariricode/router` ^6.0 (imported only by `src/Integration`), and the PSR
interfaces `psr/http-message` ^2.0, `psr/http-factory` ^1.1,
`psr/http-server-handler` ^1.0, `psr/http-server-middleware` ^1.0,
`psr/http-client` ^1.0, `psr/clock` ^1.0. ext-openssl is suggested for certificate fingerprints.

## 2. Types

| Type | Kind | Role |
|---|---|---|
| `Core\Message\Request` | final, PSR-7 | client request: request line, headers, body |
| `Core\Message\Response` | final, PSR-7 | status, reason phrase, headers, body |
| `Core\Message\ServerRequest` | final, PSR-7 | server-side request; `fromGlobals()`, `fromServer()` (§6) |
| `Core\Message\Stream` | final, PSR-7 | a PHP stream resource it owns (§5) |
| `Core\Message\Uri` | final, PSR-7 | RFC 3986 components, checked and encoded (§4) |
| `Core\Message\UploadedFile` | final, PSR-7 | an upload; `treeFromGlobals()` reads `$_FILES` (§5) |
| `Core\Message\MessageState` | trait | protocol version, headers, body |
| `Core\Message\RequestLine` | trait | method, request target, URI, Host |
| `Core\Message\HttpGrammar` | final, static rules | token, field value, request target, version |
| `Core\Message\Silently` | final, static | runs a filesystem call with warnings turned into return values |
| `Core\Factory\HttpFactory` | final, PSR-17 | the six factories |
| `Core\Client\HttpClient` | final readonly, PSR-18 | sends a request through PHP's stream wrappers (§16, ADR-013) |
| `Core\Client\ResponseContent` | final readonly, `@internal` | reads the content of an answer to the end its header fields frame (§16) |
| `Core\Handler\MiddlewareDispatcher` | final, PSR-15 handler | middleware queue in front of a fallback |
| `Core\Handler\MiddlewareStep` | final readonly, PSR-15 handler | one immutable step of a queue |
| `Core\Middleware\CorsMiddleware` | final, PSR-15 | CORS preflights and response headers (§8) |
| `Core\Middleware\CorsConfiguration` | final readonly | CORS policy, validated (ADR-006) |
| `Core\Middleware\ClientCertificateMiddleware` | final, PSR-15 | client-certificate policy (§9) |
| `Core\Middleware\TrailingSlashMiddleware` | final, PSR-15 | path normalisation before routing |
| `Core\Middleware\TrustedProxyMiddleware` | final readonly, PSR-15 | the client, scheme and host a trusted proxy forwards (§15, ADR-012) |
| `Core\Middleware\ProblemDetailsMiddleware` | final readonly, PSR-15 | the error boundary: any Throwable as RFC 9457 (§13, ADR-008) |
| `Core\Problem\ProblemDetails` | final readonly | a kariricode/exception `Failure` as an RFC 9457 response (§13) |
| `Core\Security\TlsConfiguration` | final readonly | TLS settings, client policy, trusted proxies |
| `Core\Security\ClientCertificate` | final readonly | what the TLS layer verified |
| `Core\Security\DistinguishedName` | final, static | RFC 4514 and one-line DN reader |
| `Core\Security\NetworkRange` | final readonly | IPv4/IPv6 address or CIDR range |
| `Core\Security\ForwardedHops` | final readonly, `@internal` | the hops of Forwarded or X-Forwarded-*, read from the right (§15) |
| `Core\Security\PeerVerifyMode` | enum | None, Optional, Require |
| `Core\Security\SystemClock` | final readonly, PSR-20 | wall clock in UTC |
| `Integration\HttpNormalizer` | final | router `RequestNormalizer` for PSR-7 requests |
| `Integration\RouterRequestHandler` | final, PSR-15 handler | match, route middleware, handler (§10) |
| `Integration\CallableHandler` | final readonly, PSR-15 handler | route handler results to responses |
| `Core\Emitter\SapiEmitter` | final | status line, headers and body through the SAPI (§11) |
| `Enum\StatusCode` | backed enum | registered statuses, phrases, classes |
| `Enum\ForwardingFields` | enum | the family of fields the proxies write (§15, ADR-012) |
| `Exception\HttpCode` | enum, `ErrorCode` | codes 1700–1799, prefix HTTP (ADR-003) |
| `Exception\InvalidMessageException` | abstract, `\InvalidArgumentException`, `CarriesErrorCode` | the base of 1700–1712 (ADR-009) |
| `Exception\InvalidUriException` | abstract, `\InvalidArgumentException`, `CarriesErrorCode` | the base of 1720–1723 |
| `Exception\StreamException` | abstract, `\RuntimeException`, `CarriesErrorCode` | the base of 1730–1735 |
| `Exception\UploadedFileException` | abstract, `\RuntimeException`, `CarriesErrorCode` | the base of 1740–1742 |
| `Exception\InvalidConfigurationException` | abstract, `\InvalidArgumentException`, `CarriesErrorCode`, Configuration | the base of 1760–1768 |
| `Exception\ClientException` | abstract, `\RuntimeException`, `CarriesErrorCode`, PSR-18 | the base of 1780–1783 (ADR-013) |
| `Exception\…Exception` | 40 final classes, one per code, each in one family | the failures; §14 lists them |

## 3. Messages

- **Headers.** Names are RFC 9110 tokens (1700). A value is a string or a
  number, trimmed of spaces and tabs, without control characters other than
  tab (1701); a list keeps its order. Lookups ignore case; `withHeader()`
  replaces and takes the new spelling, `withAddedHeader()` appends.
- **Request line.** The method is a token and keeps its case (1702). The
  request target is one word without whitespace or controls (1704); without
  one, it is the URI's path (with a leading `/`) and query.
- **Host.** A request takes Host from its URI, first among the headers,
  unless a Host header was given. `withUri()` replaces Host unless asked to
  preserve a non-empty one.
- **Status.** 100–599 (1705); the reason phrase follows the field-value rule
  (1706) and defaults to the registered phrase.
- **Versions.** A digit, optionally `.` and a digit (1703).
- **Bodies.** A message without body gets an empty `php://temp` stream.

## 4. URIs

The scheme follows RFC 3986 §3.1 and is lower-cased (1721). The host is a
registered name, an IPv4 address or a bracketed IP literal, lower-cased
(1722). The port is 0–65535 (1723) and hidden when it is the scheme's default
(http, https, ws, wss, ftp). User info, path, query and fragment are
percent-encoded where they hold characters their component does not allow; an
existing escape is kept. `__toString()` adds `/` before a rootless path after
an authority and collapses leading slashes without one (PSR-7 §3.5). A string
`parse_url()` refuses is 1720.

## 5. Streams and uploads

- `Stream` is readable when the mode starts with `r` or has `+`, writable
  when it starts with `w`, `a`, `x` or `c` or has `+`. Operations a mode does
  not allow throw 1732 or 1733; a detached stream throws 1730; an impossible
  seek 1731; a failed seek, read or write 1734. `read(0)` returns `""`; a
  negative length is 1734. `__toString()` never throws.
- `UploadedFile` holds a stream or a temporary file path. `moveTo()` refuses
  an empty or NUL path (1709), a failed upload (1740), a second move (1741)
  and reports a failed copy or short write (1742). Under the CLI SAPI a
  temporary file is renamed; elsewhere `move_uploaded_file()` checks that PHP
  received it.
- `HttpFactory::createStreamFromFile()` refuses a mode PHP would misread
  (1712, `\InvalidArgumentException` as PSR-17 asks) and a file it cannot
  open (1735).

## 6. Requests from the server

`fromServer(array $server, ?StreamInterface $body)` builds the request line,
headers and URI from a `$_SERVER`-shaped array; `fromGlobals()` adds cookies,
query, parsed body (null for an empty `$_POST`) and uploads, with
`php://input` as body. Client input is treated as untrusted (ADR-005):

| Input | Rule |
|---|---|
| Host header | used only when it is `host[:port]` with port ≤ 65535; else `SERVER_NAME` and `SERVER_PORT` |
| scheme | `HTTPS` (not `off`) or `REQUEST_SCHEME`; never `X-Forwarded-*` |
| `REQUEST_URI` | origin form: path and query; absolute form: its path and query, not its authority; `*`: request target `*`; anything else: `/` |
| `HTTP_*`, `CONTENT_TYPE`, `CONTENT_LENGTH` | header fields; one that breaks the grammar is skipped |
| `REDIRECT_HTTP_AUTHORIZATION` | Authorization, when none was sent directly |
| `SERVER_PROTOCOL` | `HTTP/x[.y]`, else 1.1 |

## 7. Dispatch

`MiddlewareDispatcher::pipe(...$middleware)` appends; the first piped is the
outermost. `handle()` walks the queue through `MiddlewareStep` and ends in the
fallback handler. A step holds no mutable state, so a dispatcher can serve
concurrent requests once its queue is built.

## 8. CORS

`CorsConfiguration` (ADR-006): origins are `*` alone or serialised origins
(1761), no credentials with `*` (1760), max-age ≥ 0 (1762).
`CorsMiddleware` answers preflights from allowed origins with 204, adds
`Access-Control-Allow-Origin` (the origin, or `*` for a public policy),
credentials and exposed headers to other responses, adds `Vary: Origin` to
every response of a listed policy, and echoes announced request headers under
the wildcard header policy only when they form a list of field names.

## 9. Client certificates

`ClientCertificateMiddleware` with a `TlsConfiguration` (ADR-007):

```
source    SSL_CLIENT_* server variables; or X-SSL-Client-* headers when
          REMOTE_ADDR is a trusted proxy (server variables win). From
          other peers the headers are removed.
verify    SUCCESS: certificate; NONE or nothing: no certificate (403 when
          required); anything else: 403 verification failed.
policy    empty subject: 403 when required, else pass without it;
          validity period against the clock; DN allow-list (exact);
          pinned fingerprints (SHA-256, computed from the certificate;
          hex digits, hash_equals; a missing certificate fails).
result    attribute "client_certificate"; refusals 403 JSON.
```

`TlsConfiguration` validates the verify depth (≥ 1, 1765) and the trusted
proxies (1763), and gives `toStreamContextOptions()` for PHP servers that
terminate TLS themselves: TLS 1.2 or later, with the suites of `$cipherList`,
else `RECOMMENDED_CIPHERS`. PHP streams have no option for the suites of TLS
1.3, so `$cipherSuites` has no effect there (ADR-013, amendments).

## 10. Router integration

`HttpNormalizer` maps a PSR-7 server request to the router's
`NormalizedRequest` (upper-cased method, path or `/`). `RouterRequestHandler`
matches with the URI's host and scheme as the router's `MatchContext` and
answers what does not match as RFC 9457 problem details through
`ProblemDetails::encodeAs()` (ADR-011): 404, and 405 with Allow. An OPTIONS
request for a path that has no OPTIONS route is 204 with Allow, and with
Accept-Patch when the path takes PATCH and the handler was given the patch
formats (`acceptPatch`; an entry that is not field content or holds a comma
is 1701); Allow lists OPTIONS after the path's methods, in a 405 too. It
answers a redirect result with 301 (GET, HEAD) or 308 and the query string,
without running middleware or the handler, runs a fallback result and
answers 404, adds route parameters and `_route` as attributes, resolves
every route middleware name through its resolver, throwing 1766 for one that
is not a PSR-15 middleware, and runs global middleware, route middleware and
the handler through `CallableHandler`: a response passes through; null is
204; a string is HTML; an array or object is JSON; other scalars are text; a
non-callable is 500. A response to HEAD leaves without content; when the
handler set no Content-Length and the content's size is known and not zero,
it carries that size (RFC 9110 §8.6, §9.3.2).

## 11. Emitter

`SapiEmitter::emit()` refuses to run after output started (1750), sends the
status line with the response code, sends each header (the first value
replaces, the others add; every `Set-Cookie` adds, so the cookies of
`session_start()` and `setcookie()` stay), rewinds a seekable body and echoes it in chunks of
the buffer size (default 8192, at least 1, else 1764) while the client is
connected; a body it cannot read is sent as its string form.

## 12. ARFA 1.3

| Principle | Where |
|---|---|
| P1 immutable state | messages, URIs, configurations, certificates, network ranges |
| P2 reactive flow | middleware queue, emitter streaming the body |
| P4 protocol agnosticism | `HttpNormalizer` keeps the router free of PSR-7 |
| P5 observability | codes in every exception (1700–1799) |

## 13. Problem details

`ProblemDetailsMiddleware` catches every Throwable from the layers inside
and answers it through `ProblemDetails`, which encodes the `Failure` that
kariricode/exception builds (ADR-008, KaririCode Specification ADR-001).
`encodeAs()` writes the same body and headers with a status the caller
chooses, for one a category cannot name, such as the 405 of routing
(ADR-011).

| Category | Status | Extra header |
|---|---|---|
| Validation | 422 | — |
| Protocol | 400 | — |
| NotFound | 404 | — |
| Unauthenticated | 401 | `WWW-Authenticate`, the configured challenge |
| PermissionDenied | 403 | — |
| Conflict | 409 | — |
| ResourceExhausted | 429 | `Retry-After` when the delay is known |
| DeadlineExceeded | 504 | — |
| Runtime | 503 when the delay is known, else 500 | `Retry-After` with 503 |
| Configuration, ContainerFailure, Internal | 500 | — |

The body is `application/problem+json`: `type` `about:blank`, `title` the
status phrase, `status`, `detail` the failure's text, and the extension
members `code`, `errors` (`detail`, `pointer`, `code` per field error) and
`correlationId` when present; `debug` (class and message of the cause) only
when the encoder is built with `debug: true`. Faults of the server never
show their message or code. The middleware hands each one to its `report`
closure, the only record of it: without the closure a fault leaves no trace.

## 14. Failures

One final class per code (Specification 4.8.1 §8.4, ADR-009). Its private
constructor fixes the code, each named constructor states one rule, and the
family says who fixes it: `Protocol` for the grammar a request carries,
`Configuration` for what the calling code passed, a stream or an upload used
against its state, and the settings, `Runtime` for a resource that failed.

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
| HTTP_1782 | `UnparsableResponseException` | `ClientException` | Protocol | `withoutStatusLine()`, `malformedHeader()`, `rejected()`, `interimsOverLimit()`, `ambiguousLength()`, `unknownTransferCoding()`, `malformedChunk()` |
| HTTP_1783 | `ResponseTooLargeException` | `ClientException` | Runtime | `overLimit()` |

## 15. Trusted proxies

`TrustedProxyMiddleware` takes the addresses and CIDR ranges of the proxies
in front of the application (1763 for an entry that is neither) and reads
the forwarded fields only when REMOTE_ADDR is one of them (ADR-012).
`ForwardedHops` reads the family the proxies write (`ForwardingFields`), and no
other: Forwarded (RFC 7239), the default, or X-Forwarded-For and, in the same
place from the right or when it is the only one, the value of
X-Forwarded-Proto, -Host and -Port (ADR-012, amendments). The last 8 KiB and the last 32 members of a field are
read. A member out of the grammar or with a parameter named twice, and what a
limit left unread, is an unknown hop. So is a field `ServerRequest` left out for
a character no field may hold: its text is not read, and a client that sends one
makes itself unknown. When it is X-Forwarded-Proto, -Host or -Port, the URI
keeps what it had.
The chain is read from the right past every trusted address; the first
untrusted hop is the client, and a node written as `unknown` or obfuscated
stops the walk with an unknown client. The client's address is the
`client_address` attribute (null when unknown; the peer's when nothing is
forwarded); the scheme (http or https) and the host (a name, IPv4 or an
IPv6 literal, port 1–65535) move the URI, and Host with it; when either
moves, the port is the forwarded one or the scheme's default.

## 16. Client

`HttpClient` sends a PSR-7 request and returns the answer as a PSR-7
response (PSR-18), through PHP's http and https stream wrappers (ADR-013).
The request URI names a host, with http or https, and the version is
HTTP/1.0 or HTTP/1.1, or nothing is sent (1780). Nor is a request whose method,
target, header name or header value is out of the grammar of HTTP, which one of
another PSR-7 package can carry (1780). A Content-Length or a
Transfer-Encoding the request carries is dropped; PHP writes a Content-Length
from the body it sends.

The answer comes back as the server gave it: 4xx and 5xx are responses, a
redirect is returned and not followed, and interim 1xx answers other than 101
are skipped: the first by PHP, the others by the client, which reads at most
64 KiB of header sections itself (1782). `ResponseContent` reads the body into
memory, to the end its header fields frame and no further (RFC 9112 §6.3):

| Answer | Its body |
|---|---|
| to a HEAD; 1xx, 204 or 304 | none |
| Transfer-Encoding: chunked | the chunks up to the last one; the field leaves the response, and so does a Content-Length, which it overrides |
| Content-Length | that many bytes; a length repeated in a list or in several fields is stated once |
| neither | what arrives until the server closes |

No connection, no answer, a read past the timeout or a body that stops before
its end is a network failure (1781). A status line or a field a PSR-7
response cannot hold, two different lengths, a length that is not a decimal
number, a chunk that breaks the coding and a transfer coding other than
chunked are an unparsable response (1782). A body over `maxResponseBytes` is
1783, refused before it is read when the server announced its size; without
the parameter there is no limit (1768 for one below a byte). One timeout
bounds the connection and each read (1767 when it is not positive).

TLS verifies the peer and its name, as PHP does by default, and is TLS 1.2 or
later. Over 1.2 the client offers `TlsConfiguration::RECOMMENDED_CIPHERS`, or
the suites of `cipherList`; null offers PHP's own list. A connection that
failed says why in `$cause`, every reason PHP gave from the first to the last,
without the URL.
