# ADR-013 — HttpClient: PSR-18 over PHP's Stream Wrappers

**Status:** Accepted
**Date:** 2026-12-21

## Context

kariricode/observability sends OTLP through any PSR-18 client, and its
tests needed one: they pulled `psr/http-client` and `nyholm/psr7`, while the
ecosystem keeps its development dependencies to KaririCode packages. No
KaririCode package implemented PSR-18.

## Decision

`HttpClient` implements PSR-18 on PHP's http and https stream wrappers
(SPEC-001 §16).

- The request URI names a host, the scheme is http or https and the version
  HTTP/1.0 or HTTP/1.1; otherwise nothing is sent (1780). A Content-Length the
  request carries is dropped, and PHP writes one from the body it sends.
- The answer comes back as the server gave it: 4xx and 5xx are responses, a
  redirect is returned and not followed, and interim 1xx answers other than 101
  are skipped. The body is read to the end and kept in memory.
- No connection, no answer, a read past the timeout or a body shorter than
  its Content-Length is a network failure (1781, NetworkExceptionInterface).
  A status line or a field a PSR-7 response cannot hold is an unparsable
  response (1782). The reason PHP gives for a failed connection is typed data
  with the URL cut off, since a URL may carry credentials.
- One timeout bounds the connection and each read (1767 when it is not
  positive). TLS keeps PHP's defaults: the peer and its name are verified.

## Amendment — one framing, and a limit (2026-12-28)

The first version left the end of a body to PHP. Measured against a server
that writes raw bytes, PHP 8.4.21 returns a chunked body cut before its last
chunk as if it were complete, passes a malformed chunk through as content and
reads on past a Content-Length, so a second answer on the connection joins the
first. Only a body shorter than one Content-Length was refused.

- `ResponseContent` reads the body itself, with PHP's `auto_decode` off: up to
  the last chunk, else up to the Content-Length, else until the server closes
  (RFC 9112 §6.3). It reads no further, and the client closes the connection.
- A body that stops earlier is a network failure (1781). Two different
  lengths, a length that is not a decimal number, a chunk that breaks the
  coding and a transfer coding other than chunked have no single reading and
  are refused (1782): a proxy on the way may have read them another way (OWASP
  ASVS 5.0 V4.2.1).
- The response describes the body it holds: Transfer-Encoding is gone, with
  the Content-Length it overrode, and a repeated length is stated once.
- The request has one framing too. A Transfer-Encoding the caller wrote is
  dropped like a Content-Length: PHP sent it next to its own Content-Length,
  around a body that was not in chunks.
- `maxResponseBytes` bounds the body that is kept (1783; 1768 for a limit
  below one byte). A Content-Length or a chunk size over it is refused before
  the bytes are read. Without it there is no limit, as before: set it for a
  server the application does not control.
- The failure of a connection keeps every reason PHP gave, first to last. PHP
  names the certificate or the protocol first and ends with "operation
  failed", the only one that was kept.

Two limits stay. An answer with neither Content-Length nor chunks ends where
the connection does, and PHP reports neither the reset of a plain connection
nor a TLS connection closed without its closure alert (RFC 9112 §9.8), so its
end cannot be proved. The timeout bounds each wait, not the whole call: a
server that sends one byte at a time holds the client for as long as the
SAPI lets the request run.

## Amendment — TLS 1.2 or later (2026-12-28)

"TLS keeps PHP's defaults" above no longer holds for the protocol. PHP 8.4
asks OpenSSL for TLS 1.0 or later, over the MinProtocol of openssl.cnf, so
only the security level of the system kept the old protocols out; with that
level at 0 the client accepted TLS 1.0 and 1.1.

- The client asks for TLS 1.2 or later (RFC 8996; OWASP ASVS 5.0 V12.1.1),
  and so do the server options of `TlsConfiguration::toStreamContextOptions()`.
  The two ends still take the latest protocol both speak. There is no way
  back to an older one.
- `cipherList` names the TLS 1.2 suites the client offers. PHP offered its own
  list, over the one of openssl.cnf, and nothing could change it. A list
  OpenSSL finds no suite in fails the connection (1781).
- PHP has no option for the suites of TLS 1.3, so OpenSSL's apply: AES-GCM
  and ChaCha20-Poly1305. For the same reason a PHP stream ignores the
  `$cipherSuites` of `TlsConfiguration`.

## Amendment — the suites of TLS 1.2 (2026-12-28)

With OpenSSL 3.0.13, PHP's list offers 74 suites, among them static RSA,
which has no forward secrecy, CBC with SHA-1, and AES-CCM-8, which OWASP ASVS
5.0 disallows (Appendix C). The server chooses, so what a connection used was
up to the server.

- `TlsConfiguration::RECOMMENDED_CIPHERS` is what the client offers and what
  the server options accept: the four suites RFC 9325 §4.2 recommends and the
  two with ChaCha20-Poly1305, the strongest first (OWASP ASVS 5.0 V12.1.2).
- A server that has none of them is now a failed connection (1781). `cipherList`
  names its suites for the client that talks to it, and null offers PHP's list
  as before.
- On the server side, a client that has none of them is refused. Null means the
  recommended suites there: `withCipherList()` names others, and
  `OPENSSL_DEFAULT_STREAM_CIPHERS` is PHP's list.
- On a PHP built to follow the policy of the system, as in Fedora and RHEL,
  the list replaces that policy for TLS 1.2; `PROFILE=SYSTEM` gives it back.

## Amendment — the request is checked, and the final answer is found (2026-12-28)

- PSR-18 takes the request of any package, and PHP writes its method and its
  header lines as they are. The client checks the method, the target, the names
  and the values with `HttpGrammar`, the grammar its own messages keep (ADR-005),
  and refuses the request before it connects (1780). It leaves out the framing
  fields by name, whatever the request does with `withoutHeader()`.
- PHP skips one interim answer, and a server may send several (RFC 9110 §15.2),
  such as 100 and then 103. The client reads on to the final one. A 101 is final.
  The header sections it reads after PHP's take at most 64 KiB together (1782),
  and one that stops before its empty line is no answer (1781).
- Warnings and notices of PHP's stream layer end a read as a failure (1781).
  Other errors, such as a deprecation an autoloader raises meanwhile, do not.

## Amendment — 6.3.0 (2026-12-28)

The four amendments above narrow what 6.2 accepted: a request out of the
grammar of HTTP is not sent (1780), an answer that is cut short or has no single
reading is not returned (1781, 1782), and a connection without TLS 1.2 or
without a suite of `RECOMMENDED_CIPHERS` fails. KaririCode Specification 4.11.0
§32.3 does not allow that within a major version, and makes no exception for
security. These are therefore exceptions of this package, and the README names
them under *Compatibility*. They do not wait for 7.0, because until then a
caller could take part of an answer for the whole, and a connection could use a
protocol that RFC 8996 deprecates. Only the suites have a way back: `cipherList`
for the client, `withCipherList()` for the server options.

## Consequences

- `psr/http-client` ^1.0 joins the runtime requirements, and the package
  provides `psr/http-client-implementation`.
- Limits: the whole body is in memory; no HTTP/2, proxy setting or connection
  reuse; a body sent without Content-Type goes out as
  application/x-www-form-urlencoded, PHP's default; PHP takes the target from the
  URL, so only a path with its query can be sent, and any other form, such as the
  `*` of `OPTIONS *`, is refused (1780); PHP reads the header section of an answer
  whole, so only `memory_limit` bounds it.
- Codes 1780–1789 are the client's block.

## Amendment — 7.0.0 (2027-01-01): an answer that cannot be read is a failure of the dependency

`UnparsableResponseException` (1782) was a `Protocol` failure, the family of the
grammar that a request carries (ADR-009). `ProblemDetails` answers that family
with 400, loggers skip it and a queue does not run the job again, so a broken
answer of a supplier became a mistake of our own client. It is a `Runtime`
failure now, like the other three that the network gives the client (1781, 1783).
It stays a `ClientException` and the `ClientExceptionInterface` of PSR-18. The
marker that it loses is a break, which 7.0.0 carries.

## Alternatives Considered

- ext-curl: an extension the package would have to require or probe for.
- Raw sockets with a parser of our own: it would redo the header section, the
  interim answers and the TLS that PHP already does. The chunked decoding is
  ours since the amendment above, because PHP's gives no error.

## References

- PSR-18: https://www.php-fig.org/psr/psr-18/
- RFC 9110 §15 and RFC 9112 §6 (status codes, message body length).
- RFC 9112 §7.1, §8 and §9.8 (chunked, incomplete messages, TLS closure).
- RFC 8996 (TLS 1.0 and 1.1 are deprecated); RFC 9325 §4.2 (suites).
- SPEC-001 §14 and §16; ADR-003, ADR-009.
