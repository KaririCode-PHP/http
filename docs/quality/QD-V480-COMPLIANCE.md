# QD-V480-COMPLIANCE: kariricode/http

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of `main` at `319934010ce857a0339b3b45944645494fffbd55`
(2026-12-18), [run 50317482906](https://github.com/KaririCode-PHP/http/actions/runs/50317482906), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 6.1.0, released from this revision.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 120 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 339 methods within the §13 budgets of the Specification 4.8.0; 5 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 72 file(s) in 65 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | http-message 193,358,030 (opcache, −0.00%) and 144,813,553 (jit, +0.01%) instructions per steady pass of 1,000 requests and responses; http-dispatch 71,625,256 (opcache, −0.00%) and 56,134,663 (jit, −0.10%) per pass of 1,000 dispatches through six middlewares; against 6.0.1 measured on the same build, PHP 8.4.29, with `opcache.file_update_protection=0` (local run; ADR-010) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 668 tests, 5709 assertions | pass |
| Mutation | `composer mutation` | MSI and covered MSI ≥ 80% | covered-code MSI 97%, mutation code coverage 100%, 37 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 8 examples: 5 passed, 0 failed, 3 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. Complexity accepts 5 legacy breach(es) of the §13 budgets, listed in `tools/complexity-baseline.json` (§13.2).

## Reproduction

CI repeats every row above on each push to `main` and on each pull request,
except the instruction counts, which need Valgrind and the PHP build of the
baseline: `composer perf-cachegrind` repeats them locally (ADR-010).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
