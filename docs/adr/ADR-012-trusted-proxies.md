# ADR-012 — Trusted Proxies: Forwarded Read from the Right

**Status:** Accepted
**Date:** 2026-12-18

## Context

Behind a load balancer or a TLS terminator, the request PHP receives comes
from the proxy: REMOTE_ADDR is the proxy's, the scheme is often http and
the port an internal one. `ServerRequest` reads the scheme from the server
and never from X-Forwarded-* (§6), on purpose: from a client, those fields
are words anyone can write. The rest of the ecosystem still needs what the
proxy saw. The router binds routes to a host and a scheme through
`MatchContext`; links built from the request need the scheme and host the
client used; kariricode/rate-limiter keys quotas by client address and asks
for "a trusted-proxy resolver" that did not exist. The package trusted
proxies only for the client-certificate headers (ADR-007).

RFC 7239 defines Forwarded, a list with one element per proxy, each with
the node it received the request from (`for`), the scheme (`proto`) and the
Host (`host`). Proxies that predate it send X-Forwarded-For, a list of
addresses, and X-Forwarded-Proto, -Host and -Port, single values with no
standard.

## Decision

- `TrustedProxyMiddleware` takes the addresses and CIDR ranges of the
  proxies in front of the application, read by `NetworkRange` as ADR-007
  reads them; an entry that is neither is refused with 1763. It reads the
  forwarded fields only when REMOTE_ADDR is one of them.
- `ForwardedHops` (`@internal`) reads Forwarded, or, with `legacyHeaders`,
  X-Forwarded-For and the first value of X-Forwarded-Proto, -Host and -Port.
  Forwarded wins when both are present. A field longer than 8 KiB, with more
  than 32 hops, a parameter out of the grammar or a parameter named twice in
  one element gives no hops, so a malformed value moves nothing.
- The chain is read from the right, past every hop whose address is
  trusted; the first that is not trusted is the client, and its element
  gives the scheme and the host the client asked for. A node written as
  `unknown` or obfuscated stops the walk with an unknown client. A client
  that writes entries of its own only adds them to the left of that point.
- The client's address goes to the `client_address` attribute, null when
  the proxies did not know it; the scheme (http or https only) and the host
  (a name, an IPv4 address or an IPv6 literal, with a port from 1 to 65535)
  go to the URI and through it to Host. When either moves, the port is the
  forwarded one or the scheme's default: the internal port does not hold for
  the client.

## Consequences

- Rate limits, routes bound to a host and absolute links see the client,
  and the same request from an untrusted peer sees nothing of the fields.
- X-Forwarded-Proto and -Host are trusted as the edge proxy wrote them; the
  README asks that the edge proxy overwrite them, which is the convention
  of the proxies that send them.
- One more middleware for the Transport slot of kariricode/framework, in
  front of the rate limiter.

## Alternatives Considered

- **Read the leftmost address:** the client writes it; a forged chain would
  pick its own address and a fresh quota.
- **Rewrite REMOTE_ADDR in the server parameters:** PSR-7 server
  parameters describe what the SAPI received; an attribute says where the
  value came from.
- **Trust the fields from any peer:** every client could claim any address
  and any host.

## References

- RFC 7239, Forwarded HTTP Extension, §4, §5.2–§5.4, §6 and §8.1:
  https://www.rfc-editor.org/rfc/rfc7239
- RFC 9110, HTTP Semantics, §7.2 (Host): https://www.rfc-editor.org/rfc/rfc9110
- OWASP ASVS 5.0, V4.1.3.
- ADR-007 (client-certificate trust).
