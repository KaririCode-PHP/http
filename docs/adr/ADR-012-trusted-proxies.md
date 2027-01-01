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

## Amendment — a proxy that writes one family of fields (2026-12-28)

Forwarded wins when both are present, and a proxy often writes X-Forwarded-*
only: nginx passes on every field it is not told to set. A field no proxy in
front of the application writes says nothing the application can trust, so the
middleware must know which family the proxies write. The README asked the proxy
to overwrite the X-Forwarded fields only.

- `forwarded: false` ignores Forwarded. What to pass follows from what the
  proxies in front of the application write (OWASP ASVS 5.0 V4.1.3):

  | The proxies write | Options |
  |---|---|
  | Forwarded | none, the default |
  | X-Forwarded-* only | `legacyHeaders: true, forwarded: false` |
  | both, or some of each | `legacyHeaders: true`; the edge proxy overwrites or removes both families |

- The default does not change in 6.x: a caller with `legacyHeaders: true`
  whose proxies write both would read other fields. A next major should ask for
  one family and read only that one.
- The edge proxy also drops field names with an underscore: PHP reads
  `X_Forwarded_For` as `X-Forwarded-For` (RFC 9110 §17.10; ADR-007, amendment).

## Amendment — the fields are read from their end (2026-12-28)

A proxy adds its entry at the end of a field, so the end is what can be
believed, and what stands before it may be the client's.

- The last 8 KiB and the last 32 members of a field are read, from the right.
  What a client sent before the entries of the proxies changes neither how they
  read nor the result, unless it holds a character no field may hold (below).
- A member out of the grammar, or what a limit left unread, is an unknown hop
  and ends the walk as `unknown` does: `client_address` is null. The peer is the
  client only when no field forwards anything.
- `ServerRequest` leaves out a header field with a character no field may hold.
  A forwarded field left out that way is one unknown hop, and its text is not
  read from the server parameters: the application may have removed the field
  itself, and the middleware cannot tell the two apart. A client can make itself
  unknown this way, never somebody else. X-Forwarded-Proto, -Host or -Port left
  out that way moves nothing.
- X-Forwarded-Proto, -Host and -Port give the value in the same place from the
  right as the address, or their only value. When there are several and none in
  that place, the URI keeps what it had.

This replaces the second and the third point of the decision where they differ.

Two limits stay. A proxy that adds to X-Forwarded-For and passes
X-Forwarded-Host on as it came shifts the places, and a value a client wrote
may stand in the one that is read: have each proxy add to all of them, or the
one nearest the application overwrite them. A client whose own address is in a
listed range is read as a proxy, so its fields are believed.

## Amendment — 6.3.0 (2026-12-28)

The amendment above narrows what the middleware believes within 6.x: a chain
that it cannot read has an unknown client, and X-Forwarded-Proto, -Host and
-Port count in one place only. KaririCode Specification 4.11.0 §32.3 does not
allow that within a major version, and makes no exception for security. It is
therefore an exception of this package, and the README names it under
*Compatibility*. It does not wait for 7.0, because rate limits and access rules
rest on the address of the client. There is no way back: an application gives a
null address no access, and each proxy overwrites those fields or adds to all of
them.

## Amendment — one family of fields (2027-01-01)

With two flags, `legacyHeaders: true` alone read both families, and a client
could then choose which one counted by sending a Forwarded that no proxy wrote.

- From 7.0.0 the constructor takes `ForwardingFields`, `Forwarded` (the default)
  or `XForwarded`, and reads only that family. An empty field of it does not
  make the other one count.
- Proxies that write some of each agree on one at the edge. Reading both needs
  an edge proxy that owns both, which the middleware cannot check.
- A listed IPv4 range also holds the IPv4-mapped IPv6 form of its addresses
  (ADR-007, amendment), for the peer and for the hops.

## Consequences

- Rate limits, routes bound to a host and absolute links see the client,
  and the same request from an untrusted peer sees nothing of the fields.
- X-Forwarded-Proto and -Host are trusted as the proxies wrote them. A proxy
  may overwrite them, as nginx does when told to, or add to them, as Apache
  httpd's mod_proxy does with X-Forwarded-Host.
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
- RFC 9110, HTTP Semantics, §7.2 (Host) and §17.10 (application handling of
  field names): https://www.rfc-editor.org/rfc/rfc9110
- OWASP ASVS 5.0, V4.1.3.
- ADR-007 (client-certificate trust).
