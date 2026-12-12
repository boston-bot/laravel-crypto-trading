# MCP trading application: start here

December 12 quant research program: the owner made the research lead responsible for
the idea queue, test design and verdict interpretation, with Opus sessions building and
running each pre-registered test and pushing completed records to `main`; the owner reads
[the scoreboard](RESEARCH-SCOREBOARD.md) and decides only at named gates (new credentialed
data, runtime deployment, live pilots, changes to pre-registered rules). Research
standards added to the register: multiple-testing ledger, power before running, economic
thresholds, sizing at the interval's lower bound, regime checks, and a two-stage
screen/confirmation policy that treats overfitting as a discount rather than a veto. The
same day's merges bring the L10 cross-market test (0 of 7 series), the intra-event
consistency scan (no mispricing) and EH-001 (market beats the CPI nowcast) onto `main`.
Next entry in design: EH-003 post-earnings drift. [Plan](QUANT-RESEARCH-PROGRAM.md).

December 12 edge-hypothesis register (documentation only): the owner asked what
comes after simple rules. The register requires a stated mechanism, counterparty,
persistence reason, capacity, point-in-time data, costs and a falsification test
before any new backtest. Its first pre-registered entry, EH-001, tests a public CPI
nowcast against Kalshi monthly CPI prices at 24 hours and 1 hour before close,
development/holdout split at June 2025, one fitted parameter, month bootstrap. Run
the same day after the owner accepted the public input: **no edge found**. The market's
log loss beat the model and the blend in both periods (1 h holdout: market 0.282, model
0.394, blend 0.325, intervals on the market's side); the single-input nowcast line ends.
No policy, gate or order change.
[Gate, register, EH-001 protocol and results](EDGE-HYPOTHESIS-REGISTER.md).

December 10, **16:49 UTC**: quote repair `ac75f58` and execution-contract follow-up
**`6b7080a`** deployed; verified backup/restore, no migration. Fresh native readiness
passed and owner-authorized automation **v12** is ON under unchanged policy **v5**.
All 62 flags/environment and prior agents preserved. First scheduled cycle
completed at 16:53 UTC with one accepted order (no fill inferred). Independent equities
forward-paper study retains its source-continuation block.
[Actual deployment and limits](QUOTE-CONTRACT-REVIEW-2026-12-10.md#verified-recovery).

December 8 UTC historical price tests (offline research, public data only):
the Kalshi CPI price beats the `CpiBaseline` base rate by a wide margin (base rate
no better than a coin flip; 47 months), and a fixed volatility model does not beat
the KXBTC15M market (8,536 markets, development and holdout). The one
pre-registered BTC rule lost money after fees: **no edge found**. Round 2 tested
the 10-minute long-shot rule on 25,261 older KXBTC15M markets and passed its
pre-registered rule narrowly (+1.1 cents net per contract, 95% interval +0.3 to
+1.9 cents; three of ten months negative; fill size untested): a candidate for
forward paper capture only. Round 3 found no gap between the 15-minute market and
the hourly KXBTCD ladder (0 of 702 hours with a 1-cent arbitrage), and archived
GFS/ECMWF forecasts lost to seven city high-temperature markets at both decision
times (**no edge found**). Forward paper capture of the 10-minute rule from live
public order books is built, pre-registered, and **deployed and capturing since
14:55 UTC December 8** in release `a69aeb7` (`KALSHI_BTC15M_PAPER_ENABLED=true` in
the runtime only; verdict not before the pre-registered evaluation date). No policy
or order change. [Pre-registration, results and scripts](KALSHI-HISTORICAL-PRICE-TESTS.md).
December 10 UTC cross-market check: the same 10-minute long-shot rule, pre-registered
and unchanged, on seven other 15-minute series (ETH, SOL, XRP, DOGE, Gold, WTI,
EURUSD; 63,450 markets) passed in **0 of 7** and netted +0.0002 per contract pooled
(95% interval -0.0028 to +0.0031): not a general pattern, the BTC capture stands
alone and continues unchanged. [Pre-registration and results](KALSHI-HISTORICAL-PRICE-TESTS.md#cross-market-results-l10-on-seven-other-15-minute-series-computed-2026-12-10-after-the-pre-registration).
December 12 UTC intra-event consistency scan (pre-registered, model-free): one-of-N
sums on 5,735 Coin Race events and ladder monotonicity plus range-equals-difference on
298 BTC/ETH hourly events found **no exploitable inconsistency** on any identity
(0 ladder or range violations of 1 cent after fees at any decision minute; 4 of
19,824 Coin Race sets, in sub-contract books at leader flips). Under the owner's
stopping rule the Kalshi research track closes; the BTC forward capture runs out its
clock. [Pre-registration and results](KALSHI-HISTORICAL-PRICE-TESTS.md#consistency-results-arithmetic-identities-inside-kalshi-events-computed-2026-12-12-after-the-pre-registration).

December 7 Central / December 8 UTC owner amendment: continue **provisional
prospective research with available information**, retaining original assumptions
and appending later reviews. Implemented default-off manual registration/capture/
retrospective records using existing immutable journals; first native observation
saved with fresh BLS evidence and an explicitly stale stored quote. No current cost
estimate, paper admission, order or persistent activation. External qualification
remains open and no longer blocks this observational cohort.
[Policy, native records and operation](PREDICTION-PROSPECTIVE-RESEARCH.md).

December 7 Central / December 8 UTC qualification check: BLS **403**, fee PDF
**429**; current CPI terms re-fetched **200** with the same retained hash. The
sampled market still has differing shutdown language. Fresh stored monitoring
contains no fills/settlements in its supported scope; owner has no provider
confirmation yet. No qualification, rollout or permission change.
[Exact evidence, blockers and ready-to-send questions](PHASE-D-QUALIFICATION-2026-12-08.md).

December 7 Phase D v3 source: immutable grouped uncertainty and prespecified
forecast stress reports after frozen development/holdout results. Related release
contracts share one group; missing evidence abstains; execution-cost stresses stay
unavailable. No new migration, gate or deployment; no model/paper promotion.
[Method, fixture findings and verification](PREDICTION-ROBUSTNESS.md).

December 7 Phase D scoring v2: deterministic decimal log loss, a frozen
calibration-split histogram fit, and same-event validation/holdout comparisons.
Default-off fixture research; old results retained. Larger synthetic fixture fits
but scores slightly worse after calibration. No new migration or deployment;
real-data qualification and paper admission remain open.
[Method, fixture results and verification](PREDICTION-FORECAST-CALIBRATION.md).

December 7 Phase D CPI source: default-off official archive candidate collection,
exact-byte retention and strict headline parsing with actual retrieval times.
No new migration or deployment. Native BLS read returns **403**; original release
and historical availability remain unqualified, with no replay/entry promotion.
[Source review, behavior and verification](PREDICTION-CPI-RELEASE-ARCHIVE.md).

December 7 Phase D source: default-off synthetic CPI release-vintage replay,
frozen manifests, chronological development/holdout scoring and descriptive Brier/
reliability reports. Additive `000052`, not deployed. Phase D remains partial;
actual fees/settlement and real-market paper qualification remain open.
[Behavior, fixture results and remaining gates](PREDICTION-MARKETS-PHASE-D.md).

December 7, **15:44 UTC**: account fee context **`8012a6f`** plus native optional-field
correction **`927be35`** deployed; migration `000051` batch **32**. Encrypted backup/
restore, readiness/privacy and native prepared context 1/readback passed. All 57
prior flags/environment preserved, new gate off. Paid-fee replay and settlement
applicability remain open. [Actual records and next work](KALSHI-ACCOUNT-FEE-CONTEXT.md#verified-deployment-and-native-records).

December 7 account fee-context source: owner-confirmed direct signup, encrypted
versioned research context bound to fresh account/fee observations. New gate off;
no execution or policy activation. Paid-fee replay and governing contract versions
remain unverified. [Evidence and clarification questions](KALSHI-ACCOUNT-FEE-CONTEXT.md).

December 7, **14:19 UTC**: local document import/binding committed/deployed
**`c9aeec6`**, verified after backup/restore, no migration. Seven files imported;
fresh CPI sample matches reviewed hashes, contract reference and conditional fee
profile. Settlement reference alignment remains open. All 56 prior flags/environment
preserved, new gate off. [Actual rollout and records](KALSHI-LOCAL-DOCUMENTS.md).

December 7 local-document source: owner-supplied PDF/CSV import, immutable hashes
and stored cost-study bindings. Seven-file native dry run passed; new gate defaults
off. Rulebook reference alignment and full fee/settlement qualification remain open.
[Behavior and evidence](KALSHI-LOCAL-DOCUMENTS.md).

December 7, **13:02 UTC**: fee-change studies committed/deployed **`cb84b3b`**,
verified after encrypted backup/restore, with no migration. Readiness/privacy pass;
55 prior flags and environment preserved, new gate off. Fresh 13:07 document reads
still returned 429; full fee/settlement qualification remains open.
[Actual rollout and next work](KALSHI-FEE-CHANGE-EVIDENCE.md).

December 7 fee-change source: bounded public series/event change evidence and
current metadata drift bound to a conditional cost study. Native feed sample
passed; fee PDF and rulebook index still rate-limited. New gate defaults off;
full settlement/fee qualification remains open. [Evidence](KALSHI-FEE-CHANGE-EVIDENCE.md).

December 7, **04:56 UTC**: document archive committed/deployed **`88a3ba3`**,
migration `000050` batch **31**, after encrypted backup/restore verification.
Readiness/privacy pass; all 54 prior flags/environment preserved. New gate stays
off; fee-PDF 429 and full settlement/fee qualification remain unresolved.
[Actual rollout and next work](KALSHI-DOCUMENT-EVIDENCE.md).

December 7 document-evidence source: immutable exact-byte archive and conditional
study bindings. Native two-source dry run passed; fee PDF returns HTTP 429, so full
fee/settlement qualification remains blocked. New gate defaults off.
[Behavior and evidence](KALSHI-DOCUMENT-EVIDENCE.md).

December 7, **04:02 UTC**: authenticated stream collector **committed/deployed
`6c8cb20`**, migration `000049` batch **30**, after verified encrypted backup/restore.
Readiness/privacy, encrypted tables/grants/triggers and 53 preserved prior flags
passed. The new stream gate and prediction research/observation/paper gates remain
off; no execution activation. [Actual rollout and source evidence](KALSHI-STREAM-EVIDENCE.md).

December 6 Central / December 7 UTC: authenticated CPI stream source adds bounded
native snapshots/deltas, encrypted evidence and distinct publication/event/receipt
times. Two-book authenticated candidate preflight passed; quote time and trading
eligibility remain unknown/false. New stream gate defaults off.
[Behavior and verification](KALSHI-STREAM-EVIDENCE.md).

December 6 Central / December 7 UTC: Kalshi research increments **committed and
deployed `980745e`**, migration `000048` batch **29**, after a verified encrypted
backup/restore. Readiness/privacy, immutable tables/grants and unchanged prior flags
passed. New observation/research/paper gates remain off; no execution activation.
[Actual deployment evidence](DEVELOPMENT-CHECKLIST.md#kalshi-research-deployment-verified-december-6-central--december-7-utc).

December 6 Kalshi cost-study source: exact per-fill fees/rounding and partial-fill
accumulators, contract-change guards and frozen series/event fee evidence.
Conditional research only; deployed with features disabled, no paper/live entry change.
[Behavior and remaining gates](KALSHI-CONTRACT-COST-STUDIES.md).

December 6 Kalshi market-data source: default-off batched CPI depth and series
observations, immutable request/result evidence and explicit qualification blockers.
Public adapter preflight passed; source is deployed with its gate off, no paper entry
or execution activation. [Behavior and remaining gates](KALSHI-MARKET-DATA-EVIDENCE.md).

December 6 scheduled Kalshi deployed `62d3255`: gated five-minute read slots, bounded live/archive
observations with handoff gaps, and encrypted versioned owner-limit proposals. No
order path or execution activation. Native scheduled run and prepared policy v1
verified. [Behavior and rollout](KALSHI-SCHEDULED-RECONCILIATION.md).

December 6 Kalshi monitoring: persistent encrypted native bindings, staged read-only
portfolio collection, immutable fill evidence and private decision history, deployed
as `ace8158` with native binding/read verified. Sync is currently explicit/manual. Coverage
is primary/event-exchange-0 recent data, with explicit archived-history gaps. No
Kalshi order path or scheduled trading. [Behavior and rollout](KALSHI-MONITORING.md).

December 6 Kalshi onboarding: two owner-authorized MCP connections confirmed;
MCP tools are not exposed in this chat. The native Laravel balance preflight passed
with the owner-provided Ed25519 key. The later monitoring increment binds the existing operator and collects scoped
recent portfolio observations; archived/full-account reconciliation remains pending.
Automated Kalshi trading is disabled.
[Connection steps and explicit limits](KALSHI-CONNECTION-SETUP.md).

December 6 prediction-paper source: fixture-only Phase C accounting, separate $100
experiments, reservations, later-book fills, exits, versioned settlement and
immutable reconciliation. Default off; real-market entries remain blocked.
[Acceptance ledger, tests and recovery](PREDICTION-MARKETS-PHASE-C.md).

December 6 prediction-market research: Phase B source adds verified public CPI
reads, immutable evidence, descriptive baselines/abstention and research benchmarks.
Default off; no paper or live orders. [Behavior, verification and remaining gates](PREDICTION-MARKETS-PHASE-B.md).
[Phase A foundation](PREDICTION-MARKETS.md).

December 4 quote integration repair: review the newly required outer quote
symbol, retain exact identity/freshness checks and provide a narrowly pinned
continuation for the independent paper study. No migration or policy change.
[Behavior, verification and rollout](QUOTE-CONTRACT-REPAIR-2026-12-04.md).

November 27 owner-approved bounded live-entry revision: explicit strong-pullback
exception below SPY's 200-day average at half planned risk, enforced again at
submission; strict rollback and preserved independent paper study.
[Behavior, tests and rollout](LIVE-MARKET-ENTRY-PILOT-2026-11-27.md).

November 27 independent forward-paper portfolios: paired, separately accounted
baseline/candidate books, frozen owner policy, realistic bounded simulated fills,
exits/actions, gap-aware coverage and deterministic journal replay. Default-off,
with no live rule/order change. [Behavior, commands and verification](FORWARD-PAPER-TRIAL-2026-11-27.md).

November 27 prospective research increment: registered paired signal evidence
freezes the owner policy and captures baseline/candidate outcomes only from
post-registration live evaluations. No fills, independent portfolios or
performance acceptance are implied. [Behavior, operator commands and limits](FORWARD-SIGNAL-COHORT-2026-11-27.md).

November 5 decision tracing: append-only encrypted owner choices, retrospective outage reviews, per-signal automatic submission denials and position-specific selling suspensions. Notes cannot change execution; explicit holds are enforced through the final send boundary and do not carry into later positions. [Behavior and verification](DECISION-TRACING.md).

October 29 M6 submission receipts **deployed `5f1dcf8`**, migration `000038` batch 22, readiness healthy: a validated, correlated placement response can prove its returned broker order ID despite a different reference. Both keys/terms are retained encrypted; history-only matching stays strict and ambiguous submissions are never replayed. Authenticated PSX recovery verified filled exactly once, managed exit context, zero blocking dispatches and no external-order pause. Future live receipts remain unobserved. [Behavior, tests and rollout](M6-SUBMISSION-RECEIPTS.md).

October 28 M6 reconciliation repair **deployed as `1532adf`** (also included in runtime descendant `1a6c864`): persistent dashboard/health reporting, explicit owner-link recovery, immediate reconciliation from fresh stored history, and safe failure categories. Authenticated CRWD link verified filled exactly once; zero blocking dispatches, managed exit context and automatic health `ok`. Different references still require explicit ownership proof. No migration or policy change. [Incident, tests and rollout](M6-ORDER-RECONCILIATION-REPAIR.md).

October 26 M6 automatic execution **deployed as `656fc2f`** (core `01a80f5` plus native scheduler correction): owner-authorized bounded reconcile/collect/live-signal/dispatch cycle, separate per-account activation and policy pinning, prominent UI Stop/Pause controls, activation rollback protection and automatic-cycle health checks. Migration `000034` applied; readiness 200. Engine and brokerage writes enabled, account activation v3 at 16:15:24 UTC under unchanged live policy v1 after owner-confirmed sole execution. The original background worker was interrupted before any intent; the corrected normal 16:16 run survived its parent and completed reconciliation. No manual order or live mutation was used as a test. [Behavior, tests, actual operation and limits](M6-AUTOMATIC-EXECUTION-EVIDENCE.md).

Actual automatic operation: the corrected cycle finished at **16:18:11 UTC**, **16 live evaluations / zero submission attempts / zero intents**. Automation remains on; no live fill or strategy success is inferred from this observation. Stop/Pause controls are available in the console. [Recorded results](M6-AUTOMATIC-EXECUTION-EVIDENCE.md#native-scheduler-lifetime-correction).

October 26 M6 recovery source follow-up: an independent private local claim checkpoint now blocks dispatch when a restored PostgreSQL snapshot predates a possibly sent order, including snapshots with only staged state or no intent yet. First-use operator provisioning requires writes disabled and no intents; missing/damaged/mismatched state never resets automatically. This increment is not deployed and changes no runtime policy or brokerage setting. [Behavior, tests, recovery limits and next steps](M6-RECOVERY-TEST-EVIDENCE.md).

October 26 M6 source increment: full local admission now reruns after broker preview; default-off account-eligibility reads verify current agentic authorization; the shared rules engine now records exits from broker-confirmed app fills, with separate live/paper source identity, restart-safe stop/exit history and live reentry cooldown. Migration `000033` is tested only in the dedicated database. No runtime deployment, activation or broker request. [Behavior, verification and remaining gates](M6-LIVE-EXITS-AND-SUBMISSION-EVIDENCE.md).

October 25 M6 fourth source increment: the order-placing gateway and dispatcher exist (separate review/place-only session, pinned write schemas, `ref_id`, order/approval/unknown journaling, owner-run `mcp:live-order`), tested only against fakes. Writes remain disabled; runtime `1232e12` records Robinhood's approval setting, currently off for the bound account. [Evidence and pilot prerequisites](M6-EXECUTION-GATEWAY-EVIDENCE.md).

October 25 M6 third source increment: runtime `c1e1bd2` verified after the owner's deployment of migrations `000030`/`000031`. Robinhood's order and approval tools reviewed read-only (no tool callable); `ref_id` now proves the app's own orders, broker customer approvals have their own blocking state, and a default-off read of the approval setting must match the owner's live policy. No write gateway; live writes disabled; migration `000032` not yet deployed. [Evidence and remaining gates](M6-ORDER-CONTRACT-AND-APPROVALS-EVIDENCE.md).

October 25 M6 second source increment: owner-applied versioned live policy, buy pause and emergency disable, real last-boundary submission checks on broker-confirmed state (replacing the always-deny stub), and a broker-confirmed outcome journal with reconciliation, execution-level fill dedupe and owner resolution of unknown outcomes. Tested only with fakes and the guarded PostgreSQL test database; live writes remain disabled, no broker write gateway or dispatcher exists, and nothing was deployed or migrated at runtime. M6 partial. [Behavior, verification and remaining gates](M6-LIVE-POLICY-AND-OUTCOMES-EVIDENCE.md).

October 25 M6 source increment: owner requested starting controlled-execution development. An encrypted immutable intent journal, atomic dispatch/outbox staging, PostgreSQL account serialization and conservative crash/unknown states are implemented and tested. Production submission checks always deny; no broker write gateway, dispatcher or activation path exists. M6 is now partial; M5 acceptance remains partial. No runtime migration, deployment or brokerage mutation. [Behavior, verification and remaining live-pilot gates](M6-EXECUTION-JOURNAL-EVIDENCE.md).

October 25 research source increment: historical quote replay now supports the applied fractional-market paper policy using the shared sizing, price-bound and fill math, with independent fractional accounting checks. The deployed application is unchanged. The owner-requested October trial retains a rejected CRWD split-history acquisition and a CRM/MSFT sampling diagnostic. A separately registered first-minute data correction completed all 17 sessions: two buys, zero closed trades, $502.01 final simulated equity from $500; performance remains inconclusive. [Results and fills](M5-QUOTE-004C-2026-10-25.md). [Behavior, verification and research limits](M5-FRACTIONAL-QUOTE-REPLAY-EVIDENCE.md).

October 25 source increment: immediate per-symbol consumption within quote batches removes the diagnosed batch wait, and a wall-clock scheduler template addresses elapsed-timer drift past due minutes. Exact price matching and freshness limits stay in force. Both full suites passed; code and the installed scheduler are now deployed as `3012873`. Approved migration `000029` applied after a verified backup/restore drill; live writes and crypto activation remain off. [Diagnosis, tests and deployment procedure](M5-SYMBOL-EVALUATION-AND-SCHEDULER-EVIDENCE.md).

October 25 read-only forward-paper review: CRWD's paper fill predates the quote-refresh deployment; it remains open with no exit triggered in the final Friday evaluation. The refresh recovered 815 quote/book matches, but evaluation freshness and two missing cycles still need work. New PLTR/ELV reference evidence arrived Sunday. No policy/runtime changes were made. [Friday measurements, paper position and remaining blockers](M5-OCT23-FORWARD-PAPER-REVIEW.md).

Current runtime source is **`3012873`**, verified October 25 Central. `/ready` passes. Forward-paper signals, handoff/fills and batch collection are enabled; brokerage writes and AI decisions/research remain disabled. Historical research flags and the experiment worker were activated separately; two CRM/MSFT comparisons completed with zero closed trades. [Historical activation](MAC-SETUP-AND-OPERATIONS.md#october-21-experiment-runner-deployment-and-activation), [queued outcomes](M5-COLLECTION-READINESS-EVIDENCE.md). Batch evaluation and intraday warm-up are deployed and enabled. The first full batch cycle improved quote age at evaluation; complete warm-up acceptance remains pending. M5 remains partial.

Historical quote research now has a source-only, default-off intraday mode and a completed CRM/MSFT session trial. It shares the existing PHP rules, sizes and fill-price math; it makes no forward paper orders or live submissions. [Trial, actual results and limitations](M5-INTRADAY-REPLAY-EVIDENCE.md). It now also supports consecutive full-session replay and a [strategy experiment register](STRATEGY-EXPERIMENTS.md) with explicit findings and inconclusive/superseded outcomes. [Two-session evidence](M5-MULTISESSION-REPLAY-EVIDENCE.md). Those replay modes are now deployed in `5b59abf`; the original evidence records their source-only verification.

The [durable experiment runner](M5-EXPERIMENT-RUNNER-EVIDENCE.md) now queues acquisition, deterministic replay, accounting verification and comparisons independently of an LLM conversation. It supports frozen-data reuse and rebuilt-rule comparisons by experiment UUID. Migration `000027` and its separate worker are now installed. Defaults remain off in source; only the runtime research flags were deliberately enabled. [Operator commands](MAC-SETUP-AND-OPERATIONS.md#durable-historical-experiments-source-only).

The source now also includes an authenticated **Experiments** page for guided start/resume, frozen-dataset comparisons and tabular simulated trades. This UI increment is deployed in `3f60571` and needs no additional migration. [Interface evidence](M5-EXPERIMENT-UI-EVIDENCE.md), [UI procedure](MAC-SETUP-AND-OPERATIONS.md#experiment-controls-and-trade-tables-source-only).

The collection-readiness reporting increment is now deployed in `9c597d1`: live session progress, elapsed-window coverage and quote quality measured with the same admission checks as signals. Post-deployment checks passed; the completed-session measurement is still pending. [Implementation, partial intraday evidence and remaining M5 work](M5-COLLECTION-READINESS-EVIDENCE.md).

October 22 runtime check: the running release is now **`0ee4894`**, with forward-paper signals/handoff/fills and batch collection enabled; brokerage writes and AI decisions remain disabled. The batch-evaluation and background warm-up increment is now deployed as `213411c`, with the new warm-up flag enabled. Today's 15:05 Central cadence capture completed. Post-change quote ages improved (96.6% within 20 seconds), but background warm-up failed to complete SEC classification/profile creation and requires repair. [Batch and warm-up evidence](M5-INTRADAY-COLLECTION-EVIDENCE.md), [operator procedure](MAC-SETUP-AND-OPERATIONS.md#batch-evaluation-and-midday-additions-october-22-source-increment).

A **deployed visual Paper Trading dashboard** now consolidates forward-paper cash/equity, recorded opening valuations, positions, executions, blocked evaluations and data readiness. It is read-only and deployed in `261de7e`, with no dashboard-specific migration or new flag. [Dashboard evidence](M5-PAPER-DASHBOARD-EVIDENCE.md), [operator usage](MAC-SETUP-AND-OPERATIONS.md#visual-paper-trading-dashboard-october-22-source-increment).

October 23 source follow-up: CRWD's signal reached the paper boundary but independently fetched quote/book bids differed. A bounded single quote refresh now attempts to recover a matching observation within the existing session/budget, preserving exact-match and freshness requirements. Deployed as `d5cb58b` October 23 after clean-release verification; runtime readiness and unchanged disabled live writes verified. Sustained live match-rate improvement remains unverified. [Evidence and deployment checks](M5-QUOTE-BOOK-REFRESH-EVIDENCE.md).

Crypto track, October 22: C0 containment and C1 public Coinbase collection are committed and deployed in `261de7e`; migration `000028` is applied and crypto collection remains off. Both keys now exist in development `.env`, and a later presence-only check confirms runtime now recognizes them as well. Coinbase view/trade/transfer permissions were confirmed through a read-only GET; Robinhood permissions remain unverified. Owner C2 paper inputs: any coins subject to eligibility, $400 virtual cash, 5% risk per trade, 25% position cap, 3 open positions and a 5% daily loss pause. These inputs have committed policy/virtual-cash and shared-engine evaluation support. Separately owner-approved migration `000029` applied in batch 14 on October 25; collection/evaluation remain off and no runtime crypto policy or opening cash is applied. [C2 evidence](CRYPTO-C2-RULES-EVIDENCE.md). [Plan](CRYPTO-AUTOMATION-PLAN.md), [C1 evidence](CRYPTO-C1-MARKET-DATA-EVIDENCE.md).

Prepared October 16, 2026. This documentation describes planned work, not an application already deployed or approved to trade.

October 23 C2 source follow-up: a manual read-only Coinbase fee-tier report now supplies redacted review evidence. Policy imports require explicit product-specific all-in scope and timezone-qualified observations; shared crypto costs/sizing reserve the greater maker/taker fee. Account-tier output cannot establish pair applicability or auto-apply policy. No runtime deployment, fee schedule, cash or flag was changed. [C2 follow-up and remaining gate](CRYPTO-C2-RULES-EVIDENCE.md#october-23-cost-review-follow-up-source-only).

Subsequent owner-authorized read, October 23 at 06:59:57 Central: Coinbase returned HTTP 200 and account tier `Intro`, maker 0.50% / taker 0.90%. Pair applicability and tax treatment remain unverified; no product schedule or policy was applied. C2 remains open. [Live read evidence](CRYPTO-C2-RULES-EVIDENCE.md#authorized-live-read-only-fee-tier-check--october-23).

Current milestone update, October 18: M4 is accepted under the owner's explicit waiver of its seven-session proving requirement (0/7 completed; no passed endurance test claimed). M5 paper development is active. Live brokerage mutations remain unauthorized.

Direction change, October 18: the owner adopted a strategy/execution split. Every 30 minutes, ChatGPT scheduled tasks outside this app maintain a dedicated Robinhood watchlist. This app reads it every 5 minutes, and code eligibility rules, daily symbol profiles and deterministic playbooks make the final paper decision. No paid LLM API runs in the app. See [AGENTS.md](../../AGENTS.md#project-direction) and the [revised M5 design](M5-DESIGN.md). Documents below that describe in-app AI decisions record disabled components.

## Documents and audience

| Document | Audience | Purpose |
|---|---|---|
| [Implementation plan](IMPLEMENTATION-PLAN.md) | Owner and Codex | Architecture, scope, data contracts, migration, risks, delivery phases |
| [Development checklist](DEVELOPMENT-CHECKLIST.md) | Codex and developer | Ordered work packages, acceptance tests, ready-to-use VS Code prompts |
| [Mac setup and operations](MAC-SETUP-AND-OPERATIONS.md) | Owner/operator; Codex for deployment work | PostgreSQL schema, dependencies, Nginx, background services, backups, recovery |
| [M1 integration evidence](M1-INTEGRATION-EVIDENCE.md) | Developer and operator | Completed read-only integration, real OAuth/account evidence, coverage and limitations |
| [M2 monitoring evidence](M2-MONITORING-EVIDENCE.md) | Developer and operator | Durable snapshots, dashboard, failure tests, archive contract and remaining data limitations |
| [M3 research evidence](M3-RESEARCH-EVIDENCE.md) | Developer and operator | Research events, cache, budget ledger, validation, UI, summaries and what remains unverified; AI research superseded for continuous use October 18 |
| [M4 operations evidence](M4-OPERATIONS-EVIDENCE.md) | Developer and operator | Health checks, heartbeat, ntfy alerts, incident lifecycle, encrypted backups, restore drill, Mac deployment tooling and remaining owner steps |
| [M4 acceptance log](M4-ACCEPTANCE-LOG.md) | Developer and operator | Actual outage/recovery drill results, explicit calendar horizon, remaining Mac/cloud checks and seven-session proving record |
| [M5 design](M5-DESIGN.md) | Owner and developer | Watchlist-driven rule strategy: Robinhood watchlist intake, eligibility, daily profiles, playbooks, sizing, costs, starting parameters and open items; not implemented functionality |
| [M5 control-center evidence](M5-CONTROL-CENTER-EVIDENCE.md) | Owner and developer | Initial paper-draft editor, history/restore, proposal exchange and PostgreSQL research browsing; tests and remaining activation/deployment gaps |
| [M5 applied paper policy evidence](M5-PAPER-POLICY-EVIDENCE.md) | Owner and developer | Explicit policy application, separate virtual opening cash, concurrent/idempotent initialization and remaining runner/fill gaps |
| [M5 decision runner evidence](M5-DECISION-RUNNER-EVIDENCE.md) | Owner and developer | Disabled AI paper proposals, applied cadence/rules, request/result/cost audit and recovery/concurrency tests; superseded October 18 |
| [M5 offline simulation evidence](M5-OFFLINE-SIMULATION-EVIDENCE.md) | Owner and developer | Synthetic decimal orders/fills, cash/share reservations, concurrency/recovery, accounting reports and remaining real-data/activation gaps |
| [M5 execution and handoff evidence](M5-EXECUTION-HANDOFF-EVIDENCE.md) | Owner and developer | Versioned execution choices, recorded read-only input provenance, disabled proposal handoff, synthetic workflow tests and remaining owner/provider gaps |
| [M5 deterministic eligibility](M5-RULE-ELIGIBILITY-EVIDENCE.md) | Owner and developer | Versioned watchlist-rule policy, immutable assessments, exact decimal thresholds and buy gates; listing/history/liquidity remain unavailable |
| [M5 listing, history and liquidity sources](M5-MARKET-REFERENCE-EVIDENCE.md) | Owner and developer | Reviewed Alpaca listing and split-adjusted daily-bar sources, exact dollar-volume facts, eligibility integration, live read-only check and limits |
| [M5 market calendar and daily profiles](M5-CALENDAR-AND-PROFILES-EVIDENCE.md) | Owner and developer | Automatic session calendar, benchmark history, versioned parameters, exact profile/playbook calculator, immutable profiles, test-isolation fix and the open earnings-source decision |
| [M5 opening valuations and batched collection](M5-OPENING-AND-BATCH-COLLECTION-EVIDENCE.md) | Owner and developer | Immutable first-minute bid valuations, bounded full-universe collection, deployment checkpoint and remaining fractional/replay evidence |
| [M5 intraday collection and warm-up](M5-INTRADAY-COLLECTION-EVIDENCE.md) | Owner and developer | Per-batch paper evaluation, bounded midday reference/profile repair, tests and pending post-close baseline |
| [M5 durable experiment runner](M5-EXPERIMENT-RUNNER-EVIDENCE.md) | Owner and developer | Callable classes, queued/checkpointed research, verification, frozen-data comparisons and activation limits |
| [M5 visual paper dashboard](M5-PAPER-DASHBOARD-EVIDENCE.md) | Owner and developer | Read-only forward-paper summary, opening-equity chart, executions, blockers, readiness and mobile verification |
| [M5 experiment interface](M5-EXPERIMENT-UI-EVIDENCE.md) | Owner and developer | Guided research controls, scoped history, variant comparisons and actual simulated fill/position tables |
| [Strategy experiment register](STRATEGY-EXPERIMENTS.md) | Owner and developer | Hypotheses, fixed comparisons, results, rejected/superseded evidence and next validation questions |
| [Edge hypothesis register](EDGE-HYPOTHESIS-REGISTER.md) | Owner and developer | Mechanism-first gate for new strategy ideas, candidate/rejected hypotheses research standards, and the EH-001 CPI nowcast pre-registration and results |
| [Quant research program](QUANT-RESEARCH-PROGRAM.md) | Owner and developer | Roles, standing authorizations and gates, the research cycle and handoff brief, idea sourcing and ranking, the queue, model usage and Git policy |
| [Research scoreboard](RESEARCH-SCOREBOARD.md) | Owner | Plain-language verdicts for every test, the multiple-testing ledger, open items and the decisions waiting for the owner |
| [M5 multi-session quote replay](M5-MULTISESSION-REPLAY-EVIDENCE.md) | Owner and developer | Position carry, daily state/limits, complete-range archival and actual two-session results |
| [M5 historical quote trial](M5-INTRADAY-REPLAY-EVIDENCE.md) | Owner and developer | Historical SIP quote sampling, exact chronological limit fills, first full-session trial and research assumptions |
| [M5 signal sizing, costs and paper handoff](M5-SIGNAL-PAPER-HANDOFF-EVIDENCE.md) | Owner and developer | Owner-applied risk/cost versions, whole-share sizing, later-observation paper fills, next-day exits, concurrent handoff/recovery and activation limits |
| [M5 deterministic strategy signals](M5-STRATEGY-SIGNALS-EVIDENCE.md) | Owner and developer | Default-off atomic five-minute paper evaluations, entry/exit rules, position provenance, immutable history and verification limits |
| [M5 earnings-date source](M5-EARNINGS-EVIDENCE.md) | Owner and developer | Reviewed Robinhood earnings calendar contract, gated read, immutable records, trading-session blackout, profile integration and limits |
| [M5 replay, fractional contract and cadence](M5-REPLAY-FRACTIONAL-CADENCE-EVIDENCE.md) | Owner and developer | Reviewed fractional order contract, corrected v2 daily replay, superseded v1 results, measured session cadence and remaining owner decisions |
| [M5 research variants](M5-RESEARCH-VARIANTS-EVIDENCE.md) | Owner and developer | Fractional market-order research mode, bounded rule switches and research risk profiles, and the pre-registered [DAILY-003](M5-DAILY-003-2026-10-21.json) and [DAILY-004](M5-DAILY-004-2026-10-21.json) comparisons |
| [M5 fractional forward-paper path](M5-FRACTIONAL-MARKET-PAPER-EVIDENCE.md) | Owner and developer | Guarded market orders, Robinhood per-symbol fractional eligibility, immediate paper fills, owner activation steps and the collection gap to measure first |
| [ChatGPT watchlist task](CHATGPT-WATCHLIST-TASK.md) | Owner | Instruction for the two scheduled ChatGPT tasks that maintain the three strategy watchlists, matched to the app's eligibility, list caps and roles |
| [ChatGPT long-term watchlist task](CHATGPT-LONG-TERM-WATCHLIST-TASK.md) | Owner | Instruction for the scheduled task that maintains the owner's long-term "Core Inventing" list; not read by this application |
| [M5 external-order detection and review](M5-EXTERNAL-ORDER-EVIDENCE.md) | Owner and developer | Immutable scoped external-order cases, owner reviews, latched entry pauses, paper-buy boundary checks and concurrent detection/review tests |
| [M5 dedicated strategy watchlist intake](M5-STRATEGY-WATCHLIST-EVIDENCE.md) | Owner and developer | Versioned dedicated-list selection, encrypted revisions, five-minute intake, cap/grace/removal controls, quiet-list incidents and remaining signal/eligibility work |
| [M5 watchlist and fee evidence](M5-WATCHLIST-EVIDENCE.md) | Owner and developer | Existing-gateway watchlist reads, actual On Watch retrieval, decimal percentage fees and validation |
| [M5 owner mandate intake](M5-OWNER-MANDATE.md) | Owner and developer | Actual paper choices, delegated allocation/fee decisions, verified watchlist membership, application status and which choices still apply after October 18 |
| [M5 broker read efficiency](M5-BROKER-READ-EFFICIENCY-EVIDENCE.md) | Owner and developer | Shared MCP sessions, catalog writes, batched quotes, rate-limit backoff, lock-free token refresh and read throttles; tests and unverified live limits |
| [M5 market collection deployment](M5-COLLECTION-DEPLOYMENT-EVIDENCE.md) | Owner and operator | Bounded read-only allowlist collector, deployment and actual stored-data verification |
| [M5 classification and action coverage](M5-CLASSIFICATION-AND-ACTION-COVERAGE-EVIDENCE.md) | Owner and developer | SEC N-CEN leveraged/inverse and sole-ticker stock evidence, derived eligibility policy, unexposed corporate-action reconciliation, tests and the pending live SEC read |
| [M5 paper corporate-action accounting](M5-CORPORATE-ACTION-ACCOUNTING-EVIDENCE.md) | Owner and developer | Disabled split/dividend ledger reconciliation, late-event review blocks, bounded observed-data policy and remaining coverage gaps |
| [M5 Alpaca corporate-action data](M5-ALPACA-DATA-EVIDENCE.md) | Owner and developer | Owner-selected read-only data adapter, exact decimals, encrypted coverage, successful real access and remaining event-accounting work |
| [M5 Robinhood reference coverage](M5-REFERENCE-COVERAGE-EVIDENCE.md) | Owner and developer | Observed stock/ETF types, dividend subset/date warnings, real gateway checks and missing complete action coverage |
| [M5 real-data paper fill path](M5-REAL-DATA-PAPER-FILLS-EVIDENCE.md) | Owner and developer | Default-off broker-observation fills, simulated provenance, shared liquidity/recovery tests and remaining actual coverage blockers |
| [M5 verified execution-data controls](M5-VERIFIED-DATA-EVIDENCE.md) | Owner and developer | Pinned share-unit semantics, fresh quote/book matching, per-symbol readiness and remaining provider requirements |
| [M5 broker execution-input evidence](M5-MARKET-INPUT-EVIDENCE.md) | Owner and developer | Gated account-tradability and price-book reads, real contract checks and precise remaining fill blockers |
| [M5 deployment evidence](M5-DEPLOYMENT-EVIDENCE.md) | Owner and operator | Deployed partial release/migrations, runtime safety and restore checks, prepared settings and blocked authenticated application |
| [Crypto C3 paper lifecycle](CRYPTO-C3-PAPER-EVIDENCE.md) | Owner and developer | Source-only 24/7 paper cycle, simulated limit orders and fills, exits, portfolio limits, fee-tier refresh, migration `000035` and deployment steps |
| [Crypto C2 rules](CRYPTO-C2-RULES-EVIDENCE.md) | Owner and developer | Source-only crypto virtual sleeve, shared rules/sizing, explicit product fees, immutable evidence, tests and deployment boundaries |
| [Crypto C1 market data](CRYPTO-C1-MARKET-DATA-EVIDENCE.md) | Owner and developer | Read-only Coinbase public products/quotes/candles, provenance, health check, live contract check, tests and deployment steps |
| [Crypto automation plan](CRYPTO-AUTOMATION-PLAN.md) | Owner and developer | Adopted October 22; C0 done and C1 (Coinbase data) done in source. Coinbase/Robinhood Crypto automation through the shared engine and M6 boundary: legacy-path containment, milestones C0–C7, effort and owner decisions |
| [Repository AGENTS.md](../../AGENTS.md) | Codex | Concise standing development instructions |

Open the repository root in VS Code so the repository instructions are available to Codex. Begin with milestone M0 in the checklist. Do not ask Codex to implement the entire roadmap in one unreviewed change.

## Decisions carried forward

- Keep Laravel and this repository. Use PostgreSQL as the system of record.
- First release: reliable monitoring of the Robinhood agentic account. Personal-account information can provide advisory context when explicitly configured.
- Maintain separate long-term and active strategy classifications. The exact allocation within/across accounts is still an owner decision; do not invent an 80/20 split.
- Desired eventual capability: bounded automatic trading, subject to supported brokerage access and all required approvals.
- First delivery has no brokerage writes, including watchlist edits and order reviews.
- Host on the owner's MacBook initially. PHP, Nginx, Python, and PostgreSQL were reported installed; the current PostgreSQL application schema is `mcp_trading`. Installation versions, database name, credentials, and service configuration still need local verification.
- Budget: $50–$150/month for AI and data. Planning target $100, maximum planned envelope $150; provider subscriptions and in-flight usage must be included. Since October 18 no paid LLM API runs in the app, so the envelope covers data only.
- Strategy research runs in ChatGPT under the owner's subscription, which maintains a dedicated Robinhood watchlist every 30 minutes. This app reads it every 5 minutes, sets each symbol's strategy from its own data, and makes the final deterministic decision (October 18).
- No options, borrowing, shorts, leveraged/inverse products, or crypto in the initial agentic strategy.
- Crypto (Coinbase, Robinhood Crypto) is a separate track adopted October 22, built on the same engine and execution boundary. Its legacy live order path is retired and venue writes are gated by their own default-off flags. [Crypto plan](CRYPTO-AUTOMATION-PLAN.md).

## What we inspected

The repository has Laravel 12, crypto broker clients, queued synchronization, risk/strategy services, paper trading components, and audit models. It currently exposes a welcome page rather than a monitoring dashboard. Its PostgreSQL search path is hardcoded to `public`; its test configuration uses SQLite.

The two existing ChatGPT tasks, “Investing Monitor — Dual Strategy” and “Investing Monitor — Top of Hour,” were observed paused. Their common protocol delegates research, spreadsheet locking, risk calculations, order intent tracking, and performance accounting to an LLM. A recent task report described `undefined` journal IDs and a retained lock. These are observed historical task facts, not a current broker or spreadsheet reconciliation. Exact custom schedules were not recovered.

## First useful outcome

An authenticated local dashboard can show a complete broker snapshot, its age, positions and orders, exposure, thesis status, and operational incidents. The application runs unattended, survives a worker restart, and alerts when it stops receiving reliable information. No investment action depends on a chat remembering earlier messages.

## Owner inputs that cannot be inferred

Fill these in during the relevant milestone, not all before starting development:

| Input | Needed by | Safe behavior until supplied |
|---|---|---|
| Database containing `mcp_trading`; DB login | M0 | No migrations |
| Actual Mac paths and background-service account | M0/M4 | Foreground testing only |
| Broker OAuth connection and allowed account | M1 | Fake data with conspicuous labels |
| AI project/API credential and accessible model | M3 | Monitoring works; research unavailable. No longer needed after October 18. |
| Notification destination and independent heartbeat service | M4 | Dashboard incidents; no claim of off-device alerting |
| Market/news provider and licensed coverage | M3 | Broker data and manual research only |
| Name of the dedicated Robinhood watchlist; ChatGPT tasks set up not to trade | M5 | No watchlist intake; orders the app didn't create pause new entries |
| Daily price-history and earnings-date sources | M5 | No symbol profiles or new entries |
| Owner confirmation of starting strategy parameters after replay | M5 | Paper only, with versioned starting values |
| Sleeve mapping and capital allocation | M2/M6 | Unclassified holdings visible; no automatic trading |
| Approved strategy, sizing, order preferences, live limits | M6 | Shadow/paper only |
| Paper capital/holdings, sleeve permissions, allowed symbols and fee/slippage assumptions | M5 | Unspecified execution drafts; handoff disabled |

No secrets belong in these documents, Git, chat prompts, or screenshots.
