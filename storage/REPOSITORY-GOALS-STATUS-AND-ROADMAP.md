# Repository goals, completed work, and remaining roadmap

**Repository:** `laravel-crypto-trading`  
**Reference snapshot:** December 7, 2026, Central / December 8, 2026, UTC  
**Written:** December 8, 2026, 03:22 UTC  
**Location:** `storage/REPOSITORY-GOALS-STATUS-AND-ROADMAP.md`

This is a consolidated reference for the owner and future development sessions.
It covers the whole repository, including the current prediction-market work.
It summarizes repository instructions, implementation evidence, deployment records,
and the latest completed session. It is not a fresh audit of all running services,
account balances, positions, credentials, or trading switches.

A feature can be implemented and tested without being deployed, enabled, or accepted
as an investment strategy. Those distinctions matter throughout this document.
Where an older checkpoint conflicts with a later owner decision or verified
checkpoint, use the later evidence and the standing repository instructions.

## Contents

1. [What this repository is for](#1-what-this-repository-is-for)
2. [Architecture and operating rules](#2-architecture-and-operating-rules)
3. [Overall status](#3-overall-status)
4. [Equities and investing operations](#4-equities-and-investing-operations)
5. [Crypto track](#5-crypto-track)
6. [Prediction markets and Kalshi](#6-prediction-markets-and-kalshi)
7. [Latest provisional study](#7-latest-provisional-study)
8. [What remains and recommended sequence](#8-what-remains-and-recommended-sequence)
9. [Verification and deployment state](#9-verification-and-deployment-state)
10. [How to resume work](#10-how-to-resume-work)
11. [Reference map](#11-reference-map)

## 1. What this repository is for

The goal is to evolve this Laravel repository into a **local investing operations
application** running on the owner's Mac. It brings together account monitoring,
persistent research, deterministic strategy evaluation, risk controls, a private
dashboard, alerts, paper evaluation, and separately authorized bounded execution.

The first release focused on read-only monitoring of the Robinhood agentic account.
Later work added paper systems and a controlled equities execution boundary. Crypto
and prediction-market research are separate tracks within the same application.
The repository name reflects its crypto origins; it no longer describes the full
scope of the product.

The application is intended to make investment activity observable and reproducible:
what information was available, which version of the rules applied, what the system
recommended or refused, what the owner chose, and what the broker actually confirmed.
It must preserve unknowns rather than invent data, fills, historical availability,
or performance.

Successful implementation does not establish a profitable strategy. Research,
operational readiness, paper acceptance, and permission to use real capital are
separate decisions with separate evidence.

### The owner's strategy/execution split

Adopted October 18, 2026:

| Component | Responsibility |
|---|---|
| ChatGPT scheduled strategy tasks | Outside this repository, under the owner's subscription. Research equities approximately every 30 minutes and maintain dedicated Robinhood watchlists. Supply symbols only; no prices, sizes, or trade decisions. |
| Dedicated watchlists | The bridge into the local app. “Core candidates” and “Growth opportunities” nominate symbols for evaluation. “Awaiting price or evidence” only warms up data collection. Membership is never a buy signal. |
| Local Laravel application | Pull watchlists on the configured five-minute cycle, collect its own data, check eligibility, profile symbols, assign playbooks, evaluate entries/exits, enforce owner policy, and make deterministic decisions. |
| Robinhood agentic MCP execution service | Receives orders only through the app's separate, authorized execution boundary. The monitoring gateway cannot submit orders. |

There is no paid LLM API in continuous operation. Older in-app AI research and
paper-decision components remain historical/superseded functionality and must stay
disabled. They are not the current strategy architecture.

## 2. Architecture and operating rules

### Technology and ownership

- Laravel/PHP owns scheduling, application state, rules, risk, order lifecycle,
  dashboard, alerts, and audit records.
- PostgreSQL is authoritative; the target schema is **`mcp_trading`**. The database
  containing it is discovered, not inferred from the schema name. The last verified
  runtime identity was database `postgres`, schema `mcp_trading`, role
  `mcp_trading_runtime`.
- Automated PostgreSQL tests use the separate guarded database **`mcp_trading_test`**.
- Existing PHP services and shared decimal/risk/accounting components are reused.
  A second strategy engine or independent database writer is outside the design.
- Google Sheets may be an export/archive, not the system of record.
- Lockfile versions at this snapshot include Laravel **12.70.0**, MCP SDK **0.8.1**,
  Brick Math **0.14.8**, and PHPUnit **11.5.55**. The latest regression ran on
  PHP **8.5.12**. These are snapshot facts, not instructions to upgrade dependencies.

### Rules that remain in force

1. **Exact arithmetic:** currency, quantity, fees, and risk calculations use decimal
   strings and explicit rounding, never binary floats.
2. **Reproducible decisions:** store rule/parameter versions, watchlist revisions,
   input fingerprints, source times, retrieval times, completeness, and provenance.
3. **Unknown is not zero:** missing/stale evidence yields unavailability or abstention.
4. **Untrusted inputs:** broker text, research pages, watchlists, documents, and model
   responses cannot change risk limits, credentials, permissions, or operating mode.
5. **Separate authority:** account authorization, strategy sleeve, simulation mode,
   live mode, and owner policy have distinct controls.
6. **Safe submission:** persist immutable intent before sending, use stable logical
   order identity, recheck current evidence/policy at submission, and reconcile
   ambiguous outcomes before new exposure. Never blindly resend after a timeout.
7. **Watchlist limits:** read configured lists as one immutable revision; enforce the
   75-item caps. Failed reads receive at most a 30-minute last-valid grace period
   for new entries. Removed symbols receive no new entries; held-position exits
   continue independently.
8. **Private, scoped operation:** authenticated operator access, CSRF protection,
   account scoping, encryption where required, and redacted errors/logs.
9. **Decision tracing:** recommendations and owner choices stay separate in encrypted,
   account-scoped history. A journal note alone never changes execution. Position
   selling suspensions/resumptions use their explicit versioned controls.
10. **Local pull architecture:** no inbound tunnel/webhook from cloud strategy into
    the Mac. The application reads watchlists; it does not edit them.
11. **Controlled change:** additive migrations, preserved history, meaningful tests,
    fake external services in tests, and no live order used as a test.

## 3. Overall status

| Area | Completed or available | Still open |
|---|---|---|
| Foundation and monitoring | Secured Laravel/PostgreSQL app, read-only Robinhood integration, durable snapshots, dashboard, risk observations, operations tooling | Ongoing operational maintenance and provider coverage limits |
| Research support | Persistent evidence, thesis/review support, summaries, encrypted decision tracing | Retirement of superseded AI components; current research acceptance |
| Equities rules and paper | Watchlists, eligibility/profile/playbook/signal machinery, sizing/cost controls, simulators, historical research, independent forward-paper books | Full M5 acceptance and sufficiently observed prospective comparisons |
| Equities execution | Durable intent lifecycle, separate gateway, policy/activation controls, reconciliation, emergency stop/buy pause, recovery fencing; documented prior owner-authorized operation | M6 remains partial; remaining recovery/cancellation/operational acceptance and ongoing observation |
| Crypto | Legacy live path contained; Coinbase public data; shared-engine paper/replay implementation and documented activation | Research acceptance, candidate/policy decisions, full venue execution and 24/7 acceptance |
| Prediction markets | Phases A/B research foundations, Phase C fixture accounting, native Kalshi monitoring and evidence tooling | Real-market paper qualification; Phase D/E acceptance; no Kalshi execution boundary |
| Current Phase D work | Synthetic vintage replay, log loss, frozen calibration, robustness reports, provisional prospective captures and appended reviews | Qualified real historical evidence, actual outcomes, prospective scoring and economic validation |

**There is no blanket statement that all brokerage activity is disabled.** Prior
owner-authorized equities activation and real broker-confirmed outcomes are recorded
in the project history. This document neither changes nor freshly verifies current
equities activation. The latest prediction research work created no order and left
its persistent research/paper gates off. Crypto live execution remains outside the
completed/authorized work described here.

## 4. Equities and investing operations

### M0–M2: foundation, connectivity, monitoring — delivered

Completed capabilities include:

- Safe schema placement, isolated tests, default-off controls, operator authorization,
  decimal handling, redaction, and readiness checks.
- App-owned Robinhood OAuth, encrypted credentials, renewal/reconnect behavior,
  explicit eligible-account binding, reviewed tool schemas, bounded pagination,
  and scoped portfolio/position/order/instrument/quote reads.
- Staged versus complete snapshots, idempotent publication, position reconciliation,
  exposure/risk observations, freshness, incidents, policy history, and outbox records.
- Private dashboard views, archive preview/import/quarantine, source hashes, and
  explicit performance limitations when flow history or baselines are unavailable.

Unsupported account history, missing source timestamps, and incomplete asset-class
coverage remain explicit limitations rather than inferred facts.

### M3: research and decision support — delivered, with superseded AI portions

Evidence persistence, research/watchlist views, thesis review, summaries, cache and
serialization support were implemented. Historical API-backed research/budget
components also exist, but the October 18 direction supersedes their use in
continuous strategy, sizing, or execution. Keep those AI paths disabled; remove them
only through a planned, tested change.

### M4: local operations / Release 1 — accepted with a documented waiver

Delivered operations include supervised local services/workers/scheduler,
health checks, external alert delivery, independent heartbeat monitoring, encrypted
backups and isolated restore drills, and recorded Mac restart/logout/sleep/network
recovery checks.

The owner accepted M4 on October 18 while **waiving the seven-session monitoring
period: 0 of 7 proving sessions were completed**. This is acceptance under a waiver,
not a passed endurance test. Mac uptime, login/unlock requirements, sleep, power,
network access, and service recovery remain real operating constraints.

### M5: deterministic strategy and paper evaluation — substantial implementation, partial acceptance

Implemented increments cover:

- Versioned owner policy and separate virtual portfolios/accounting.
- Dedicated watchlist intake and immutable membership revisions.
- Eligibility/reference-data checks, corporate-action and earnings coverage,
  exchange calendars, daily symbol profiles, SPY filter, and playbook assignment.
- Reproducible five-minute signals, risk-based sizing, position/cash/sleeve limits,
  realistic versioned fee and adverse bid/ask/slippage models.
- Opening valuations, batch collection, external-order incident controls,
  synthetic simulation, and separately gated real-data paper fills.
- Historical daily/intraday research through the existing rules engine, with
  selection-bias, daily-bar, flat-start, and point-in-time limitations retained.
- Independent baseline/candidate forward-paper portfolios, frozen study definitions,
  immutable journals, gap-aware coverage, and deterministic replay verification.

A paired forward-paper trial was registered and deployed November 27. Its review
criteria include **60 paired adequately observed sessions and 30 closed trades per
book**. Those are acceptance targets; this document does not claim they have been
reached. Its reviewed-cost expiry on **December 31, 2026** requires an explicit
versioned amendment before continuation into 2027.

Remaining M5 work includes sufficient prospective evidence, after-cost comparisons
and reports, provider/data coverage acceptance, any unresolved fractional/session
constraints, and deliberate retirement of superseded AI code. Historical results
and tested plumbing do not establish live strategy quality.

### M6: bounded live execution — implemented increments and prior operation, partial acceptance

Delivered increments include:

- Immutable order intents, per-account serialization, dispatch lifecycle/outbox,
  stable identity, and conservative unknown-outcome handling.
- Versioned live owner policy, explicit account activation, final submission checks,
  broker approval handling, separate write sessions, and pinned write contracts.
- Broker-confirmed outcome/fill reconciliation and deduplication, owner linking of
  ambiguous outcomes, submission receipts, and incident visibility.
- Automatic reconcile-first cycles, bounded attempts per slot, emergency disable,
  buy pause, and authenticated owner controls.
- Recovery checkpoint fencing outside ordinary database backups and restore tests.

Documented deployments and owner-authorized activity began in October. Subsequent
incident repairs and broker-confirmed reconciliation exist; it would be inaccurate
to describe this track as having no execution implementation or no historical fills.

M6 remains partial. Ordinary observed operation, remaining cancellation/recovery
acceptance, disaster reconstruction/rearm, and host limitations must be addressed
under the existing owner policy. Current activation requires inspecting current
runtime evidence; historical flags do not prove today's state.

The November 27 live policy experiment and December 4 quote-contract repair are
separate documented changes. They do not authorize changing the frozen independent
paper study or backfilling outage intervals as live observations.

## 5. Crypto track

The owner adopted a separate C0–C7 track on October 22. It reuses the same PHP
rules/risk/accounting engine and future execution boundary as equities.
Coinbase and Robinhood Crypto legacy integrations are distinct from the Robinhood
agentic equity-account integration.

| Milestone | Snapshot status |
|---|---|
| C0 — containment | Delivered legacy live-path retirement and independent venue write gates. `TradeExecutionService` is paper-only; non-paper legacy approval/submission is refused. Full key-permission verification remains incomplete for Robinhood Crypto. |
| C1 — data | Coinbase public products/quotes/candles and provenance are implemented/deployed. Authenticated full account/order monitoring is not implied by configuring keys. |
| C2 — rules/costs | Shared-engine eligibility, profiles, sizing, explicit fees, and a separate virtual sleeve exist; owner paper policy and stored-data activation were recorded. Combined acceptance remains open. |
| C3 — paper/replay | Paper lifecycle, simulated limit fills/exits, fee refresh, dashboard, history/replay and deployment evidence exist. Observation and strategy acceptance remain open. |
| C4 — execution boundary | Pending crypto acceptance/integration with the shared M6 boundary. |
| C5 — venue order adapters | Pending bounded limit-order adapters and fault/recovery tests. |
| C6 — 24/7 operations | Pending full always-on hosting, supervision/reconcile-first restart, overnight alerts and recovery acceptance. |
| C7 — live pilot | Pending separate owner authorization and bounded pilot acceptance. |

The recorded initial paper policy used $400 virtual cash, 5% risk per trade, a 25%
position cap, three open positions, and a 5% daily loss pause. These are historical
paper-research settings, not new live instructions or proof of current settings.

Research did not establish an acceptable profitable strategy. Recorded replay and
variant comparisons were weak/negative; later preregistered candidates also did
not pass every preset rule. Trend/momentum candidate playbooks were built, with
policy choice and acceptance still separate. Forward-paper acceptance calls for
at least four weeks and 30 closed trades plus an after-cost comparison; elapsed
calendar time alone is insufficient.

## 6. Prediction markets and Kalshi

This is the current active development/research focus. It is a separate research
track, initially centered on monthly US CPI contracts. Monitoring and research
capabilities do not constitute Kalshi trade authorization.

### Delivered foundations

| Phase / increment | What is complete | Boundary |
|---|---|---|
| Phase A | Isolated configuration, provider boundary, synthetic data, immutable atomic ingestion, structural rule validation, authenticated explorer and tests | Structural completeness does not verify contract interpretation. |
| Phase B | Fixed public Kalshi CPI and BLS adapters, immutable evidence/forecasts/evaluations, descriptive baseline, abstention, hypothetical binary economics and benchmarks | Current-vintage BLS data is not initial-release history; research output is not an entry signal. |
| Phase C | Separate fixture-only paper accounts, cash/reservations/risk limits, later-book partial fills, exits/expiry, settlement corrections and reconciliation | Complete for synthetic accounting; real-market paper entries remain blocked. |
| Native Kalshi monitoring | Owned encrypted account binding, scoped read-only observations, fill evidence, decision history, scheduled-read implementation and prepared policy context | Primary/event-exchange-0 and supported history scope are explicit; full account/cash-flow completeness is not established. |
| Data/evidence tooling | Batched public books/series, authenticated bounded stream capture, immutable requests/results, conditional fee/rounding studies | Quote source time and applicability remain qualification questions. |
| Document/fee context | Public and owner-supplied document retention, hashes, conditional bindings, fee-change evidence, encrypted owner account-fee assumptions | A retained PDF or prepared fee context does not establish which rules/rates govern the account and market. |

### Phase D: implemented research mechanisms, acceptance still partial

Completed in the current source tree:

- Synthetic release-vintage datasets and deterministic chronological replay.
- Frozen experiment manifests and separate development/holdout results.
- Brier score, reliability summaries, fixed benchmark comparisons, and decimal
  **log-loss scoring**.
- Histogram calibration fitted only on the calibration split, frozen before
  validation/holdout, and compared on matching event cohorts.
- Grouped uncertainty and prespecified stress reports; related contracts are grouped
  to avoid counting them as independent events.
- A default-off official CPI archive candidate collector with strict parsing,
  byte retention, hashes, and actual retrieval times.
- A default-off provisional prospective study journal, frozen assumptions, actual-time
  captures/abstentions, and encrypted appended retrospective reviews.

Synthetic calibration testing did not establish improvement; the larger fixture's
calibrated scores were slightly worse. Fixture results prove mechanics and preserve
failure evidence. They do not validate real-world calibration or profitable trading.
Execution-cost stresses remain unavailable where source evidence is missing.

### What remains unverified

| Question | Last recorded evidence | What remains |
|---|---|---|
| Original CPI release history | Official archive read returned HTTP 403 | Permitted initial-release bytes, correction/vintage review, and defensible historical availability |
| Official fee schedule acquisition/applicability | Fee PDF returned HTTP 429; owner-supplied records retained | Authenticated schedule/version and applicability to the owner's direct account |
| Governing settlement terms | Current CPI PDF was retrieved and hash-matched; sampled market text still differs | Resolve governing contract/amendment/rulebook versions and the shutdown-language inconsistency |
| Actual fee replay | Sampled stored monitoring scope had no matching fills/settlements | Actual sufficiently complete per-order fills, liquidity identity, sequence/carry and applicable rates |
| Quote/depth freshness | Receipt times are known; authoritative source clock remains unqualified | Evidence suitable for executable fills/real-market paper admission |
| Forecast quality | Synthetic replay plus first provisional observation | Real outcomes, adequate prospective coverage, calibration and benchmark comparisons |

The owner reported **no written provider confirmation yet**. No clarification
message was sent by the implementation work. The archive and fee-PDF failures are
recorded checks, not claims that these endpoints will always fail.

Phase E—review of actual research evidence, operational acceptance and handoff—remains
open. There is no implemented/activated Kalshi order-submission boundary in this
track, and no verified real-market paper or live investment-performance acceptance.

## 7. Latest provisional study

### Owner decision

The owner explicitly chose to **continue using available information and do a
retrospective when more information arrives**. External qualification therefore
no longer blocks this observational research cohort. It remains open for any later
claim of verified economics, settlement applicability, or trading readiness.

The exact owner choice and separate recommendation were saved in encrypted,
connection-scoped decision history: **decision 4**, recorded December 8 at
**02:42:08 UTC**. No unknown message timestamp was fabricated.

### Implemented behavior

- Registration freezes the method fingerprint, baseline version, fee/rounding
  assumptions, evidence basis, and receipt-age limits.
- Capture retains owned immutable market/evidence inputs, source hashes and original
  receipt times, with actual capture time. No historical as-of can be supplied.
- Evidence older than 300 seconds abstains; quote receipts older than 60 seconds
  produce no unit cost/conditional economics. Closed markets abstain.
- Missing inputs remain explicit. Current-vintage data never becomes historical
  initial-release evidence merely because it was saved.
- A later retrospective is a separate encrypted record bound to the original UUID
  and fingerprint. It does not overwrite the original probability, inputs, or time.
- Repeated identical UUIDs retain original results; changed inputs cannot reuse an
  identity. Interrupted claims stay visible and are not blindly recomputed.
- Qualification, paper eligibility, and execution authorization remain false. No
  order, settlement label, realized P&L, or fabricated outcome is created.

### First native record

| Item | Retained result |
|---|---|
| Study UUID | `079fe808-448d-4ddb-9c89-2ad38e16b7a9` |
| Registered | December 8, 2026, **02:57:36.804998 UTC** |
| Capture UUID | `89d20181-0c81-41c9-90af-521bce00c4ab` |
| Capture time | **02:57:37.957373 UTC** |
| Selected market | `KXCPI-26NOV-T-0.1`, snapshot 19; earliest closing owned open CPI market, then ticker alphabetically |
| Market refresh | Rejected by the adapter; no partial revision published. Underlying cause not established. |
| Stored market receipt | December 7, **14:19:23.741229 UTC**; stale for cost estimation |
| BLS read | Completed, evidence 1, retrieved December 8, **02:57:37.919666 UTC** |
| Forecast | Uncalibrated empirical `p_yes = 0.916666666666666667`, 22 samples, training cutoff October 2026, conditional on stored public rules |
| Cost/economics | Null for both sides because the stored quote is stale |
| Qualification / paper / execution | All false |

The probability is a research observation, not a recommendation or a verified
settlement probability. There are no outcome labels or scores yet for this cohort.
Log-loss and calibration work remains within Phase D; the prospective cohort can
only be scored when appropriately sourced outcomes become available.

This was a **bounded one-shot process**, not a recurring collection rollout. It
loaded the new helpers into the existing runtime and used process-only research
gates. Readback verified the saved fingerprint and persistent main, observation,
paper, and prospective gates all false. No deployment, migration, scheduler change,
account policy change, or broker mutation occurred.

Full hashes, commands, and source distinctions are in
[the prospective study record](../docs/mcp-trading/PREDICTION-PROSPECTIVE-RESEARCH.md).

## 8. What remains and recommended sequence

### Current priority: continue the provisional CPI cohort

1. Collect further actual-time observations or explicit abstentions, preserving
   original source times and missing coverage. Investigate the market-refresh
   rejection without relaxing validation or disguising stale data as current.
2. If ongoing collection is desired, separately implement/deploy/verify its bounded
   operating procedure. The latest one-shot work did not start a recurring job.
3. Append later fee/rule/provider information as retrospective records referencing
   the original capture; retain actual new-information receipt times.
4. Acquire and version outcome evidence when available, including disputed,
   corrected, or unresolved settlement states. Do not invent labels.
5. Add separately versioned prospective scoring/comparisons: coverage, baseline,
   Brier/log loss, calibration and uncertainty, with adequate sample-size caveats.
6. Evaluate whether the accumulated evidence supports the next research milestone.
   A first observation or a passing suite does not complete Phase D or Phase E.

### Qualification work can continue in parallel

- Obtain defensible original-release vintages and historical availability for true
  point-in-time replay.
- Resolve governing contract/amendment/rulebook applicability and conflicting text.
- Verify actual account fee applicability and replay real sufficiently complete fills.
- Establish appropriate quote/depth timing and cost evidence before real-market
  paper admission.
- Complete real-data validation, operational acceptance and a separately reviewed
  handoff before considering a Kalshi execution boundary.

Waiting for a provider reply is **not** required to continue the provisional
observational cohort. Proceeding provisionally does not turn assumptions into facts.

### Remaining equities and crypto work

- Continue equities paper observation and review against the frozen criteria; keep
  gaps visible, maintain cost validity into 2027 through explicit versioned review,
  and do not silently change the hypothesis or reset study history.
- Finish unresolved M5 data/replay/performance acceptance and retire superseded AI
  components in a scoped change.
- Finish M6 recovery/cancellation/operational acceptance and observe actual outcomes
  under existing authorization. Inspect current runtime before any operational action.
- Complete crypto strategy/paper acceptance and the owner candidate-policy decisions.
- Implement/review crypto C4–C6 execution/venue/24-hour operations work before any
  separately authorized C7 pilot. Never re-enable the retired legacy live path.
- Maintain backups/restores, alerts, schema-contract reviews, security/dependency
  maintenance, and host uptime. A prior successful drill does not replace monitoring.

## 9. Verification and deployment state

### Latest completed regression

The immediately preceding implementation session ran the full guarded PostgreSQL
suite with a 256 MiB PHP memory limit:

```sh
php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error
```

Result: **1,377 tests, 9,059 assertions, two skipped tests, no failures**.
Runtime was approximately **2m55s**, memory **131 MiB**. The earlier console
allowlist failure is repaired and absent from this full run. Skips remain recorded;
they are not passed acceptance tests.

Additional latest checks:

- Prospective feature tests: **14 tests / 59 assertions**, SQLite.
- Prospective PostgreSQL persistence/concurrency test: **1 test / 31 assertions**,
  including concurrent registration/capture/review and immutable update/delete refusal.
- Composer validation, focused Pint and diff checks passed.
- No frontend assets changed in the latest implementation; no frontend build was needed.
- External HTTP/broker clients are faked in automated tests; the native research
  observation was a separate, explicitly bounded public-read operation.

This reference-writing task does not change application code or rerun the full
suite. The test figures above are retained evidence from the preceding session.

### Source versus deployment

- Checkout HEAD at reference time: **`b8e8350`**. The tree contains uncommitted Phase D,
  archive, calibration/robustness, prospective, test, and documentation changes.
  Do not treat HEAD alone as containing that work, or discard it as unrelated noise.
- The latest documented standard Kalshi deployment includes fee-context source
  **`8012a6f`** and correction **`927be35`**, with migration **`000051`**, batch 32.
- Replay migration **`2026_12_07_000052_create_prediction_replays.php`** is additive,
  implemented/tested in the dedicated test database, and **not deployed** to runtime.
- The prospective journal reuses existing immutable request/result tables and
  requires **no new migration**. The first native one-shot did not deploy its new
  source or persistently enable its gate.
- Development checkout: `/Users/joe/Documents/GitHub/laravel-crypto-trading`.
  Documented runtime application: `/Users/joe/Services/investing-ops/app`.
  Editing the checkout is not the same as deploying the runtime.

Before a later rollout, inspect all current Git changes and follow the established
backup/restore, committed-revision deployment, schema-owner migration, readiness,
privacy, permission-preservation and worker checks in the operator guide.
This document authorizes no rollout or activation.

## 10. How to resume work

For a future session:

1. Read this reference, then the repository's `AGENTS.md` and the documentation index.
2. Inspect current Git status, code and the newest checklist entries. Preserve
   unrelated and unfinished work. Historical unchecked items may have later evidence;
   do not use an old paragraph as today's operational truth.
3. Select one scoped milestone/increment. Current research priority is provisional
   prospective observation and later review, not waiting indefinitely for qualification.
4. Consult the relevant implementation/evidence document below and inspect actual
   runtime state only when the task requires it. Do not import credentials from chat
   or browser sessions, or read private values merely to produce a status summary.
5. Implement with meaningful fake-client and guarded PostgreSQL checks as appropriate.
   Keep source implementation, deployment, activation, and acceptance distinct.
6. Record actual owner investment choices in the appropriate encrypted account-scoped
   decision history; explanatory Markdown alone is not a trading control.
7. Update the checklist and this reference when verified behavior or owner decisions
   change. Preserve original dated evidence and append retrospective conclusions.

Repository continuity comes from local documentation, Git history and verified
state. The standing agreement says not to consult Hjarni for this repository unless
the owner explicitly requests it.

## 11. Reference map

All links below are relative to this file in `storage/`.

| Reference | Use |
|---|---|
| [Repository instructions](../AGENTS.md) | Current product direction, authority, invariants and working agreement |
| [Documentation index](../docs/mcp-trading/README.md) | Entry point and dated recent changes |
| [Implementation plan](../docs/mcp-trading/IMPLEMENTATION-PLAN.md) | Architecture and milestone specification; read with later owner amendments |
| [Development checklist](../docs/mcp-trading/DEVELOPMENT-CHECKLIST.md) | Acceptance criteria, completed checks and chronological evidence |
| [Mac setup and operations](../docs/mcp-trading/MAC-SETUP-AND-OPERATIONS.md) | Runtime deployment, supervision, backups and recovery |
| [Decision tracing](../docs/mcp-trading/DECISION-TRACING.md) | Recommendations, owner choices, retrospective reviews and selling controls |
| [M5 strategy design](../docs/mcp-trading/M5-DESIGN.md) | Deterministic equities direction and owner policy history |
| [Independent forward-paper trial](../docs/mcp-trading/FORWARD-PAPER-TRIAL-2026-11-27.md) | Paired research books, coverage and review criteria |
| [Live entry policy experiment](../docs/mcp-trading/LIVE-MARKET-ENTRY-PILOT-2026-11-27.md) | November policy change, application and remaining activation evidence |
| [Automatic equities execution](../docs/mcp-trading/M6-AUTOMATIC-EXECUTION-EVIDENCE.md) | Bounded orchestration, activation and actual operation history |
| [Execution recovery](../docs/mcp-trading/M6-RECOVERY-TEST-EVIDENCE.md) | Restore/replay safeguards and remaining recovery limits |
| [Submission receipts](../docs/mcp-trading/M6-SUBMISSION-RECEIPTS.md) | Broker identity, unknown outcomes and reconciliation |
| [Quote contract repair](../docs/mcp-trading/QUOTE-CONTRACT-REPAIR-2026-12-04.md) | Provider schema change and preserved paper-study continuation |
| [Crypto plan](../docs/mcp-trading/CRYPTO-AUTOMATION-PLAN.md) | C0–C7 scope and owner decisions; check later checklist evidence |
| [Crypto paper evidence](../docs/mcp-trading/CRYPTO-C3-PAPER-EVIDENCE.md) | Lifecycle, replay, operations and research limits |
| [Prediction-market overview](../docs/mcp-trading/PREDICTION-MARKETS.md) | Phase A–E scope and boundaries |
| [Prediction research / Phase B](../docs/mcp-trading/PREDICTION-MARKETS-PHASE-B.md) | Public adapters, evidence, baseline and economics |
| [Fixture paper / Phase C](../docs/mcp-trading/PREDICTION-MARKETS-PHASE-C.md) | Synthetic accounting, fills, settlements and reconciliation |
| [Historical research / Phase D](../docs/mcp-trading/PREDICTION-MARKETS-PHASE-D.md) | Vintage replay, manifests and remaining real-data gates |
| [Log loss and calibration](../docs/mcp-trading/PREDICTION-FORECAST-CALIBRATION.md) | Numerical scoring, frozen calibration and fixture findings |
| [Robustness reports](../docs/mcp-trading/PREDICTION-ROBUSTNESS.md) | Grouped uncertainty, stresses and unavailable economic scenarios |
| [CPI archive candidates](../docs/mcp-trading/PREDICTION-CPI-RELEASE-ARCHIVE.md) | Exact source retention, parsing and availability limits |
| [Kalshi monitoring](../docs/mcp-trading/KALSHI-MONITORING.md) | Native account binding, encrypted reads and scope |
| [Kalshi account fee context](../docs/mcp-trading/KALSHI-ACCOUNT-FEE-CONTEXT.md) | Prepared account assumptions, deployment and qualification limits |
| [External qualification review](../docs/mcp-trading/PHASE-D-QUALIFICATION-2026-12-08.md) | Last recorded endpoint checks, conflicts and needed evidence |
| [Provisional prospective research](../docs/mcp-trading/PREDICTION-PROSPECTIVE-RESEARCH.md) | Latest owner amendment, exact native records, commands and retrospective policy |
