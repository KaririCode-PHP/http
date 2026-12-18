# ADR-010 — Instruction Lanes for the Request Path

**Status:** Accepted
**Date:** 2026-12-18

## Context

Specification 4.8.1 §13.4 (errata E-078) asks a component on the request
path, whose code an application runs for every request it serves, to keep
its speed with instruction lanes for its hot operations, whether or not it
states a performance number; it names HTTP messages and middleware dispatch.
Every request an application built on this package serves becomes a
`ServerRequest`, passes a `MiddlewareDispatcher` and leaves as a `Response`.
Http 5.0.0 declared no benchmark.

## Decision

- Two lanes, declared in `devkit.php` under `performance.benchmarks` and run
  by `composer perf-cachegrind` (`kcode perf:cachegrind`, Valgrind), in the
  `opcache` and `jit` modes, with a tolerance of 1%:
  - `http-message` (`tools/quality/lane-message.php`): a pass builds 1,000
    server requests as `ServerRequest::fromGlobals()` does, from 11 header
    fields, a query and two cookies, reads them, adds a route attribute, and
    answers each with a JSON response of two header fields and a body.
  - `http-dispatch` (`tools/quality/lane-dispatch.php`): a pass dispatches
    1,000 requests through six middlewares (the problem-details boundary,
    CORS, the trailing-slash redirect and three of the application) in front
    of a handler; one in twenty is a preflight, one in ten a redirect.
- Each lane checks the totals of what it built and fails when they differ,
  so a change that skips work cannot pass for a faster one (E-094).
- `tools/quality/devkit-instructions.json` holds the baseline, written by one
  run on PHP 8.4.28 with `opcache.file_update_protection=0` and changed only
  by a reviewed commit. The first counts: `http-message` 193,372,345
  instructions per pass with OPcache and 144,784,790 under the JIT, about
  193,000 per request and response; `http-dispatch` 71,625,242 and 56,188,594,
  about 72,000 per dispatched request.

## Consequences

- A change that makes a message or a dispatch more than 1% more expensive
  fails the gate; one that makes it cheaper moves the baseline in a reviewed
  commit.
- The counts are evidence for the package's own speed, not a performance
  claim: the README states no number (§17.4).
- CI does not run Valgrind; the quality record states the lanes of a local
  run on the PHP build of the baseline.

## Alternatives Considered

- **A time check.** On a shared machine it raised false alarms and missed
  real regressions of 2 to 5% (E-078). Rejected.
- **One lane for the whole cycle.** A regression of the dispatcher and one of
  the messages would mix; two lanes name the part that moved. Rejected.

## References

- KaririCode Specification 4.8.1 §13.4, errata E-078, E-094
- KaririCode Devkit 1.9.0, `perf:cachegrind`
- ADR-001 (PSR messages), ADR-002 (dispatch and routing)
