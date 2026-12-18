# ADR-009 — One Class per Failure

**Status:** Accepted
**Date:** 2026-12-18

## Context

Specification 4.8.1 §8.4 (errata E-073 … E-076) settles the shape of a
failure: each failure a component raises is a `final` class on the base of
its family; its private constructor fixes the code; each public static named
constructor states one rule and takes no text from its caller; what a
handler needs is typed data. The family follows who can fix the failure: the
grammar a request carries is `Protocol`, a call that breaks a component's API
is `Configuration`, a dependency that failed is `Runtime` (E-075, E-076).

Http 5.0.0 kept six classes (ADR-003) for 34 codes. `InvalidMessageException`
carried 13 codes and `InvalidConfigurationException` 7, and their families
mixed who fixes the failure: a header name that is not a token, sent by a
client, was `Validation` like a status code of 999 that the application
passed; a stream read after `detach()` was `Runtime` like a full disk.
`ProblemDetails` answered the first with 422 though the request was
malformed, and the second as a failure that a later call may cure. Three
messages repeated a value the configuration gave (a CORS origin, a trusted
proxy, a file mode).

## Decision

- **One final class per code.** Each `HttpCode` case has its own final class
  whose private constructor fixes the code, built only by its named
  constructors (34 classes, 38 named constructors; the README lists them).
  `StreamException::operationFailed($operation)` becomes five named
  constructors of `StreamOperationFailedException`, one per operation.
- **The 5.x names become abstract bases.** PSR-7 asks for
  `\InvalidArgumentException` (message and URI arguments) and
  `\RuntimeException` (streams, uploaded files). `InvalidMessageException`,
  `InvalidUriException` and `InvalidConfigurationException` extend
  `\InvalidArgumentException`, `StreamException` and `UploadedFileException`
  extend `\RuntimeException`, and all five carry the code through
  `CarriesErrorCode`, so the SPL types of PSR-7, a `catch` of the 5.x names
  and the line that called the named constructor all hold. Each final class
  names its own family. `InvalidConfigurationException` no longer extends
  kariricode/exception's `ConfigurationException`: on top of it, its failures
  would be three levels deep (§18).
- **Families by who fixes the failure.**
  - `Protocol`: the grammar a request carries, which a client sends and
    `ServerRequest::fromServer()` reads — a header name or value, a method, a
    protocol version, a request target (HTTP_1700–1704) and a URI
    (HTTP_1720–1723). `ProblemDetails` answers 400.
  - `Configuration`: what the calling code passed against PSR-7 — a status
    code, a reason phrase, uploaded files, a parsed body, a move target, a
    stream resource, a request for the normalizer, a file mode
    (HTTP_1705–1712) —; a stream or an upload used against its state, which
    `isSeekable()`, `isReadable()`, `isWritable()` and `getError()` tell
    first (HTTP_1730–1733, 1740, 1741; §8.5); output sent before the emitter
    (HTTP_1750); and the settings (HTTP_1760–1766).
  - `Runtime`: a resource that failed — a stream operation or open
    (HTTP_1734, 1735) and the move of an upload (HTTP_1742).
- **Messages state the rule.** A refused CORS origin, trusted proxy or file
  mode is typed data (`$origin`, `$proxy`, `$mode`), no longer text of the
  message (E-047). A header name, a middleware name and the file where output
  started stay in the message through `quote()`: the application chose them,
  and the operator needs them to find the fault.

## Consequences

- Breaking: the static factories of the six 5.x classes are gone; the README
  maps every code to its class and named constructor. A `catch` of the 5.x
  names, of `\InvalidArgumentException` or of `\RuntimeException` keeps
  working, except that `EmitterException` now extends
  `\InvalidArgumentException` (kariricode/exception's `ConfigurationException`)
  instead of `\RuntimeException`.
- Breaking: an edge that answers by family changes its answer: a malformed
  header, method, version, target or URI is a 400 instead of a 422, and a
  stream or an upload used against its state is a 500 that says nothing is
  worth retrying.
- `tests/Unit/Exception/NamedConstructorsTest.php` pins the code, family,
  message and data of every named constructor; `ExceptionShapeTest` checks
  §8.4 over `src/`.

## Alternatives Considered

- **Interfaces for the 5.x names**, as other components did, with each final
  class on a kariricode/exception base. `ValidationException` and
  `ProtocolException` are not `\InvalidArgumentException`, and
  `ConfigurationException` is not `\RuntimeException`, so the failures of
  messages and streams would leave the SPL types PSR-7 asks for. Rejected.
- **Keeping one class per block** with several codes. §8.4 asks for one class
  per failure, and a class cannot carry the family of a malformed request and
  of a status code the application got wrong at once. Rejected.
- **`Validation` for the grammar of a request**, as in 5.x. A header that is
  not a token is malformed data the request sent, which §8.4 calls
  `Protocol`; `Validation` is a well-formed value that breaks a rule of the
  domain. Rejected.

## References

- KaririCode Specification 4.8.1 §8.4, §8.5, §18, errata E-047, E-073 … E-076
- PSR-7, the `@throws` clauses of `MessageInterface`, `StreamInterface` and
  `UploadedFileInterface`
- kariricode/exception SPEC-001 §4, `CarriesErrorCode`
- ADR-003 (codes and families), ADR-005 (message validation), ADR-008 (problem
  details)
