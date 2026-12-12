# ADR-008 — Problem Details: the HTTP Encoding of a Failure

**Status:** Accepted
**Date:** 2026-12-12

## Context

KaririCode Specification ADR-001 (protocol-agnostic error model) decides
that a failure is classified once, by kariricode/exception, and that each
protocol encodes the classification in its own way. ARFA 1.3 puts the
error boundary in the protocol layer (§4.3.2) and gives the encoding to
each protocol's adapter (§7.2, step 13). For HTTP that adapter is this
package: it owns PSR-7 messages, the PSR-15 dispatch and the middleware.

Until now the package had no error boundary. An exception from a handler
left the PSR-15 pipeline and reached whatever ran it; the runtime answers
500 for everything (its ADR-004). Three components wrote their own HTTP
error bodies meanwhile: the ratelimiter (problem details), tenancy (problem
details with `code`) and the authenticator (`{error, message}`). The
framework's draft of a problem-details middleware (its PR #11) was closed in
favour of this package, which reuses its tests.

kariricode/exception 2.1.0 adds `Failure`: category, text for the caller,
component code, field errors, delay and cause.

## Decision

- `Problem\ProblemDetails` encodes a `Failure` as RFC 9457 with
  `type: about:blank`, the status phrase as `title` (§4.2.1), the failure's
  text as `detail`, and three extension members (§3.2): `code` when the
  failure keeps one, `errors` with one `{detail, pointer, code}` per field
  error, the pointer a JSON Pointer in fragment form (RFC 6901 §6), and
  `correlationId` when the caller gives one (Spec §23.6).
- The status is the one Specification ADR-001 sets: Validation 422,
  Protocol 400, NotFound 404, Unauthenticated 401, PermissionDenied 403,
  Conflict 409, ResourceExhausted 429, DeadlineExceeded 504, Runtime 503
  when the delay is known and 500 otherwise, and 500 for Configuration,
  ContainerFailure and a Throwable without a family.
- 429 and 503 carry `Retry-After` when the failure knows its delay
  (RFC 9110 §10.2.3). 401 carries `WWW-Authenticate` with a configured
  challenge, `Bearer` by default, because RFC 9110 §15.5.2 requires one; the
  authenticator's own middleware keeps sending its precise challenge.
- `debug: true` adds the cause's class and message under `debug`. It is off
  by default; enabling it in a production build is the application's error
  (Spec §23.6).
- `Middleware\ProblemDetailsMiddleware` is the error boundary: it catches
  every Throwable from the layers inside, classifies it with `Failure::of()`
  and answers with `ProblemDetails`. A report closure receives each fault of
  the server before the answer is built; a fault the caller can act on is
  an expected outcome and is not reported. A correlate closure gives the ID
  the response quotes.
- The text and the code come from `Failure`, which applies decision 3 of
  Specification ADR-001: no fault of the server shows its message or its
  code (CWE-209).

## Consequences

- An exception answers here what it answers on every other protocol; the
  same `NotFound` that was a 500 through the runtime is a 404.
- The package requires kariricode/exception `^2.1`, and through it
  kariricode/contract `^2.14.1`.
- The three components that write their own bodies can answer through
  `ProblemDetails`, or throw and let the middleware answer; each decides in
  its own minor.
- Messages of client faults reach the client as they are written; the
  Spec's rule E-047 (never repeat the rejected value) is what keeps them
  safe, and kariricode/exception neutralises control characters.

## Alternatives Considered

- **Keep the middleware in the framework (its PR #11):** every application
  without the framework would rebuild it, and the HTTP encoding would live
  outside the HTTP package that ARFA §7.2 gives it to.
- **Map the families here, without `Failure`:** a second classification,
  which drifts from gRPC's and GraphQL's; the PSR-11 rule and the
  `ClientSafe` text would be repeated.
- **PSR-17 factories as constructor arguments:** this package owns its
  messages, as its other middleware do, so the factories would only add
  configuration.
- **Report every failure:** client faults are expected and would flood the
  logs; a deployment that wants them adds a middleware that logs them.

## References

- IETF RFC 9457, Problem Details for HTTP APIs, §3, §3.2 and §4.2.1.
- IETF RFC 9110 §10.2.3 (Retry-After), §11.6.1 (WWW-Authenticate) and §15.
- IETF RFC 6901, JavaScript Object Notation (JSON) Pointer, §6.
- KaririCode Specification ADR-001; KaririCode Spec V4.3.3 §23.6;
  ARFA 1.3 §4.3.2 and §7.2.
- kariricode/exception ADR-005 (`Category`, `Failure`); kariricode/contract
  ADR-011.
- OWASP ASVS 5.0 V16.5.1; MITRE CWE-209.
