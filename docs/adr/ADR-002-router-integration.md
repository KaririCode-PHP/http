# ADR-002 — Router Integration, Fail-Closed Middleware and Handler Results

**Status:** Accepted
**Date:** 2026-11-27 (first written 2026-03-03)

## Context

kariricode/router matches a method and a path and knows nothing of PSR-7
(its ADR-002). An HTTP application needs the opposite direction too: a PSR-15
handler that asks the router, runs the matched route's middleware and calls
its handler. Route middleware is named in the route table (`'auth'`,
`'throttle'`) and has to be turned into objects at dispatch time.

The reviewed 4.0 resolved names through a container and skipped any name that
did not resolve to a PSR-15 middleware. A typo in a route table, or a service
missing from a container, removed authentication from that route without a
trace. It also described a PSR-11 dependency the code did not have.

## Decision

- `HttpNormalizer` implements the router's `RequestNormalizer`: it reads the
  method (upper-cased) and the path (`/` when empty) of a PSR-7 server request
  and keeps the request as `original`. Anything else is a programming error
  (1711).
- `RouterRequestHandler` takes the router and one `Closure` resolver. It
  matches the request, answers 404 or 405 (with `Allow`) as JSON, adds the
  route parameters and `_route` as request attributes, and runs the global
  middleware (`pipe()`), then the route's middleware, in front of the handler.
- Every middleware name goes through the resolver. A result that is not a
  `MiddlewareInterface` throws `InvalidConfigurationException` 1766: the
  request fails instead of running without its guard.
- `CallableHandler` adapts a route handler: a response passes through, `null`
  is 204, a string is an HTML page, an array or object is JSON, any other
  scalar is text; a value that is not callable is a 500.
- `TrailingSlashMiddleware` removes trailing slashes before routing: GET and
  HEAD get a 301 to the trimmed path, other methods continue with the path
  rewritten. The Location is a path, never a URI, so it names no host.

## Amendment — kariricode/router 4.2 (2026-12-07)

- The handler passes `new MatchContext($uri->getHost(), $uri->getScheme())`
  to `match()`. Router 4.2 matches a route bound to a host or a scheme only
  when the context meets it, so without the context such routes never
  matched here (router ADR-005).
- A result with `redirectTo` answers 301 for GET and HEAD and 308 for the
  rest, with the query string, and runs neither middleware nor handler
  (router ADR-006). The target is a path: the router collapses leading
  slashes, and `Uri` keeps a backslash percent-encoded.
- A result with `isFallback` runs the fallback route like any other and
  answers 404.

## Amendment — leading slashes (2026-12-23)

- After 6.0.2 the router matches the path as given: `//x` is not `/x`, and
  `TrailingSlashPolicy::Redirect` gives no redirect for a path that starts
  with `//` (router ADR-006, second amendment). This replaces "the router
  collapses leading slashes" above; the Location still never names a host.
- `TrailingSlashMiddleware` follows the same rule when it rewrites: it
  removes trailing slashes only, so `//admin/` continues as `//admin`. It
  used to continue as `/admin`, a path that a middleware in front of it,
  deciding by the path, had not seen. In a redirect the leading slashes
  still collapse: the client sends a new request, which every middleware
  sees.

## Amendment — 6.3.0 (2026-12-28)

`TrailingSlashMiddleware` follows the rule above since 6.3.0: a path with extra
slashes at its start, which 6.2 rewrote to a route, is now a 404. KaririCode
Specification 4.11.0 §32.3 does not allow a minor version to narrow what it
accepts, and makes no exception for security. It is therefore an exception of
this package, and the README names it under *Compatibility*. It does not wait
for 7.0, so that every middleware and the router decide by the same path. An
application whose clients send such paths collapses the slashes in a middleware
that runs before every other one.

## Consequences

- The router stays free of PSR-7; only `src/Integration` imports it, and the
  conformance suite checks that.
- A wiring mistake shows on the first request, as an exception with code 1766
  naming the middleware, instead of a silently weaker route.
- The resolver is plain PHP: a container lookup, a `match`, or a map.
- Global middleware runs for matched routes only. CORS preflights for paths
  without an OPTIONS route need a `MiddlewareDispatcher` in front of the
  router handler.
- A string result is sent as HTML as given; the handler escapes what it
  interpolates.

## Alternatives Considered

- **Skip middleware that does not resolve.** Rejected: a security control
  must not disappear because of a typo.
- **Depend on PSR-11.** Rejected: one closure covers containers and simpler
  setups without a new dependency.
- **Absolute Location headers in the trailing-slash redirect.** Rejected: the
  host would come from the Host header, which the client controls.

## References

- kariricode/router ADR-002 (RequestNormalizer) and its `Router` contract.
- PSR-15: https://www.php-fig.org/psr/psr-15/
- RFC 9110 §15.5.5 (404), §15.5.6 (405 and Allow), §15.4.2 (301), §10.2.2
  (Location).
- OWASP Unvalidated Redirects and Forwards Cheat Sheet.
