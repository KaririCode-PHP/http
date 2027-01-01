# ADR-007 — Client-Certificate Trust: Believe Only What the Client Cannot Write

**Status:** Accepted
**Date:** 2026-11-27

## Context

With mutual TLS, the TLS layer verifies the client's certificate and the
application reads the result. PHP never sees the handshake when a web server
or a reverse proxy terminates TLS: the web server exports `SSL_CLIENT_*`
variables, and a proxy forwards headers such as `X-SSL-Client-Verify` and
`X-SSL-Client-DN`.

The reviewed 4.0 read those headers from every request. Any client could send
`X-SSL-Client-DN: CN=admin` and be treated as authenticated; a missing
`X-SSL-Client-Verify` counted as success; a certificate without a fingerprint
passed fingerprint pinning; `CN` was read with a regular expression, so
`O=a\,CN=admin` yielded `admin`; dates went through `new \DateTimeImmutable()`,
which accepts `now` and `+10 years`, and unknown dates became 1970, so a
certificate with an invalid date never expired.

## Decision

- Two sources only. The web server's variables (`SSL_CLIENT_VERIFY` and the
  other `SSL_CLIENT_*` parameters) count always. The `X-SSL-Client-*` headers
  count only when the TCP peer (`REMOTE_ADDR`) is one of
  `TlsConfiguration::$trustedProxies` (addresses or CIDR ranges, compared as
  packed bytes by `NetworkRange`); when the server variables are present they
  win.
- From any other peer the `X-SSL-Client-*` headers are removed before the
  request goes on, so no handler can read a forged value.
- Verification must read `SUCCESS`. `NONE` or nothing means no certificate
  (403 when required, passed through otherwise); `FAILED`, `GENEROUS` or any
  other value is a failed verification (403 in every mode).
- With pinned fingerprints, a certificate without a fingerprint is refused;
  fingerprints compare hex digits only, with `hash_equals()`. When the PEM is
  available and ext-openssl is loaded, the fingerprint is computed from it
  instead of taken from a header.
- `DistinguishedName` reads RFC 4514 strings with escapes, quotes and
  multi-valued RDNs, and the OpenSSL one-line form; an escaped separator stays
  inside its value.
- Dates are read only in the formats servers write (OpenSSL's
  `Nov 27 12:00:00 2027 GMT`, ISO 8601); anything else stays unknown. The
  validity period is checked against an injected PSR-20 clock when a date is
  known.
- The verified certificate goes into the request attribute
  `client_certificate`; refusals are 403 with a JSON body.

## Amendment — what the proxy must own (2026-12-28)

Once the peer is trusted, every header counts on its own, and one the proxy
does not write is the client's, so the checks hold only when the proxy owns
every one of them. The documents said that the proxy overwrites "the headers",
not which ones (OWASP ASVS 5.0 V4.1.3).

- On every request the proxy sets or removes all of these:
  `X-SSL-Client-Verify`, `X-SSL-Client-DN`, `X-SSL-Client-Issuer`,
  `X-SSL-Client-Serial`, `X-SSL-Client-SHA256`, `X-SSL-Client-Fingerprint`,
  `X-SSL-Client-Cert`, `X-SSL-Client-NotBefore`, `X-SSL-Client-NotAfter`,
  `X-Client-DN` and `X-Client-Issuer-DN`.
- It drops field names with an underscore. PHP keeps a field under its name
  with hyphens written as underscores, so `X_SSL_Client_DN` and
  `X-SSL-Client-DN` are one variable, and the last one wins (RFC 9110
  §17.10). nginx drops them unless `underscores_in_headers` is on.
- Pins are SHA-256 fingerprints. `X-SSL-Client-Fingerprint` holds what the
  proxy writes, and the `$ssl_client_fingerprint` of nginx is SHA-1, which
  ASVS 5.0 lists as legacy. When the proxy forwards the certificate
  (`$ssl_client_escaped_cert`), the package computes SHA-256 from it.
- The code does not change in 6.x: a deployment that pins SHA-1 values, or a
  fingerprint without its certificate, works today. Refusing both is a
  question for the next major.

## Amendment — only SHA-256, and only from the certificate (2027-01-01)

The two points the last amendment left to the next major, 7.0.0:

- `TlsConfiguration` refuses a pin that is not a SHA-256 digest (HTTP_1769,
  `InvalidFingerprintException`): 64 hexadecimal digits, with or without colons
  or spaces between the bytes.
- A fingerprint is computed from the certificate and never read from
  `X-SSL-Client-SHA256` or `X-SSL-Client-Fingerprint`, whose algorithm the
  package cannot know. With pins, a proxy forwards `X-SSL-Client-Cert` and PHP
  has ext-openssl; without either, the certificate is refused.
- `NetworkRange` compares the last 4 bytes of an IPv4-mapped IPv6 address with
  an IPv4 range, as a server that listens on both families reports an IPv4 peer
  as `::ffff:10.0.0.5` (RFC 4291 §2.5.5.2). It is the same host on the same
  connection, so the range that lists it lists both forms. Other embeddings,
  such as `64:ff9b::/96`, are other networks and stay out.

## Consequences

- Without trusted proxies, only TLS terminated by the web server counts; a
  deployment behind a proxy must list it, and the proxy must overwrite the
  headers it forwards.
- The DN allow-list compares the subject string exactly, in the format the
  server reports (RFC 4514 for nginx, the one-line form for Apache by
  default).
- A certificate with unknown dates passes the validity check; the TLS layer
  already checked them during the handshake.
- `commonName()` and `organization()` trim spaces at either end of a value,
  escaped or not.

## Alternatives Considered

- **Trust the headers from everyone.** Rejected: that is the vulnerability.
- **Trust `X-Forwarded-For` to find the peer.** Rejected: it is another header
  the client writes; `REMOTE_ADDR` is the TCP peer the server saw.
- **Parse DNs with regular expressions.** Rejected: escapes and quotes make
  the grammar context-sensitive.

## References

- RFC 8446 §4.4.2 (client Certificate); RFC 5280; RFC 4514; RFC 4632 (CIDR).
- RFC 9110 §17.10 (application handling of field names).
- Apache mod_ssl environment variables; nginx ngx_http_ssl_module
  (`$ssl_client_verify`, `$ssl_client_escaped_cert`).
- OWASP Transport Layer Security Cheat Sheet; OWASP ASVS 5.0 V4.1.3 and
  Appendix C; CWE-290 (authentication bypass by spoofing).
- PSR-20 (Clock).
