# Kalshi CPI market-data observations

Deployment follow-up: **`980745e`** and migration `000048` batch 29 verified
December 7 at 03:15 UTC (December 6 Central), following encrypted backup/restore.
All new research gates remain off, prior flags/environment unchanged; source tables,
grants, immutable triggers, readiness and privacy passed. No native persisted
observation or activation was performed.
[Actual rollout evidence](DEVELOPMENT-CHECKLIST.md#kalshi-research-deployment-verified-december-6-central--december-7-utc).

The later [contract-cost source increment](KALSHI-CONTRACT-COST-STUDIES.md) reuses
these request/result tables for conditional fee studies and contract-change checks.
It preserves this collector's input fingerprints and all entry blockers.

December 6, 2026 initial source checkpoint, before the deployment above. This implements
the next bounded data-qualification step after scheduled account reconciliation.
It collects depth and series evidence, but does not complete execution-grade data
qualification, Phase D replay, account reconciliation or demo execution.

## Behavior and boundaries

`prediction:observe` selects 1–75 distinct, operator-owned Kalshi CPI discovery
snapshots. It makes one credential-free batched order-book GET and one fixed CPI
series GET. It reuses the existing exact JSON decoder, decimal arithmetic,
configuration/operator gates and bounded public HTTP transport. No account client,
credential, model, strategy engine, paper ledger or execution gateway is involved.

The new `PREDICTION_MARKETS_OBSERVATIONS_ENABLED=false` flag is independent of paper
and account reads. Both research and this flag must be enabled for observation.
Source and both test configurations default the new flag off. Existing equity,
crypto and Kalshi account-monitoring configuration and schedules are unchanged.
There is no automatic collection schedule, inbound endpoint or new worker.

The transport adds only these fixed resources:

- `GET https://external-api.kalshi.com/trade-api/v2/markets/orderbooks`, with
  repeated `tickers` query keys, each selected from an owned CPI snapshot;
- `GET https://external-api.kalshi.com/trade-api/v2/series/KXCPI`, without query
  parameters.

All ticker identities, response count and documented response order must match the
request. Extra, omitted, duplicated or reordered books reject the entire read.
Each outcome accepts at most 100 strictly ascending, unique bid levels, with
quoted exact dollar prices on the stored contract's tick grid and positive
two-decimal contract quantities. No money or quantity passes through a binary
float. The decoded raw responses and their original byte-stream SHA-256 hashes
are retained with URI and microsecond local retrieval times. HTTP retains the
existing two-MiB per-response bound, five-second connection and fifteen-second
request timeouts, no redirects, credentials or retries. At most two reads occur.

Kalshi supplies YES and NO **bids**. Normalization derives each outcome's asks from
the opposite outcome's bids at `1-price`, preserving the quantity of that opposite
level. Bids become descending and derived asks ascending. It rejects locked or
crossed books. Displayed depth is evidence, never a reserved or guaranteed fill.
Empty or one-sided books are retained with `BOOK_EMPTY_OR_ONE_SIDED`: the REST API
also returns empty arrays for nonexistent tickers, so emptiness cannot prove that
a market exists, is open, or has zero liquidity.

Series identity must be `KXCPI`, event exchange 0. Fee type and exact multiplier,
contract/terms URLs and settlement-source metadata are preserved as untrusted
evidence. URLs are never followed. A series fee field does not verify an event's
overrides, schedule version, account precision, rounding accumulator, discounts,
or total transaction costs. No fee calculator or zero-fee assumption is added.

## Explicit qualification gaps

Every terminal result and normalized book remains `eligible_for_paper=false`; every terminal result
also states `execution_authorized=false`. No successful observation clears an
existing discovery/evaluation block or becomes a forecast, signal, order or fill.

REST book source time is absent from the reviewed response. `source_at` stays null
and `QUOTE_SOURCE_TIME_UNKNOWN` remains a blocker. Neither retrieval time, HTTP
headers, discovery metadata `updated_time`, nor arbitrary new provider fields are
substituted for authoritative book time. Sequential books/series reads are not an
atomic market observation. Full exchange-book completeness is not asserted.

Each observation binds the exact selected snapshot and its source/rule hashes.
It does not assert the market's current rules/status still match that earlier
snapshot. Old discovery retrieval gets `DISCOVERY_SNAPSHOT_OLD`; a known closed,
expired or unavailable market retains its own blocker. Quote source time, exact
reviewed rule/document binding, first-release vintages, verified fee applicability
and calibration remain unresolved even for structurally valid books.

Observations become available at their actual local retrieval, never before it.
No historical book is reconstructed from today's data. No performance, forecast
quality, liquidity capacity or profitability claim follows from these records.
Canonical account identity and complete cash-flow reconciliation are also unchanged.

## Persistence, concurrency and interruption

Additive forward-only migration `000048` creates two immutable tables:

- `pm_data_requests`: operator, normalized request UUID, versioned input
  fingerprint, exact selected snapshot/source/rule identities and staging time;
- `pm_data_results`: one terminal result per request, payload fingerprint and
  result time. Successful payloads include all normalized and source evidence;
  rejected payloads contain only the fixed `MARKET_DATA_READ_REJECTED` reason.

Staging locks the existing operator row and commits before HTTP. Concurrent callers
with the same UUID and inputs make only one logical read. Repeating a terminal
request returns its original result without HTTP. Reusing its UUID for changed
inputs is refused. Input order and UUID letter case do not change identity.
Authorization is freshly checked at staging and again under lock at successful
publication. Process-loaded feature gates are rechecked before publication.

A process lost after staging leaves `pending_or_interrupted`; the same UUID does
not restart its requests, and no successful observation is invented. An operator
may explicitly use a new UUID for a new present-time read. Failed reads never
publish partial depth or replace older evidence. Upstream exception text is not
stored or printed. Dry runs perform the reads/validation without writing requests
or results. They do not claim a persisted UUID or provide deduplicated HTTP reads.

PostgreSQL enforces immutable requests/results and request/result uniqueness.
SQLite is a fast fixture environment; PostgreSQL is authoritative. There is no
backfill or destructive rollback. Rollback disables the new flag and preserves
history. Only the dedicated test database was migrated by this work.

## Operator commands and rollout

After separately reviewed deployment and enabling research plus observations,
using an existing authorized local operator and stored CPI discovery snapshots:

```sh
php artisan prediction:observe --actor=<id> --request=<uuid> --snapshot=<id> --snapshot=<id> --dry-run
php artisan prediction:observe --actor=<id> --request=<uuid> --snapshot=<id> --snapshot=<id>
```

The repeated snapshot options must name different markets. The CLI prints only
status, count, fixed qualification blockers, local book retrieval and unknown
quote source time. Untrusted provider text/URLs are not printed as instructions.
Repeating the persisted command retrieves its original result; it does not refresh
it. Retained blockers describe that observation, not a current tradability check.
The existing dashboard and its discovery/forecast records are unchanged.

Use the established verified backup, database/search-path review, additive migration
and deployment procedure before runtime use. There is no runtime deployment,
operator DDL, configuration change or schedule activation in this increment.

## Verification

Focused tests cover exact opposite-side depth conversion and fractional quantities,
ordered batch identity, off-grid/duplicate/unsorted/crossed levels, empty books,
scope/authorization, disabled/dry-run behavior, series validation, revocation during
HTTP, sanitized failures, idempotency and interrupted requests. Dedicated PostgreSQL
workers verify one HTTP sequence for concurrent copies of a request; integration
checks verify placement, immutability, migration re-execution and rollback refusal.
Final targeted PostgreSQL: **145 tests / 848 assertions passed**. SQLite prediction
features: **139 tests / 675 assertions passed**. Full serial PostgreSQL:
**1,083 tests / 7,430 assertions, one existing failure, one skip**. The failure
remains the pre-existing console-action allowlist omission of `mcp.live.decision`;
the shared UI/routes were untouched. Composer validation/platform, targeted Pint
and diff checks passed. No frontend assets or views changed, so no build or browser
visual acceptance was required. Exact suite commands are in the development checklist.

An independent, credential-free application-adapter preflight passed at
**2026-12-06T22:58:53.012529Z**: two CPI books, 90 bid levels, exact depth parsing,
request/response identity/order and series normalization. Book response SHA-256
`53411de86ca498f94e91d7ee212968ef0472bec282409338ac1da19c5458dcec`;
series response SHA-256
`6798e8598065663c874521649ab4eee89c6cda125ef10df302ead2110e89698e`.
This preflight wrote no database, used no credentials, and did not exercise a
persisted operator-scoped production observation. The network sandbox initially
denied connectivity; the explicitly approved external-network retry succeeded.
No operator deployment, sustained availability or order readiness is inferred.

Primary contracts reviewed: [batch books](https://docs.kalshi.com/api-reference/market/get-multiple-market-orderbooks),
[book mechanics](https://docs.kalshi.com/api-reference/market/get-market-orderbook),
[series metadata](https://docs.kalshi.com/api-reference/market/get-series), and
[fee rounding and per-order accumulators](https://docs.kalshi.com/getting_started/fee_rounding).

Next: timestamped book provenance and exact per-market rule/fee binding, with
vintage-safe evidence and calibration before real-market paper qualification.
Account identity/cash-flow completeness and separately bounded demo execution
remain independent gates before any later production execution boundary.
