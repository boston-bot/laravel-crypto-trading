# Prediction market research — Phase A

December 7 Central / December 8 UTC owner amendment: continue **provisional
prospective research with available information**, retaining original assumptions
and appending later reviews. Implemented default-off manual registration/capture/
retrospective records using existing immutable journals; first native observation
saved with fresh BLS evidence and an explicitly stale stored quote. No current cost
estimate, paper admission, order or persistent activation. External qualification
remains open and no longer blocks this observational cohort.
[Policy, native records and operation](PREDICTION-PROSPECTIVE-RESEARCH.md).

December 6, 2026. Source implementation only; not deployed or enabled.
The owner supplied [the original specification](../../PREDICTION_MARKET_ENGINE.md).
Repository instructions govern implementation. This page records the Phase A
checkpoint. [Phase B research](PREDICTION-MARKETS-PHASE-B.md) now supersedes the
fixture-only restrictions below. [Phase C synthetic accounting](PREDICTION-MARKETS-PHASE-C.md)
now provides the fixture fill/settlement exercise; real-data gates and Phases D–E remain open.

## Review and architecture

The checkout was clean at `f67d68a`. Installed/locked dependencies are Laravel
12.70.0, PHP 8.5.12, Brick Math 0.14.8, MCP SDK 0.8.1 and PHPUnit 11.5.55.
The application already has authenticated Blade console pages, operator gates,
CSRF/privacy middleware, PostgreSQL schema guards, exact-decimal utilities,
separate broker read/write gateways, paper ledgers, dedicated monitoring/research
queues, and supervised deployment tooling. Vite builds the existing console assets.
There is no repository CI workflow. No dependency or framework upgrade is needed.

This increment reuses those facilities and introduces no strategy engine, broker
client, LLM call, scheduler registration or queue worker. The inherited OpenAI
research implementation remains disabled and is not reused. No external API was
queried, no provider capability verified, and no credential is needed for Phase A.
The original specification's Robinhood-access discussion is a design assumption,
not a newly verified broker contract. No external-venue/Robinhood equivalence is
claimed. An external adapter must verify current official documentation in Phase B.

The module uses `App\Services\PredictionMarkets`, matching existing service
conventions. `PredictionMarketDataProvider` exposes paginated discovery and
capabilities only. `MarketPage` and `MarketSnapshot` define the boundary. A record
contains exact contract semantics and an independently quoted binary YES/NO book.
Separate detail, book and settlement methods are deliberately deferred until a
verified adapter requires them. Missing depth/fees/settlements are capabilities
marked unavailable, never fabricated records.

The fixture is fixed, local, synthetic and dated; it does not roll forward with
wall time. Old fixture quotes correctly become stale. There is no fixture
settlement or forecasting model. No provider URLs or arbitrary files can be
supplied through the command. Rules and text are stored as data and escaped by
Blade; source identifiers are not fetched or rendered as active links.

## File map and delivered behavior

- `config/prediction_markets.php`: independent default-off research and paper flags,
  three supported categories, 60-second freshness, 10-page/75-market bounds.
- `app/Services/PredictionMarkets`: configuration validation, read-only provider
  contract, local fixture adapter, snapshot validation and atomic ingestion.
- `resources/fixtures/prediction-markets/markets.json`: clearly synthetic CPI
  contract, independent YES/NO prices and deliberately unavailable fees/depth.
- `database/migrations/2026_12_06_000043_create_prediction_market_foundation.php`:
  `pm_events`, `pm_markets`, `pm_snapshots`, `pm_runs`, all in the configured
  application schema. No cash, account, order or execution tables are added.
- `PredictionDiscoverCommand`: explicit fixture import/dry run with an authorized
  server-side operator identity. No runtime settings are changed by the command.
- `PredictionMarketController`, its Blade view and the conditional console link:
  operator-scoped market explorer with bounded pagination/category filters,
  source/retrieval times in America/Chicago, rules/provenance and block reasons.
- Feature/integration tests and a guarded concurrent-ingestion worker: failure
  atomicity, scoping, escaping, timestamps/decimals, duplicate/revised records,
  configuration safety, database placement and immutable history.

Market/event identities are immutable and scoped to an operator. A provider cannot
reassign an existing contract to another event or change its category/correlation
group. Full bounded pagination validates before one publishing transaction.
Conflicting duplicates, unknown categories, malformed rules/prices, future source
times, cursor loops and partial reads reject the entire import. Unknown lifecycle
statuses are retained as unavailable. Missing prices stay null/unavailable.
Prices must be quoted decimals in [0,1] and exact multiples of a positive tick;
YES and NO asks need not sum to one. Only USD binary $1 payout records are accepted.
Initial timestamp input accepts exact whole-second UTC `YYYY-MM-DDTHH:MM:SSZ`;
a future adapter must normalize its documented timestamp format explicitly.

Each changed source record adds a snapshot; repeats retain the first snapshot and
its retrieval time. Every completed read still adds a run record. `source_hash`
is SHA-256 of the JSON-encoded decoded source record (key order preserved), not an
HTTP byte-stream hash; the normalized status is excluded. `rules_hash` identifies
rule content. A changed rule always remains unverified; nothing automatically
approves it. Snapshot JSON is public synthetic data, not broker/account evidence.
No private financial data or credentials are copied into these tables.

PostgreSQL triggers reject updates/deletes of all four tables. Identity and
snapshot unique constraints make concurrent imports converge. Run records capture
start/end/config hash/count and a sanitized final outcome. A failed read publishes
only `INGESTION_REJECTED`, without exception text. Dry runs write nothing, including
run records. A process killed before its publishing transaction leaves no partial
revision and no final run record; durable job-start/heartbeat recovery is future
scheduler work. The source increment does not claim unattended operation.

## Configuration and operation

```dotenv
PREDICTION_MARKETS_ENABLED=false
PREDICTION_MARKETS_PAPER_ENABLED=false
```

Validation runs at module entry, rather than global application bootstrap: invalid
prediction configuration must not take existing equity/crypto controls offline.
Unknown flag values/bounds/categories fail closed. Setting paper enabled is refused
because simulation does not yet exist. The console link is hidden while research
is off; the authenticated explorer returns 404. Disabled ingestion does not call
its provider or write runs. The module has no web mutation endpoint. Its explorer explicitly supplies an
unbound console context so existing live activation/pause forms cannot appear
on this research page, even when the operator has a bound live account.

After a separately reviewed deployment/migration, an operator may explicitly
choose to enable research for fixture inspection only, keeping paper disabled:

```sh
php artisan prediction:discover --fixture --actor=<operator-id> --dry-run
php artisan prediction:discover --fixture --actor=<operator-id>
```

The import command requires an existing user allowed by `operate-finances`.
A dry run validates the same inputs and persists nothing. It does not activate
research. Visit `/mcp/prediction-markets` as that operator. Every record remains
blocked by synthetic data, unverified rules/mapping, unknown fees and missing depth.
No forecasts, eligible signals, fills, cash allocation or settlements are implied.
There are no scheduler/worker requirements for this manual Phase A path.

Use the existing operator deployment guide: preserve private configuration, back
up, verify database identity and quoted `mcp_trading` search path with the doctor,
then apply the additive migration with the migration credential and verify runtime
DML grants. This change applied migrations only to `mcp_trading_test`, never the
operator database. No backfill or runtime deployment occurred.

Rollback disables both flags and returns to the prior application release while
retaining the new tables. `down()` deliberately refuses destructive rollback,
consistent with the repository's immutable research history. Test coverage verifies
that refusal and migration re-execution. Do not use migration reset/rollback on an
operator database. SQLite is a fast fixture environment; PostgreSQL enforces the
history triggers and is the authoritative persistence target.

## Phase checklist

- [x] A: repository review, isolated configuration, migration, provider boundary,
  synthetic adapter, immutable atomic ingestion, structural rule validation,
  final run logging, authenticated market explorer and tests.
- [x] B source research path: see [Phase B](PREDICTION-MARKETS-PHASE-B.md);
  original-vintage and execution-grade data gates remain open.
- [x] C fixture-only accounting: see [Phase C](PREDICTION-MARKETS-PHASE-C.md);
  no real-market simulated entries or official provider settlement enabled.
- [ ] D: point-in-time replay, calibration, benchmarks and experiment manifests.
  [Phase D foundation](PREDICTION-MARKETS-PHASE-D.md) now implements synthetic
  release-vintage replay, frozen manifests and descriptive scoring only; qualified
  real history and calibration acceptance remain open.
  [V2 scoring/calibration](PREDICTION-FORECAST-CALIBRATION.md) adds numerical log
  loss and frozen synthetic calibration; it does not close those real-data gates.
  [V3 robustness](PREDICTION-ROBUSTNESS.md) adds grouped uncertainty/stress mechanics
  while retaining those qualification limits.
- [ ] E: review actual research evidence, operational acceptance and handoff.

Specification adjustments: four foundation tables rather than prematurely creating
all 15 suggested entities; structural rule completeness is distinct from verified
semantics; public synthetic JSON is not encrypted private account evidence; no
periodic collection is added before a provider is verified. No paid AI, live adapter
or live flag will be introduced. Future simulation must reuse shared decimal,
risk/accounting conventions and execution isolation, rather than duplicating the
existing strategy engine. Provisional research capital/risk defaults are not yet
applied policy and have no effect on any existing account.

## Verification

See the development checklist for the final commands and results. Final focused
SQLite tests passed 34 tests / 122 assertions; PostgreSQL passed 37 / 182
(including the two existing schema-placement tests),
including three concurrent workers, trigger enforcement, schema placement,
rollback refusal and migration re-execution. Earlier test harness failures were
corrected: PHPUnit's boolean env conversion required explicit `(false)` values,
and a test initially referenced the wrong existing intent table name. The first
broad PostgreSQL run was interrupted after migration errors: PostgreSQL functions
survive test table resets, so the new immutable-history function now uses
`CREATE OR REPLACE`, matching existing migrations. Schema rebuild and redeployment
tests pass with the correction. A subsequent fail-fast regression run reached
480 tests / 3,281 assertions with one existing console action-allowlist failure
and one skip. The same failure reproduced with HEAD versions of both shared
routes and layout restored: `ConsoleInterfaceTest` omits `mcp.live.decision`
although the existing Control Center renders that form. Those original files were
then restored to the prediction increment. No allowlist or existing form was
changed to hide the failure. The final non-fail-fast regression outcome is recorded
in the checklist: 974 tests / 6,757 assertions, one reproduced existing failure
and one skip; all other tests passed. The final focused run includes the later
research-page live-control isolation regression, which was added after the broad
suite had enumerated its tests. `npm run build`, Composer validation/platform
checks, targeted Pint and `git diff --check` passed.

Not verified: real provider access, economics/forecast quality, ledger/fill/settlement
acceptance (future phases), browser visual inspection and runtime deployment. These
are not claimed as passed. Next milestone is Phase B, initially one authoritative
category and one documented provider; missing entitlements must remain explicit.
