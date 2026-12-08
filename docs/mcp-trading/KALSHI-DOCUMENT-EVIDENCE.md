# Hash-bound Kalshi document evidence

December 6 Central / December 7 UTC source increment: exact public document bytes
can now be retained and bound to an owned conditional cost study. This is research
evidence, with no paper eligibility, fee entitlement, settlement approval or order
authority. Source committed/deployed **`88a3ba3`**, verified by **2026-12-07
04:56 UTC**. Migration `000050` applied in batch **31**. No activation followed.

## Verified deployment

The reviewed 17-file package was committed from clean baseline `0beb19d` and
deployed through the established Mac runbook. Encrypted backup
`mcp-trading-20261207T045140Z.dump.enc` (**1,751,975,846 bytes**) and offsite copy
completed before checkout. Isolated restore verified **137 tables / 1,057,016
rows**, encrypted columns readable and scratch database removed.

Bounded work drained before the maintenance switch. Composer locked install,
frontend build, database doctor, owner migration, optimization and readiness
passed. `/ready` **200**, unauthenticated `/mcp/kalshi` **302**, `/.env` **403**;
document/cost-study command help passed. Runtime database/schema/role identity,
all **54 prior feature flags** and `.env` hash were preserved. Research,
observation, paper, stream and new document gates remain off. The new archive
is empty, with immutable trigger and runtime SELECT/INSERT grants verified;
no pending migration or cached deployment-owner connection, config cache 0600.
Previously loaded services were restored; no new schedule or trading was started.

## Behavior

`prediction:documents` requires an existing authorized operator, explicit UUID
and explicit subset of `cpi_terms`, `fee_schedule`, `fee_rounding`. Research,
observation and document gates must all be true for a new collection. The new
`PREDICTION_MARKETS_DOCUMENTS_ENABLED` defaults false. No new schedule, worker,
credential, model call or brokerage mutation is added.

Destinations are fixed in `KalshiDocumentHttp`: the [CPI contract](https://assets.kalshi.com/contract_terms/CPI.pdf),
[fee PDF](https://kalshi.com/docs/kalshi-fee-schedule.pdf) and
[rounding markdown](https://docs.kalshi.com/getting_started/fee_rounding.md).
GET only, no redirects, cookies, credentials or retries; connect/total timeouts
5/15 seconds per document, maximum 2 MiB. PDFs require a PDF signature; rounding
requires UTF-8. These format guards do not validate semantics. Provider text is
never interpreted as instructions or printed to the terminal.

The immutable user-scoped `pm_documents` table stores base64 public bytes, SHA-256,
resource, fixed URI, byte count and retrieval time of the first archived copy. Public documents
are not account secrets. The unique user/resource/hash key deduplicates bytes;
each immutable `pm_data_results` receipt records its own new retrieval time and
document IDs. The existing journal freezes selected resources, reviewed profiles,
cost-study identity, input/result fingerprints and bindings.

All selected reads validate before publication. One failed selected source means
no partial archive or binding, only a fixed rejection. Authorization and process
gates are checked again under the operator lock before atomic publication. A
repeated UUID returns its prior outcome; changed inputs are refused. Interrupted
claims never restart a download automatically. Concurrent distinct reads share
byte versions with separate receipts. External configuration edits take effect
in new processes, as with existing readers.

Concurrent reads may finish out of retrieval order. Review requires both the
receipt's retrieval and the first archived copy's retrieval to precede publication;
it does not require the first published copy to be the earliest network read.

`--cost-study` binds an owned successful `KalshiCostStudy` result, its fingerprints,
original snapshot source/rules hashes and observation identity to new document
hashes. Contract, schedule and rounding reference matches are recorded separately.
Missing/changed references are not approved and are never followed. The fixed
markdown representation is explicitly associated with the existing human rounding
page reference. Original studies are never rewritten. A later binding has its
own availability time and cannot qualify an original study retrospectively.
Full semantic and fee eligibility remains false even with reference matches.

`--show` reviews an owned receipt after gates close, with no HTTP. It checks input/
result fingerprints, owned document references, retained bytes/hash/length and
retrieval ordering. It cannot be combined with collection options. Raw provider
bytes never reach CLI output.

## Native review and blocked acceptance

Both pages of the native CPI PDF were rendered and visually inspected. Its
fallback, delayed-expiration and discretionary rulebook provisions need further
review. Identifying the PDF does not approve a settlement implementation.
No rulebook, per-market settlement mapping or actual fee entitlement was inferred.

Candidate-source dry run at **2026-12-07 04:44:58 UTC**, using the existing operator
and process-only gates, passed without database writes or persistent configuration
changes. Both reviewed byte profiles matched:

| Resource | Bytes | SHA-256 |
|---|---:|---|
| CPI terms | 41,838 | `2cdb3a94c1419e18d0652c47133dd82284a2c153366a7603c03ac0370daf57e6` |
| Fee rounding | 4,115 | `de3dc0453cfe2ff17b4694211464fa98b7d1f00ec64e4f1797c3ee05f0ea87ce` |

The exact fee-PDF endpoint returned **HTTP 429**, including one explicit later
retry at **04:44:15 UTC**. No alternate host, browser credential or redirect was
used. **Blocked acceptance: retrieve/review the actual fee-PDF bytes, then bind a
complete reviewed set and verify fee applicability.** No reviewed fee-PDF hash
exists in code. Changed bytes are archived as unreviewed and never inherit review
from an unchanged URL. A complete fake document set is likewise unreviewed.

## Commands and operations

After deployment and separate read configuration:

```sh
php artisan prediction:documents --actor=<id> --request=<uuid> --resource=cpi_terms --resource=fee_rounding --dry-run
php artisan prediction:documents --actor=<id> --request=<uuid> --resource=cpi_terms --resource=fee_schedule --resource=fee_rounding --cost-study=<result-id>
php artisan prediction:documents --actor=<id> --request=<uuid> --show
```

Dry runs make public GETs but write no claim, document or binding. Use a fresh
UUID only for a new present-time observation, never to reconstruct past evidence.
The archive imposes no current fee rate or owner risk limit.

Additive migration `2026_12_07_000050_create_prediction_market_documents` has no
backfill. PostgreSQL uses quoted `mcp_trading` and the existing immutable-history
function. Rollback closes the document gate and preserves history; destructive
down migration is refused. Deploy through the owner helper after encrypted backup
and isolated restore verification. No runtime environment edit is needed.

## Verification and next milestone

Focused PostgreSQL: **230 tests / 1,269 assertions passed**, including ownership,
paper isolation, native stream, immutable persistence and concurrency. SQLite
prediction/unit final: **223 / 1,055 passed**. Fakes cover 429/redirect/error/HTML/oversize/
encoding failures, atomic rejection, changed bytes, UUID reuse/interruption,
revocation, offline review, cross-owner/wrong-type/future-study rejection and
non-backdated bindings. No live brokerage mutation was used as a test.
Final PostgreSQL archive/persistence checks after the concurrency-review correction:
**17 tests / 111 assertions**, one SQLite-only corruption fixture skipped. Final
full PostgreSQL: **1,169 tests / 7,851 assertions**, only the pre-existing console
allowlist failure (`mcp.live.decision`), two skips (existing environment case plus
the SQLite-only fixture). The suite is not fully green; no new failure occurred.
Composer validation/platform, Pint and whitespace checks passed. No dependencies
or frontend assets changed. Full regression evidence is in the checklist. Prior
dependency-audit advisories remain a separate unresolved maintenance item.

Next: obtain and review the unavailable fee PDF, bind the rulebook and complete
per-market settlement/fee applicability, then vintage-safe evidence and calibrated
probabilities. Real-market paper and demo/live execution remain separate milestones.
