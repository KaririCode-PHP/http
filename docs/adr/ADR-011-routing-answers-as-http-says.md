# ADR-011 — Routing Answers as HTTP Says: Problem Details, OPTIONS and HEAD

**Status:** Accepted
**Date:** 2026-12-18

## Context

`RouterRequestHandler` answered a path it did not know with
`{"error": "Not Found", "status": 404}` as `application/json`, and a method
the path did not take the same way with 405. Every other failure of the
pipeline is RFC 9457 problem details since ADR-008, and so are the rate
limiter's, the tenant's and kariricode/rest-api's: a client of one API read
two shapes of error, and the 404 and 405 were the ones without a `code`.
`ProblemDetails` could not write them, because it chooses the status by the
failure's category and the router's 405 is a `NotFound`.

The handler also left two answers of RFC 9110 to the application. An
OPTIONS request for a path without an OPTIONS route was a 405, although
OPTIONS asks what the path takes (§9.3.7), and the Allow of a 405 did not
list it. A response to HEAD carried the content a handler wrote for GET,
which §9.3.2 forbids; the server in front usually drops it, but nothing in
the package said so or checked it. RFC 5789 §3.1 asks that the answer to
OPTIONS name the patch formats a path takes, in Accept-Patch.

## Decision

- `ProblemDetails::encodeAs()` writes the body and the headers of
  `encode()` with a status the caller chooses, for the statuses a category
  cannot name: 405 here, and 406, 412, 415 or 428 at the conventions of a
  REST API. `encode()` delegates to it with the category's status.
- `RouterRequestHandler` answers 404 and 405 through `encodeAs()`, with the
  text and the code `Failure` gives the router's exception (`RO_5010`,
  `RO_5011`), so they carry what every other problem carries. A
  `ProblemDetails` can be given to the constructor; the default writes no
  debug member.
- An OPTIONS request for a path that has no OPTIONS route is 204 with Allow.
  Allow lists OPTIONS after the methods the path takes, in a 405 too,
  because the handler now answers it. Given `acceptPatch`, the media types
  of the patch documents the application reads, the 204 of a path that takes
  PATCH carries them in Accept-Patch. An entry that is not field content, or
  that holds a comma, is refused with 1701 when the handler is built.
- A response to HEAD leaves the handler without content. When the handler
  did not set Content-Length and the size of the content is known and not
  zero, the response carries that size, which is what GET would send
  (§8.6); a 204 or an empty body gets no length.
- The answers stay in the handler, next to the router's exceptions, and do
  not run the global middleware, as the 404 and 405 never did.

## Consequences

- A client reads one error format from the whole pipeline; the 404 and 405
  bodies change from `{"error", "status"}` to problem details, which a
  client that parsed `error` must follow (the changelog says so).
- Allow is longer by one method; an application that registered its own
  OPTIONS route keeps answering it, and OPTIONS is listed once.
- HEAD is correct whatever server or runtime carries the response, at the
  cost of one copy of the response with an empty body.
- The constructor gains two optional parameters; existing calls do not
  change.

## Alternatives Considered

- **Throw the router's exceptions to the error boundary:** the boundary
  answers by category, so the 405 would be a 404 and lose Allow.
- **A status table in `ProblemDetails` keyed by exception class:** it would
  import the router into the core of the package, which only
  `src/Integration` may do.
- **Leave HEAD to the server:** most servers drop the content, but a
  runtime that writes the response itself does not, and the package could
  not test it.
- **Answer OPTIONS in the router:** the router returns matches and knows no
  responses (its ADR-002).

## References

- RFC 9110, HTTP Semantics, §8.6, §9.3.2, §9.3.7, §10.2.1 and §15.5.6:
  https://www.rfc-editor.org/rfc/rfc9110
- RFC 5789, PATCH Method for HTTP, §3.1: https://www.rfc-editor.org/rfc/rfc5789
- RFC 9457, Problem Details for HTTP APIs: https://www.rfc-editor.org/rfc/rfc9457
- ADR-002 (router integration), ADR-008 (problem details).
