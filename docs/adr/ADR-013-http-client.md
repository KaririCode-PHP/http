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
  redirect is returned and not followed, and PHP skips interim 1xx answers.
  The body is read to the end and kept in memory.
- No connection, no answer, a read past the timeout or a body shorter than
  its Content-Length is a network failure (1781, NetworkExceptionInterface).
  A status line or a field a PSR-7 response cannot hold is an unparsable
  response (1782). The reason PHP gives for a failed connection is typed data
  with the URL cut off, since a URL may carry credentials.
- One timeout bounds the connection and each read (1767 when it is not
  positive). TLS keeps PHP's defaults: the peer and its name are verified.

## Consequences

- `psr/http-client` ^1.0 joins the runtime requirements, and the package
  provides `psr/http-client-implementation`.
- Limits: the whole body is in memory; no HTTP/2, proxy setting or connection
  reuse; a body sent without Content-Type goes out as
  application/x-www-form-urlencoded, PHP's default.
- Codes 1780–1789 are the client's block.

## Alternatives Considered

- ext-curl: an extension the package would have to require or probe for.
- Raw sockets with a parser of our own: it would redo the chunked decoding,
  the interim answers and the TLS that PHP already does.

## References

- PSR-18: https://www.php-fig.org/psr/psr-18/
- RFC 9110 §15 and RFC 9112 §6 (status codes, message body length).
- SPEC-001 §14 and §16; ADR-003, ADR-009.
