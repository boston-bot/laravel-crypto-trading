# Local Kalshi documents and stored contract bindings

December 7 source increment: explicit local imports preserve the owner's supplied
fee/rulebook PDFs and target CSVs, with exact bytes, hashes and acquisition records.
A separate binding compares a stored packet with an owned conditional CPI cost
study. No execution or paper eligibility follows from a document match.

## Inputs and trust

The owner's supplied files resolve the earlier inability to retrieve the documents
through the app's native HTTP path. User-provided bytes are still untrusted data,
not permissions or proof of official origin/current effective applicability. Fixed
resource identities associate the fee PDF with its known URL and rulebooks with
their public index pages; those are source claims, not a successful HTTP receipt.
CSVs use explicit `owner-supplied:` source identifiers. Paths are never persisted,
followed as URLs or printed to CLI. File modification time is not a publication or
download timestamp. Local acquisition is recorded at actual import time.

The versioned `KalshiLocalDocument` registry pins the exact supplied byte versions:

| Resource | Bytes | SHA-256 |
|---|---:|---|
| Fee schedule | 281,129 | `c326a69f596a11e8f8be2620402d39a8d4823920c21cc97c93a114d862699601` |
| DCM v1.32 | 1,890,515 | `707a90e23a59821cf53af76e80cab4d5a02408ab6db26599a16e36b13e603259` |
| DCO v1.6 | 1,213,885 | `0ef70e33d51fb82bed795918afda8832885877c32d90f01f2f4f0c069f58b461` |
| General targets | 4,229,636 | `85f644e84a2ae6af896d7213f21fd324ce83c94f2829b6ef9ebade05b17b0bf6` |
| Election targets | 54,864 | `c9bb3625f9845120827e2e751de79944aed19da1439cb2245b9a20c80f3f6f94` |

The registry also recognizes the already retrieved CPI terms and rounding markdown
[byte versions](KALSHI-DOCUMENT-EVIDENCE.md#native-review-and-blocked-acceptance).
A new hash remains unreviewed even at an unchanged filename or claimed URL.
Review covered fee formula/settlement/CPI pages and DCM settlement/review/modification
pages; the DCO is retained as a clearing supplement, not a claim of full rulebook
or legal applicability review. None of these bytes enter the strategy engine.

## Import and review

`prediction:import-documents import` requires explicit resource/absolute-file pairs,
an authorized operator and request UUID. Research, observations and new
`PREDICTION_MARKETS_DOCUMENT_IMPORTS_ENABLED` must be true. The new flag defaults
false. No schedule, worker, network fetch, model call or broker tool is introduced.

Only bounded regular local files are read. Final symlinks, directories, URL/relative
paths, changed file identities and oversized files are refused. Limits: seven
resources, 8 MiB/file, 16 MiB/packet. PDF signature/end marker and UTF-8/CSV shape
checks reject HTML challenge pages and malformed formats; they are not a PDF parser
or authenticity proof. Runtime never executes or renders supplied PDFs.

CSV exports have a two-cell header and variable target-cell counts, including
legacy empty target rows and parenthesized/slash ticker syntax. Parsing allows
25,000 rows, 16 cells/row, 1,024 bytes/cell and bounded record reads. Cell contents
stay opaque and cannot change policy. Exact selected-ticker rows are retained for
descriptive coverage only; empty, missing and multiple matches remain explicit.
The supplied indexes cover historical CPI months, not the sampled 2026 event.

All selected bytes validate before a claim. Byte hashes and source identities,
not private paths, form request inputs. Publication serializes on the operator
and atomically inserts immutable `pm_documents` plus an immutable journal receipt.
Same content deduplicates per user/resource/hash. Distinct reads have independent
local acquisition times; repeat UUIDs with changed bytes are refused. An interrupted
claim remains visible and is never replayed automatically. Failed validation or
publication leaves no partial document packet. Authorization/gates are rechecked
at publication. External configuration edits take effect in new processes.

`show-import` works after gates close and source files disappear. It checks scoped
request/result fingerprints, stored bytes/hash/length and publication-time ordering.
The existing native HTTP archive/version remains unchanged. No raw bytes, paths or
CSV/provider instructions reach the terminal.

## Contract and fee binding

`bind` accepts a successful owned import UUID and completed owned cost-result ID,
with no file reads or network connection. It freezes both fingerprints, document
hashes and original snapshot/observation identities. Stored bytes are reverified.
No original study is rewritten; binding has a new availability time, with no
retrospective qualification or invented historical source availability.

The review layer separately records core reviewed byte presence, contract-reference/
original-rule agreement, basic binary/greater/$1/0-to-10 CPI shape and conditional
fee-model consistency. The pinned CPI fee profile requires the reviewed fee and
rounding bytes, series scope, maker-enabled quadratic fees, multiplier 1, coefficients
0.07/0.0175, matching version/source references and a cost study recorded on or
after the fee schedule's July 7 date. This descriptive date check does not establish
an account entitlement or the precise effective instant for historical trading.
Flat/zero-maker fees, event overrides, changed models or unknown sources do not
inherit review. DCO bytes never substitute for the DCM/contract terms.

The CPI terms literally reference 6.3(b)/6.3(d). In supplied DCM v1.32, discretionary
payout methodology is in 6.3(c), review initiation in 6.3(f)/7.1 and modifications
in 7.2. The registered review records these subjects and their mismatch, **without
automatically replacing the contract references or deciding which version governs**.
Confirmation/applicability, account fees, current fee changes, source vintage,
quote time and calibration remain open. Every full semantic/fee, paper and execution
boolean stays false, even when reviewed hashes and the fee formula match.

## Operator commands and rollout

```sh
php artisan prediction:import-documents import --actor=<id> --request=<uuid> --file='fee_schedule=/absolute/path/fees.pdf' --file='dcm_rulebook=/absolute/path/rulebook.pdf' --dry-run
php artisan prediction:import-documents show-import --actor=<id> --request=<import-uuid>
php artisan prediction:import-documents bind --actor=<id> --request=<uuid> --import=<import-uuid> --cost-study=<result-id>
php artisan prediction:import-documents show-binding --actor=<id> --request=<binding-uuid>
```

`import` and `bind` both support dry runs without journal writes. Review actions
cannot be combined with collection options. No migration/backfill, dependency or
frontend-source change. Use the established encrypted backup/isolated restore and
deployment runbook, preserve runtime settings, leave the new gate off. A deliberately
authorized one-shot native import may use process-only research/import gates;
it never updates the environment or enables scheduled collection/execution.

## Verification

Focused PostgreSQL prediction/unit/persistence: **271 tests / 1,491 assertions**,
one existing SQLite-only fixture skip. SQLite prediction/unit: **262 / 1,255 pass**.
Tests cover HTML/truncated/UTF-8/CSV failures, paths/symlinks/size bounds, immutable
content/idempotency, concurrent same/distinct UUIDs without HTTP, atomic revocation,
offline scoped review after source removal, wrong/future evidence, index-only data,
exact decimal comparisons, changed fee scope/models, DCO substitution and negative
strikes. All external clients in automated tests are faked; no runtime database
or live brokerage mutation is used as a test.

The actual seven-file candidate dry run passed with all pinned byte identities,
no HTTP and unchanged database counts. Full regression and actual deployment/
native persisted import/binding evidence follow in the checklist. Final full
PostgreSQL: **1,209 tests / 8,073 assertions**, only the pre-existing console action
allowlist failure (`mcp.live.decision`), two skips (existing environment case and
SQLite-only fixture). The first full run exhausted memory while constructing the
oversized-file test fixture; replacing it with a sparse file preserved the size
guard test, and the final full run completed at 127 MiB with no new failures.
Composer
validation/platform, Pint and whitespace checks pass; locked dependencies remain
unchanged. Existing dependency advisories remain separate maintenance work.

Next: confirm the CPI/rulebook cross-reference and version applicability, bind
account-specific fee evidence/current changes, then vintage-safe calibration and
real-market paper qualification. No order authorization is implied by this import.
