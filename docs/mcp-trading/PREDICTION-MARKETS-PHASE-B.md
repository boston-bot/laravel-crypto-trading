# Prediction markets — Phase B research

December 6, 2026. Source-only, default off. This is the Phase B checkpoint;
[Phase C fixture accounting](PREDICTION-MARKETS-PHASE-C.md) now implements the
separate synthetic account/ledger while retaining every real-data gate. Builds on the uncommitted
[Phase A foundation](PREDICTION-MARKETS.md); preserves all existing equity/crypto
execution settings and controls. No scheduler, LLM, paper account, order adapter,
capital allocation, deployment or runtime migration is introduced.

## Delivered behavior

A fixed GET-only adapter reads the Kalshi headline monthly CPI family (`KXCPI`).
A second fixed GET reads BLS seasonally adjusted CPI-U (`CUSR0000SA0`). Both use
unauthenticated public requests, exact numeric lexemes, bounded responses/timeouts,
no redirects and no automatic retries. Unknown routes, malformed records, partial
pagination, changed contract structures and unavailable providers fail closed.
401/403/429 stop the current read; no loop retries or sleeps through a quota.
Request throttling/checkpoint/backoff for unattended operation remains future work;
there are no new scheduled jobs. No credentials are read or sent by these adapters.

The initial market adapter supports only binary USD $1, strictly-greater CPI
thresholds with the returned `linear_cent` one-cent grid. Sub-cent grids, other
strike types, scalar contracts and other series are rejected, rather than silently
rounded or classified by title. Unknown statuses normalize to unavailable. Quotes
are preserved independently for YES and NO, with no assumed sum-to-one asks.
The ticker-derived period and series-specific model profile are research mappings;
individual contract semantics remain unverified. Provider text never sets policy.

`updated_time` is retained as metadata source time, with its original subsecond
value retained in the decoded source-market provenance record. It is **not** a quote
freshness guarantee. `quote_source_at` remains null and evaluations explicitly add
`QUOTE_SOURCE_TIME_UNKNOWN`. No order book, fee schedule, settlement or historical
endpoint is implemented. Those unavailable capabilities remain false. The adapter
labels its prices as external Kalshi research; there is no Robinhood mapping.

BLS evidence stores the decoded source payload/footnotes, exact index values,
raw-response SHA-256, parser version, retrieval time and a current-vintage label.
`-` values and qualified footnotes produce missing periods, not zeros or guessed
values. Monthly series identity, uniqueness, dates, messages and positive index
values are checked; annual averages are excluded. Original publication time stays
null. Availability is conservatively the actual local retrieval time; a current
historical index observation is never backdated to its reference month.

Three additive tables (`pm_evidence`, `pm_forecasts`, `pm_evaluations`) extend the
existing schema. All use foreign keys, unique identities and PostgreSQL immutable
history triggers. The operator-scoped forecast and two side evaluations commit
atomically; repeating identical inputs and cutoff produces the same fingerprint
and one result. Evidence is selected only from the same operator and matching
synthetic/real source. UTC instants, including microseconds, are preserved in SQL
bindings and cutoff comparisons. This also repairs the foundation's default
Laravel date binding, which otherwise discards subsecond retrieval precision.

## Baseline and evaluation

`cpi_current_vintage_frequency_v1` is a deterministic PHP descriptive baseline,
independent of the target quote. It computes consecutive monthly index changes,
rounds them to one decimal with an explicitly labeled half-up assumption, and
counts values strictly greater than the contract threshold. It uses at most the
24 calendar months before the target reference month, requires 12 usable pairs,
and uses Laplace smoothing `(successes + 1) / (n + 2)`. Gaps stay gaps; a pair needs
both adjacent months. The latest usable month must immediately precede the target.
Missing/stale evidence, an unavailable cutoff, target leakage, unsupported units,
insufficient samples, unavailable markets and closed markets produce abstention.

This is not an initial-release nowcast or a calibrated win probability. Current
seasonally adjusted indexes can be revised, consecutive observations are dependent,
and the effective independent sample size is unknown. Consequently the conservative
range is `[0,1]`, calibration is `none`, and those limitations are persisted alongside
samples, model version, training cutoff and source fingerprints. A narrow confidence
interval is deliberately not manufactured from overlapping observations. A preserved
source snapshot can be used only at/after its retrieval, not for a historical date
when those exact values may have been unavailable.

Each side evaluation records its model probability and a clearly labeled midpoint
benchmark derived from that side's stored bid/ask. This is an unverified-time
research benchmark, not an executable or calibrated probability. Every evaluation
is `research_only`, `eligible_for_paper=false`. Costs and expected value remain null
when verified fees/execution semantics are absent. Missing fees never become zero.
Changed rules remain unverified, and the baseline cannot approve them.

`BinaryEconomics` separately implements the specification's hypothetical binary
arithmetic using exact decimals: YES/NO complements, entry costs, outcome-dependent
charges, break-even probability, EV, return on cost and worst-case loss. Tests
verify the synthetic $0.75/$0.55/$0.02 example and invalid inputs. Fee arguments
are explicit per-contract assumptions, not a Kalshi fee calculator. No live or
paper decision consumes this helper. Applying real fees requires versioned
order/fill quantity-dependent rounding and verified exceptions in a future increment.

The explorer now shows source labels, latest stored baseline/abstention, uncertainty,
model version, evidence availability/hash, benchmark and why EV is unavailable.
It retains authentication, operator scoping, escaped provider text, pagination,
privacy middleware and exclusion of the console's live-account activation forms.

## Provider verification and delegated research

Dot was asked to review providers in “Analyze Robinhood Prediction Markets”. It
returned official-documentation findings and explicitly could not verify live JSON
connectivity from its research environment. Local application checks independently
established the observations below; no claim of connectivity is inferred from Dot.

| Topic | Evidence reviewed | Implemented scope |
|---|---|---|
| Public data | [Kalshi public quickstart](https://docs.kalshi.com/getting_started/quick_start_market_data) | Credential-free market discovery only |
| Discovery schema | [Get Markets](https://docs.kalshi.com/api-reference/market/get-markets) | Dollar strings, pagination, rules, metadata time, fixed CPI family |
| Series metadata | [Get Series](https://docs.kalshi.com/api-reference/market/get-series) | Read manually to check source and contract links; no persistent series adapter |
| Rate limits | [Kalshi limits](https://docs.kalshi.com/getting_started/rate_limits) | Bounded manual reads; stop on 429, no guessed anonymous entitlement |
| Fees | [Official schedule](https://kalshi.com/docs/kalshi-fee-schedule.pdf) | Reviewed as research; fee applicability/versioning/rounding not enabled |
| CPI rules | [Contract template](https://assets.kalshi.com/contract_terms/CPI.pdf) | Supports monthly SA CPI research profile; per-market rule binding/contingencies still unverified |
| BLS API | [Single-series API](https://www.bls.gov/developers/api_signature_v2.htm), [FAQ](https://www.bls.gov/developers/api_FAQs.htm) | One fixed v2 GET, actual credential-free access observed |
| Series identity | [BLS CPI identifiers](https://www.bls.gov/cpi/factsheets/cpi-series-ids.htm) | Seasonally adjusted all-items CPI-U only |
| Vintage limits | [BLS revisions](https://www.bls.gov/cpi/seasonal-adjustment/) | Current-vintage descriptive evidence; no first-release/backtest claim |

The CPI template describes a monthly, seasonally adjusted measure, strict threshold
comparison and special determination provisions. The live API also returned specific
rule text, but that does not establish a reviewed binding between every contract and
a precise document version. Keep settlement, delay, revision and cancellation
semantics unverified. Do not settle a contract from a recalculated historical index.
The fee schedule has series exceptions and quantity-dependent rounding; the returned
series metadata alone does not complete fee validation. [Contract template](https://assets.kalshi.com/contract_terms/CPI.pdf),
[fee schedule](https://kalshi.com/docs/kalshi-fee-schedule.pdf).

Actual application adapter check at **13:23:37 Central, December 6, 2026**
(`2026-12-06T19:23:37.554126Z`):

- Kalshi: 20 normalized CPI markets, no additional cursor; every record passed
  the application's snapshot validator. Quote source time remained unknown.
- BLS: 33 usable index observations; `2025-10` was missing and retained as missing.
  Raw response SHA-256 `ea6b88bc88e119b451b2b4dddb72fa7f4c672e4a20a4f30061c2ab17ab7c67ef`.
- No database write, credential use, broker request, order, schedule or flag change.
  Public checks are evidence of this bounded read, not future availability or readiness.

Dot suggested v1 for unregistered access because it could not verify anonymous v2;
the local implementation uses the documented v2 single-series GET after an actual
successful unauthenticated read. No fallback endpoint or silent source substitution
is implemented. Provider/terms changes must be reviewed before broader operation.

## Commands and deployment

Both feature flags remain false. After a separately reviewed deployment and explicit
operator configuration of research only, commands require an existing allowed
`--actor` and an explicit source. They do not enable anything themselves:

```sh
# Synthetic data, including a model-compatible monthly CPI fixture.
php artisan prediction:discover --fixture --actor=<operator-id>
php artisan prediction:evidence --fixture --actor=<operator-id>

# Fixed public read-only sources, no credentials.
php artisan prediction:discover --kalshi --actor=<operator-id> --dry-run
php artisan prediction:evidence --bls --actor=<operator-id> --dry-run

# Stored inputs only; no network, account, ledger or order changes.
php artisan prediction:evaluate --actor=<operator-id> --snapshot=<snapshot-id> --dry-run
php artisan prediction:evaluate --actor=<operator-id> --snapshot=<snapshot-id> --as-of=2026-12-06T19:30:00Z
```

Remove `--dry-run` only to persist research snapshots/results. Dry runs never write
runs, evidence, forecasts or evaluations. An explicit `--as-of` must be a valid
whole-second UTC instant at/before now; it never queues current orders. The service
also supports exact microsecond cutoffs and normalizes equivalent time zones.
Static fixtures expire naturally and are not silently moved into the future.

Migration `000044` adds three tables; `000043` remains a prerequisite. Apply only
through the existing reviewed deployment process with verified database/search path,
backup and runtime grants. No new migration has been applied to the operator database.
No backfill is needed. Rollback disables research and retains all immutable tables;
`down()` refuses deletion. No worker or scheduler needs starting.

## Verification and remaining gates

Focused fake-HTTP tests cover exact normalization, unknown quote time, pagination,
401/403/429/5xx/redirect/timeout/malformed JSON, unsupported grids/rules, future source
times, BLS gaps/footnotes, duplicate/future evidence, point-in-time cutoffs, deterministic
strict-threshold results, microseconds, historical closure, source separation, scope,
command selection, disabled/dry-run behavior and hypothetical binary math. PostgreSQL
checks cover schema placement, concurrent deduplication, immutable triggers, rollback
refusal and redeployment. Final focused PostgreSQL: **69 tests / 319 assertions**; SQLite: **66 / 247**.
Full PostgreSQL: **1,007 / 6,899**, one reproduced existing console-action
allowlist failure and one skip. The final focused run includes the later raw-source
provenance and equivalent-time-zone assertions. Composer validation/platform checks,
Vite build, Pint and diff checks passed. Commands are in the development checklist.

Phase B provides the research path with explicit abstention and uncertainty. It does
not complete execution-grade data acceptance: first-release archives, exact rule
binding, quote/depth source times, versioned real fees, calibrated forecasts and
settlement evidence remain unverified. No forecast accuracy, historical profit,
calibration, independent resolved-event count or trade readiness is claimed.
The whole synthetic fill/settlement demo belongs to Phase C. Next milestone is the
isolated paper-account/ledger foundation, retaining these data gates; no simulated
entry may bypass them. Browser visual inspection and runtime deployment are untested.
