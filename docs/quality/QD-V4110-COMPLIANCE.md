# QD-V4110-COMPLIANCE: kariricode/http

Quality record of version 6.3.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`69ec2fd7d`](https://github.com/KaririCode-PHP/http/commit/69ec2fd7de85249e541de0452f308b4f18be9bd3),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 139 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 393 methods within the budgets, 5 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 81 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | http-message: 189,552,556 opcache (-3.53%), 142,900,806 jit (-2.22%); http-dispatch: 70,222,790 opcache (-3.67%), 55,056,094 jit (-2.77%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 981 tests, 13,543 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 99.46% (1,296 of 1,303), domain 99.52% (1,040 of 1,045); branches: 94.17% (1,712 of 1,818), domain 93.51% (1,369 of 1,464) (a lower bound: 2 property tests with thousands of iterations left out of the branch count) | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 98%, 1,913 mutants, 25 not detected | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 88 tests, 4,084 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 219 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 86 run, 4 illustrative | pass |

Complexity accepts 5 legacy breaches (§13.2), listed in `tools/complexity-baseline.json`:

- `Request::__construct` (parameters): The fields of a PSR-7 request: method, URI, headers, body, protocol version. Callers name them; a parameter object would wrap the message itself.
- `Response::__construct` (parameters): The fields of a PSR-7 response: status, reason phrase, headers, body, protocol version, each set by named argument.
- `ServerRequest::__construct` (parameters): The PSR-7 request fields plus the server parameters PSR-7 keeps on a server request.
- `UploadedFile::__construct` (parameters): The five properties PSR-7 gives an uploaded file: source, size, error, client file name and media type.
- `HttpFactory::createUploadedFile` (parameters): The signature is PSR-17's UploadedFileFactoryInterface::createUploadedFile().

## Reproduction

[CI run 52389842688](https://github.com/KaririCode-PHP/http/actions/runs/52389842688) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`69ec2fd7de85249e541de0452f308b4f18be9bd3`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | Earlier reviews read the README, SECURITY.md, the changelog, the decision records and the specification of the component against the code. This review read every change since then and the whole 6.3.0 section; the version, the supported versions and the required kariricode/exception ^3.0 agree. It had these texts corrected: who has to change code for Exception 3, the upgrade notes, which now name the new requirement, and two sentences on kariricode/router, because Composer installs 6.0.3 or later with this release. |
| G3: a manual review for P0 issues | Accepted, no P0 | Earlier reviews found one critical defect in the reading of forwarded fields before the release and confirmed its correction with 9,600 requests. No code under src/ has changed since then. This review found no use of the exception classes that Exception 3.0 replaced; it tried other spellings of a path with kariricode/router 6.0.3, and none with extra leading slashes, dot segments or encoded characters reached the route; and it ran 312 tests of the router integration, the middleware, the problem details and the exceptions with Exception 3.0.1: all passed. |
| G4: the declared levels have evidence | Accepted | Earlier reviews checked changed and selected rows of the ASVS 5.0 level 2 map against code and tests, and the source has not changed since. The sentence of row V15.3.4 on unreadable fields was too wide and was corrected after a probe: such a character makes the client unknown in Forwarded and X-Forwarded-For only. The 88 conformance tests, which also check the map and the declared levels, pass on this revision. |

The decision covers the commits after that revision as well: they add 6 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The full test suite was not run in this review, and no request was sent through a real proxy again; an earlier review did that with nginx 1.24. The ASVS level covers what the package does itself, not the application or the proxies in front of it. An IPv4 range does not hold the IPv4-mapped IPv6 form of its addresses, so list both where your server or proxy reports that form. A pin written by a proxy as a SHA-1 fingerprint is still accepted in 6.x; a change is left for the next major version.
