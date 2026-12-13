# Codex development checklist

All milestones below are initially **not implemented/verified by this documentation task**. Work in order. A green checkbox requires test evidence, not only code presence. Use [the implementation plan](IMPLEMENTATION-PLAN.md) as the specification.

## Quant research program and scoreboard (December 12, documentation only)

Owner instruction: the research lead owns the idea queue and test design without being
prompted; Opus sessions implement and run; records are merged to `main` and pushed. Wrote
[the program](QUANT-RESEARCH-PROGRAM.md) (roles, standing authorizations and gates, cycle,
handoff template, ranking, queue, power note on the L10 forward capture, model usage, Git
policy) and [the scoreboard](RESEARCH-SCOREBOARD.md) (every test in plain language, the
ledger, open items, owner decisions). Added the research standards section to the
register. No code, migration, gate, schedule, policy or order path changed; no tests apply.

- [x] Program, scoreboard and standards written and linked from the index.
- [x] Sibling research branches `claude/kalshi-l10-cross-market-f9522c` and
  `claude/gallant-pare-63b4e2` merged here; `main` fast-forwarded and pushed.
- [ ] Owner decisions on the scoreboard: L10 sample size; SEC EDGAR contact for EH-003.
- [x] EH-003 designed and pre-registered (universe, 8-K Item 2.02 events, EAR signal,
  trailing quintiles, +2 to +61 holding, size-bucket costs, split at 2024-01-01, MDE
  estimate 1.5–1.8 points, +1.0-point threshold, primary and tradability rules, limits,
  implementer brief). No data downloaded.
- [x] EH-003 step 1: owner set `SEC_EDGAR_USER_AGENT`; the implementer ran coverage,
  development and holdout once on December 13 (section above).

## EH-S01 held-data anomaly screen pre-registered (December 13, documentation only)

Research lead pre-registered a five-candidate exploratory screen on the equity bars
EH-003 already downloaded: overnight premium and turn of the month on SPY, one-month
reversal, 12-1 momentum and 52-week-high proximity on the EH-003 benchmark set, all with
fixed definitions, EH-003's cost schedule, development sessions only (nothing from 2024
onward is read), month-block bootstraps, recorded minimum detectable effects, and a
promotion rule (economic threshold and z > 2.6, at most one candidate) to a separate
confirmation entry that alone touches the holdout. Implementer brief in the register. No
code, data, gate, schedule, policy or order path changed.

- [x] EH-S01 entry written with candidates, definitions, MDEs, promotion rule and brief.
- [ ] Implementer run and record; research lead reads the ranking and either
  pre-registers the confirmation entry or closes the five lines.

## EH-003 post-earnings drift: data, coverage, development and holdout (December 13, research only)

Implementer run of [EH-003](EDGE-HYPOTHESIS-REGISTER.md#eh-003-post-earnings-announcement-drift-in-small-and-mid-caps)
on branch `claude/research-eh-003-pead-4f1054` (pre-registration commit `ee2e50d`).
Research scripts and public/keyed read-only downloads only: no application code,
migration, gate, schedule, policy or order path changed; no LLM call; no PHPUnit tests
apply. Credentials read from the main checkout's `.env` at run time, never printed or
committed (checked by searching every script, result and log for the values).

- [x] Step 2: `research/pead/fetch.py` (resumable, SEC one request per 150 ms with the
  owner's User-Agent, Alpaca 100 symbols and at most 100 requests per minute) downloaded
  `company_tickers.json`, `submissions.zip` (1,585,130,406 bytes), `companyfacts.zip`
  (1,431,965,201 bytes), the Alpaca assets list (paper host) and SIP daily bars for 5,463
  symbols, split-adjusted and raw, 2020-05-18 to 2026-12-11; every file in `MANIFEST.json`
  with URL, bytes, SHA-256 and UTC time.
- [x] Step 3: `python3 -I research/pead/pead_test.py coverage` →
  `research/pead/results/pead-coverage.json`: inactive symbols with an operating CIK 3.6%
  (103 of 105 are reused tickers, so the universe is effectively survivors); inactive bar
  coverage 15/20 and 18/20; development 11,669 scored events (Q1 2,383, Q5 2,446), holdout
  13,875 (Q1 2,855, Q5 2,763); literal MDE 30.2 / 28.0 points (underpowered).
- [x] Research lead answered the seven implementer questions (recorded verbatim, commit
  `4439c9c`, before any outcome): benchmark = primary symbols passing all three formation
  filters at the window's first session; raw prices for the filters; the provisional
  conventions confirmed. Coverage rerun: development SD of 60-session excess returns
  25.8%, MDE 2.91 / 2.70 points (underpowered); development 11,669 scored events (Q1 2,397,
  Q5 2,438), holdout 13,875 (Q1 2,847, Q5 2,780).
- [x] Step 4: `pead_test.py dev` at 17:25 UTC, written down in the register (commit
  `7cfbfb7`) before the holdout: Q5−Q1 −0.55 points after costs (−2.85 to +1.69); Q5
  −0.06 (−1.69 to +1.54).
- [x] Step 5: `pead_test.py holdout` once at 17:27 UTC; a second run is refused. Q5−Q1
  +0.32 (−1.27 to +1.97); Q5 +0.23 (−1.06 to +1.58).
- [x] Verdict recorded against the fixed rules: **primary fail, tradability fail**; regime
  tables (halves, years, size buckets, doubled costs, exits +21/+41, Q5 over SPY, intraday
  and early-exit counts, extreme-print counts) in the register. Draft scoreboard row added.
- [x] Research lead: interpretation written (real but tiny gross drift below the cost
  floor; regime-dependent; line closed), scoreboard row 11 final, ledger at 11 tests,
  queue updated, EH-003 marked rejected. Branch fast-forwarded into
  `claude/hopeful-taussig-83bb74`; owner pushes to `main`.

## Edge hypothesis register and EH-001 CPI nowcast test (December 12, research only)

Owner asked for the next phase beyond simple rules. Drafted [the register](EDGE-HYPOTHESIS-REGISTER.md):
a mechanism-first gate, a table of candidate/rejected hypotheses cross-referenced to
existing results, and the EH-001 CPI nowcast protocol recorded at about 19:05 UTC
before any nowcast input was downloaded, then ran the same day. Research script and
public download only: no application code, migration, gate, schedule, policy or order
path changed; no PHPUnit tests apply. [Results](EDGE-HYPOTHESIS-REGISTER.md#eh-001-results-computed-2026-12-12-after-the-pre-registration).

- [x] Register gate and candidate table written; existing rejected lines recorded.
- [x] EH-001 pre-registered: inputs, point-in-time rule, one-parameter model, split,
  scores, bootstrap, primary/secondary/fail rules and known limits.
- [x] Owner accepts the Cleveland Fed nowcast as a public research input (December 12
  instruction to continue evaluating and testing the next strategy; recorded in the register).
- [x] Step 1: `nowcast_month.json` (7,734,884 bytes, SHA-256 `289883c3…505b5`) filed with
  a manifest after pre-registration commit `0733a0a`; dated daily vintages present for
  162 months from July 2013; publisher's 2023 commentary confirms real-time publication.
- [x] Steps 2–5: development scored 21:53 UTC (123 markets / 29 months at 1 h), holdout
  once at 21:55 UTC (73 / 18). Market log loss beats the model and the blend in both
  periods with intervals above zero on the market's side. **Verdict: no edge found;**
  the single-input nowcast line ends. Trading rule not scored, as pre-registered.
  `research/kalshi/cpi_nowcast_test.py`, results in `research/kalshi/results/`.
- [ ] Next register entries (EH-002 to EH-005) chosen by the owner.
## Kalshi intra-event consistency scan (December 12 UTC, research only, no deployment)

Pre-registered at 18:16 UTC (commit `89a0bb5`, before any price was read) and scored
the same day: three arithmetic identities that legs of one Kalshi event must satisfy
(one-of-N YES asks summing below 1 or NO asks below N-1; hourly ladder monotonicity
across adjacent strikes; range price equal to the difference of the adjacent
above/below strikes), each at the same candle-close minute for every leg, with the
taker fee 0.07 x P x (1 - P) charged per leg. Public GETs only, generic client name,
no credential, no order, at most 2 requests/s with the live capture's quiet window.

- [x] Sample fixed from cached listings only: KXCRYPTOLEAD15M 5,735 five-leg events
  (2026-10-11 to 2026-12-10), KXBTCD+KXBTC 166 complete hours (December 1–10),
  KXETHD+KXETH 132 complete hours (December 4–10); 1,981 batch requests, 0 missing.
- [x] Decision minutes 10 and 5 before close (15-minute events), 40 and 20 before
  close (hourly); a violation qualifies only at 1 cent or more per set after all fees;
  verdict needs 5% of events with a qualifying set, the test 3A bar.
- [x] **Result: no exploitable inconsistency on any identity or series.** Ladder and
  range identities: 0 qualifying sets at any decision minute (and none within a tenth
  of a cent in 298 ladder hours). Coin Race: 4 qualifying "buy every NO" sets out of
  19,824 (0.04–0.05% of events), each lasting a minute, at leader flips, in books whose
  smallest leg typically holds under one contract. Carry-forward, any-pair and tail
  sensitivity scans found nothing more. Realized payoffs matched guaranteed payoffs.
- [x] Conclusion recorded: with test 3A, the model-free question is closed; under the
  owner's stopping rule the Kalshi research track closes and the KXBTC15M forward
  capture runs out its clock to February 6, 2027.
- [ ] Not done: no change under `app/`; no tests added (research script only); the
  October 1–10 ladder hours (pre-cutoff) and the SOL hourly series were not scanned.

Script `research/kalshi/consistency_arb.py`; report `research/kalshi/results/consistency-arb.json`.
[Pre-registration and results](KALSHI-HISTORICAL-PRICE-TESTS.md#consistency-pre-registration-arithmetic-identities-inside-kalshi-events-recorded-2026-12-12-1816-utc-before-any-of-these-prices-were-read).

## Robinhood quote contract review (December 10)

- [x] Fresh catalog-only read confirms optional quote output `data.not_found`;
  connection stays blocked, authorization/policy unchanged, decision 1002 recorded.
- [x] Compatibility source, captured schema and requested-missing/batch cases
  verified with fake clients: PostgreSQL MCP/automatic/dispatch **108 / 730 pass**.
  Composer validation, syntax, Pint, diff, Blade compilation and Vite build pass.
- [x] Owner release/resume instruction, maintenance OFF v11, verified backup/restore
  and quote repair deployment. Additional execution schema drift caught before
  activation; explicit-account/direct-order compatibility follow-up prepared.
- [x] Execution-contract follow-up `6b7080a` deployed; final PostgreSQL MCP/gateway/
  automatic/dispatch **124 / 799 pass**. Fresh native readiness passed; owner-
  authorized ON v12 at 16:49 UTC under unchanged policy v5. No migration.
- [x] Ordinary cycle 1357 completed at 16:53:35 UTC: 2 evaluated, one accepted
  submission; no fill inferred. Final runtime/fence/flag checks pass; decision
  1006 preserves original signal 147070 and observed outcome.
- [ ] Separate frozen equities forward-paper source-continuation/replay review; its
  guard remains active, with no study-history rewrite.

No broker mutation, migration or backfill used as a test. OFF v11 and verified
ON v12 are recorded; 62 flags/environment and all prior agents preserved.
[Exact contract and release boundary](QUOTE-CONTRACT-REVIEW-2026-12-10.md).

## Kalshi L10 cross-market historical test (December 10 UTC, research only, no deployment)

Pre-registered at 16:32 UTC (commit `02c2de5`, before any price was read) and scored
the same day: the round-2 10-minute long-shot rule, unchanged (0.15 / 0.85 at two
thirds of market life, taker fee 0.07 x P x (1 - P)), on seven other one-market-per-
event 15-minute series. Public GETs only, generic client name, no credential, no order.

- [x] Discovery: 150 sub-daily series counted; 77 with 2,000+ settled markets, all
  quadratic fees at multiplier 1; only 15-minute up/down series are one market per event.
- [x] Sample fixed before download: KXETH15M, KXSOL15M, KXXRP15M, KXDOGE15M (10,000 most
  recent markets each), KXGOLD15M, KXWTI15M, KXEURUSD15M (all); 63,450 candle files,
  zero download errors. Throttled from 16:52 UTC to 2 requests/s with a 20-second quiet
  window at every fifth minute after the live capture's 16:50:05 read was rate-limited
  (`PROVIDER_RATE_LIMITED`); recorded as a method amendment before scoring.
- [x] Pass rule (stricter than round 2): mean net > 0 and day-bootstrap 95% interval
  above zero in both chronological halves. **Result: 0 of 7 pass**; pooled 32,661
  trades +0.0002 per contract (-0.0028 to +0.0031); EURUSD negative (-0.0151); Gold
  whole-sample interval barely above zero but fails per half. KXBTC15M's round-2
  sample also fails this stricter rule (first-half interval includes zero).
- [x] Conclusion recorded: the long-shot overpricing is not a general pattern in
  fast-settling Kalshi markets. The BTC forward capture continues unchanged to its
  February 6, 2027 evaluation with a lowered prior; it is not widened to other series.
- [ ] Not done: no change under `app/`; no tests added (research scripts only); the
  other 15 one-market-per-event series and all ladder series remain untested.

Script `research/kalshi/l10_cross_market.py`; report `research/kalshi/results/l10-cross-market.json`.
[Pre-registration, amendment and results](KALSHI-HISTORICAL-PRICE-TESTS.md#cross-market-pre-registration-l10-on-other-fast-settling-series-recorded-2026-12-10-1632-utc-before-any-of-their-prices-or-outcome-rates-were-read).

## Kalshi BTC 15-minute L10 forward paper capture (December 8 UTC, deployed and capturing)

Owner approved deploying both pending increments. Committed **`a69aeb7`** (branch
`kalshi-btc15m-l10-paper`, fast-forwarded to `main`) and deployed it to the runtime
at **14:55 UTC**. Preflight: clean runtime checkout at `927be35`, `postgres` /
`"mcp_trading"` / `mcp_trading_runtime` / owner `admin`, no pending migration, zero
queued or reserved jobs, zero blocking execution dispatches, no bounded Artisan
children. Fresh encrypted backup **`mcp-trading-20261208T140524Z.dump.enc`**
(**1,849,725,990 bytes**, offsite `copied`); isolated restore drill passed
**139 tables / 1,110,261 rows**, encrypted columns readable, scratch dropped. (A first
backup run was interrupted by the owner and discarded; a first drill call failed only
because `--file` expects a path.) Scheduler launches were disabled for the switch;
owner-helper pretend review of `000052` and `000053` matched the reviewed source; the
deploy script applied both as **batch 33**, `/ready` **200**. Verified: four new tables
in `"mcp_trading"` with `pm_immutable` triggers, runtime table grants, config cache
restored to **0600** with no owner connection, all **47** prior `_ENABLED` flags
unchanged with only `KALSHI_BTC15M_PAPER_ENABLED=true` added, `/.env` **403**,
unauthenticated `/mcp/kalshi` **302**, `schedule:list` shows `kalshi:btc15m-paper run`
every five minutes, scheduler restored and the live cycle resumed at 14:56. No
dependency, frontend or order-path change; `000052`'s CPI replay gates stay false.

First rows: the 15:00 market was recorded `missed` (scheduler restart at 14:55:23 was
277 s before close, outside the 540–600 s window; never back-filled). The 15:15 market
was read at **15:05:02.23 UTC, 597.765 s before close**: YES bid 0.69 / ask 0.70, mid
0.695, `no_trade` / `MID_BETWEEN_CUTOFFS`. `report` shows 2 recorded, 0 unrecorded
slots, `orders_placed` 0, `execution_authorized` false, verdict `not_taken_here`.

December 10 review (owner asked why `export` was empty: it had been run from the IDE
checkout against the empty development database; the runtime export held 185 rows).
Report at 16:15 UTC: 198 expected slots, 185 recorded (1 missed, 167 no_trade, 17
trade), 17 settled trades, 15 wins, mean net −0.0404 per contract (early; not an
evaluation). The 13 unrecorded slots split: 8 slots 08:15–10:00 UTC had no KXBTC15M
market on Kalshi at all; 5 slots 01:00–02:00 UTC existed and settled on Kalshi but
the app's list reads failed throughout a local network outage 00:45–02:00 UTC (the
scheduler ran every minute; `mcp_crypto_market_reads` shows 16 consecutive
`transport_unavailable` failures over the same span). Failed runs had left no log
line. Follow-up source change: the schedule entry now appends each run's JSON line,
prefixed with a UTC `at` timestamp, to `storage/logs/kalshi-btc15m-paper.log`; no
rule, table or window change. Committed `3507270`; deployed as `e2db8bb` (the same
change cherry-picked onto `d3fc1eb`) at 16:42 UTC, but a concurrent operator outside
this session redeployed `ac75f58` 44 seconds later, removing it; redeploying `main` at
16:49 then resolved to `6b7080a`, which also carried that operator's December 10
Robinhood quote/write-tool contract re-pins (`config/robinhood_mcp.php`,
`RobinhoodOrderContract.php`, no migration). Verified after the redeploy: schedule
output path set, config cache 0600, `/ready` 200, 48 flags unchanged. The first logged
run (16:50:05 UTC) failed `PROVIDER_RATE_LIMITED`, coinciding with the separate
cross-market research download from the same address; that session was told to
throttle. Two operators deploying the same runtime a minute apart is a process risk:
coordinate deployments through one operator at a time.

- [x] Pre-registered before any capture (11:02 UTC): rule `kalshi_btc15m_l10_v1`,
  540–600 s decision window, displayed-size fills, evaluation date and pass rule.
- [x] Default-off `KALSHI_BTC15M_PAPER_ENABLED`; four fixed public GET routes with
  ticker validation; exact-decimal rule, fees and depth walk; append-only additive
  migration `000053` with check constraints; `run`/`report`/`export` command;
  offline evaluation script that returns `not_due` before the evaluation date.
- [x] New tests: SQLite feature **9 / 51 pass**; PostgreSQL suite **138 tests, one
  skip, zero failures** (`phpunit -c phpunit.pgsql.xml --testsuite PostgreSQL`).
  Pint, `composer validate` and `git diff --check` pass.
- [x] Live read-only decision check at 12:05:03 UTC on real public reads; nothing stored.
- [x] Commit, deploy, migrate the runtime database and enable the gate (owner go-ahead
  December 8; evidence above).
- [ ] Evaluation at the later of 60 days and 1,000 settled trades (not before
  February 6, 2027): `kalshi:btc15m-paper export`, then `forward_l10_eval.py`.

Default `phpunit` (SQLite) run: 1,388 tests with 5 errors and 8 failures, all in
`PaperTrading` forward-trial/cohort/audit tests and unguarded integration tests;
the same 13 fail identically on a clean HEAD worktree, so they predate this change.
No order path, account read, credential or existing gate changed.
[Pre-registration, implementation and live check](KALSHI-HISTORICAL-PRICE-TESTS.md#forward-capture-implementation-december-8-source-only-not-deployed).

## Phase D provisional prospective cohort (December 7 Central / December 8 UTC)

- [x] Owner elects to continue using available information and append later reviews;
  encrypted connection-scoped choice **4**, exact source timestamp unknown.
- [x] Default-off manual study registration freezes method and cost assumptions;
  actual-time forecast/abstention captures retain source packets and fingerprints.
- [x] Encrypted retrospective reviews bind original capture and preserve its bytes;
  stale/missing inputs stay explicit, qualifications false, no orders or P&L.
- [x] First native study/capture saved, **02:57:36 / 02:57:37 UTC**. Fresh BLS read;
  public market refresh rejected, stored quote stale, economics null. No runtime
  deployment, migration, scheduler or persistent gate change; all gates remain off.
- [x] SQLite focused **14 / 59** and PostgreSQL concurrent persistence **1 / 31** pass.
- [ ] Actual outcome collection, separately versioned retrospective comparison and
  scoring of the prospective cohort when evidence arrives; no invented labels.

Full guarded PostgreSQL suite **1,377 tests / 9,059 assertions, two skips, no
failures** passes (256 MiB limit; 131 MiB observed). Composer validation, focused
Pint and diff checks pass. The earlier console failure is clear. No frontend assets
changed. No new migration; earlier replay `000052` is still source/test only. Next: actual-time cohort observations and later
appended reviews, continuing without waiting for external qualification.
[Owner policy, commands, exact native records](PREDICTION-PROSPECTIVE-RESEARCH.md).

## Phase D external qualification recheck (December 7 Central / December 8 UTC)

- [x] Fresh public checks: BLS archive **403**, fee PDF **429**, CPI terms **200**
  matching retained SHA-256, sampled market **200** with differing shutdown text.
- [x] Verified-runtime read-only inspection and payload integrity: existing run
  **318**, completed **00:15:10 UTC**, contains zero fills/settlements within its
  explicitly incomplete historical scope. No broker request or runtime write.
- [x] Owner confirms no provider clarification yet; exact questions prepared,
  not sent. Current normalization's missing liquidity/carry evidence recorded.
- [ ] Original-release provenance/availability, governing amendment/rulebook and
  account-fee clarification, sufficient actual fills for fee replay. Gates stay open.

Focused guarded PostgreSQL **36 tests / 194 assertions pass**, fake clients;
Composer validation and inspection-script syntax pass. Documentation/evidence
only; prior full **1,362 / 8,969, two skips** remains unchanged, not rerun. No new
migration, deployment, flags, credentials, policy, order or public message.
[Evidence and exact external inputs needed](PHASE-D-QUALIFICATION-2026-12-08.md).

## Phase D grouped uncertainty and stress reporting (December 7, source only)

- [x] Paired release-month groups, equal within-group contract weights, decimal
  differences, 256 deterministic draws and one-/three-month calendar blocks;
  sparse bounds null, dependence/coverage/effective sample unknown.
- [x] Fixed post-fit source delay/outage and +/-10pp bias scenarios retain labels
  and calibration, with all-event coverage and same-event baseline deltas.
- [x] Fee/spread/depth/execution-latency stresses remain explicitly unavailable;
  no invented economics, model selection or acceptance from synthetic results.
- [x] V3 registration pins plan/method; explicit `robustness` needs both saved
  phases, source bindings, fresh authorization/gates and an immutable third row.
  Dry-run, restart, old-history review and three-worker convergence pass.
- [ ] Qualified original-release history/availability, real uncertainty and
  independence validation, and actual fee/settlement/execution economics.

Focused PostgreSQL **418 / 2,118**, one SQLite-only fixture skip; SQLite
prediction/unit **412 / 2,009 pass**. Composer validation/platform, Pint and
whitespace pass. Full PostgreSQL **1,362 tests / 8,969 assertions, two skips,
zero failures/errors**, using
`php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
against the guarded test database. A sandbox socket denial was resolved by the approved dedicated
test-database rerun. No new migration/backfill, runtime deployment/gate, provider/
model, account/policy or order change; earlier pending `000052` stays separate.
[Methodology, fixture findings, commands and next gates](PREDICTION-ROBUSTNESS.md).

## Phase D log loss and frozen calibration (December 7, source only)

- [x] Decimal natural-log loss with versioned numerical-only clipping, explicit
  clipping counts, independent 80-place reference vectors and null empty scores.
- [x] Fixed histogram fitted only on calibration examples/labels known before
  validation, exact smoothing, sparse-bin/sample abstention and retained exclusions.
- [x] Frozen artifact/source hash, training provenance, separate raw/calibrated
  forecasts and matched-event validation/holdout metrics with full coverage.
- [x] V2 manifests freeze methodology; original small fixture retained, larger
  invented fixture exercises a fit. Calibration is slightly worse on both held-out
  partitions, with no retuning or acceptance. No trade/P&L conclusion.
- [x] Persisted-development artifact reused at holdout, v1 completed history
  preserved, cross-manifest/fixture changes rejected; three-worker fit convergence.
- [ ] Qualified real history/availability and accepted calibration/independence.
  Next independent work: event-grouped uncertainty and prespecified stress studies.

Focused PostgreSQL **399 tests / 1,900 assertions**, one SQLite-only fixture skip;
SQLite prediction/unit **393 / 1,793 pass**. Composer validation/platform, targeted
Pint and whitespace pass. Full PostgreSQL **1,343 tests / 8,751 assertions, two
skips, zero failures/errors**, using
`php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
against the guarded test database. No deprecations remain. No new migration/backfill, runtime deployment/flag,
account/policy, provider/model, paper or live order change. Pending `000052` stays
separate. [Methodology, fixture findings and commands](PREDICTION-FORECAST-CALIBRATION.md).

## Phase D official CPI release source (December 7, source only)

- [x] Official BLS archive/revision/copyright review; bounded fixed-route manual
  collector and strict exact-value/date/weekday/Eastern-time headline parser.
- [x] Existing immutable document/read journals retain exact bytes, fresh receipt
  times, original claims/rejections and content versions; atomic packet publish,
  scoping, interruption/deduplication and three-process concurrency checks pass.
- [x] Source-declared embargo separated from actual retrieval availability;
  historical availability stays null, vintage stays candidate, all replay/paper/
  execution qualification stays false. New default-off archive gate, CLI/dry run.
- [ ] Successful native exact-byte acquisition and parsing: direct BLS request
  returned **403 at 19:57:39 UTC**, December 7. Research-browser content is not a
  substitute native archive. Original bytes/corrections and historical delivery
  remain unqualified; no candidate is admitted into the fixture replay dataset.

Focused PostgreSQL **363 / 1,705**, one SQLite-only fixture skip; new SQLite
unit/feature **52 / 196 pass**; broader SQLite prediction/unit **357 / 1,601 pass**.
Full PostgreSQL **1,307 tests / 8,556 assertions, two skips, zero failures/errors**,
using `php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
against the guarded test database. Composer validation/platform, targeted Pint and
whitespace pass. No new migration/backfill, runtime deployment/configuration,
broker/model call, policy or order change. Previous pending `000052` is separate.
[Source review, exact native blocker, commands and next work](PREDICTION-CPI-RELEASE-ARCHIVE.md).

## Phase D historical evaluation foundation (December 7, source only)

- [x] Bounded synthetic initial/revision archive, availability cutoffs, exact
  values, target/revision exclusion and chronological event-grouped splits.
- [x] Shared CPI baseline frequency arithmetic, fixed initial-release methodology,
  missing/latest/insufficient-evidence abstention, deterministic frozen replay.
- [x] Actual-time operator-scoped manifest registration with exact archive bytes,
  source/method/PHP/lockfile hashes; separate development/holdout actions, dry runs,
  offline integrity review and one result per phase. New gate defaults off.
- [x] Additive immutable `000052` with no backfill; PostgreSQL schema/trigger/
  forward-only and three-process concurrency checks pass. No runtime migration.
- [x] Exact Brier/reliability, matched-cohort 0.5 benchmark, explicit unknown
  independent count/empty scores, and synthetic delayed/missing/revision stress cases.
- [ ] Verified original-release archive and authoritative availability, historical
  rules/outcomes, executable quotes/depth, actual fees and settlement applicability.
- [ ] Fitted chronological calibration, sufficient independent events, log loss,
  grouped uncertainty and broader sensitivity studies. Phase D stays partial.

Focused PostgreSQL **308 tests / 1,456 assertions**, one SQLite-only fixture skip;
SQLite prediction/unit **305 / 1,405 pass**. Composer validation and targeted Pint
pass. Full PostgreSQL **1,254 tests / 8,334 assertions, two skips, zero failures
or errors** with `php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`.
Composer platform and whitespace checks pass. A sandboxed PostgreSQL attempt could not access the socket; the approved
rerun passed against the guarded test database. No dependency/frontend change,
provider/model call, deployment, runtime flag, policy, paper or live order change.
[Behavior, fixture results, operation and limitations](PREDICTION-MARKETS-PHASE-D.md).

## Console regression repair (December 7, source only)

- [x] Reproduced the existing console failure: the decision-history form exposed
  `mcp.live.decision`, omitted from the test's explicit reviewed-action allowlist.
  Reviewed the existing authenticated, account-scoped, throttled POST handler and
  CSRF/confirmation tests; added that route to the allowlist and required it to
  remain reachable. The test still rejects unreviewed forms and missing CSRF tokens.
- [x] Focused console/decision-history checks pass on PostgreSQL and SQLite:
  **9 tests / 251 assertions** on each; Composer validation, targeted Pint pass.
- [x] Full PostgreSQL regression: **1,222 tests / 8,215 assertions, two skips,
  zero failures/errors**, using
  `php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
  against the guarded test database. The first sandboxed attempt could not access
  the PostgreSQL socket; the approved rerun passed. Whitespace checks pass.

No application behavior, migration, dependency, runtime gate or deployment change.
Actual paid-fee replay remains blocked by absent matching fills and missing retained
liquidity/accumulator evidence; governing CPI terms/amendment applicability remains
unresolved. Neither is fixed by changing tests. Next independent work is Phase D
vintage-safe evidence/fixture replay; real-market paper admission remains blocked.
[Source evidence and outstanding clarification questions](KALSHI-ACCOUNT-FEE-CONTEXT.md).

## Prepared account fee context (December 7)

- [x] Owner direct-account confirmation recorded in encrypted decision history (#3),
  with unknown signup/source times left null and no policy/execution effect.
- [x] Versioned encrypted research context, owned source binding and 300-second
  freshness, latest-run/production checks, request/base conflicts and concurrency.
- [x] Exact observed fee costs with null for no observations; no model replay or
  entitlement inferred from empty history; no change to old fill fingerprints.
- [x] Additive immutable `000051`, default-off gate, offline review and dry run.
- [x] Committed/deployed `8012a6f` plus `927be35`; migration batch 32, verified
  backup/isolated restores, unchanged 57 prior flags/environment and loaded agents.
- [x] Native encrypted context 1/version 1, owner decision 3, current fee read and
  stored document binding; dry run and readback with persistent gate off passed.
- [ ] Broker fee-entitlement/replay and full governing rulebook/contract applicability.

Focused PostgreSQL **282 / 1,543**, one SQLite-only fixture skip; final migration/
concurrency **1 / 16 pass**; SQLite **272 / 1,293 pass**. Composer validation/platform,
Pint/diff pass. No dependency/frontend-source change or backfill. Full regression
completed: **1,220 / 8,127**, one pre-existing console allowlist failure
(`mcp.live.decision`), two skips. The initial full process exceeded its 128 MiB
memory budget in a large JSON fixture; final run used test-process-only 256 MiB,
with production limits unchanged. Command:
`php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`.
Verified **December 7, 15:44 UTC**. Native optional-field correction preserves the
initial rejected fee-change record and uses a new UUID. Post-correction PostgreSQL
**284 / 1,555**, one fixture skip; focused SQLite **35 / 161 pass**. Context records
0.0001 as an assumption, no matching fills/settlements, unknown paid fees, and all
qualification flags false. [Rollout, records and clarification questions](KALSHI-ACCOUNT-FEE-CONTEXT.md#verified-deployment-and-native-records).

Commands: `vendor/bin/phpunit tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets`;
`vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets tests/Integration/KalshiFeeContextPersistenceTest.php tests/Integration/PredictionDocumentPersistenceTest.php tests/Integration/KalshiStreamPersistenceTest.php tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`.

## Local Kalshi document import and binding (December 7)

Deployed **`c9aeec6`**, verified **14:19 UTC**, no migration. Encrypted backup/
offsite and isolated **138-table / 1,066,778-row** restore passed; readiness/privacy/
help/grants/cache checks pass. All **56 existing flags** and environment/migration
state unchanged, new gate off. Authorized one-shot native import retained seven
files; fresh 20-market discovery and sampled `KXCPI-26DEC-T0.0` binding pass core
hashes, contract reference and conditional CPI fee-profile checks. Two target
indexes lack that ticker; rulebook alignment still requires confirmation. Four
research results and stored bytes verified with gates off. [Actual records](KALSHI-LOCAL-DOCUMENTS.md#verified-deployment-and-native-records).

- [x] Explicit bounded PDF/CSV imports, fixed source claims, exact bytes/hash/local
  acquisition; reject HTML challenge pages, symlinks, malformed and oversized files.
- [x] Immutable scoped atomic archive, distinct receipts/deduplication, interrupted
  claims, concurrent workers without HTTP, revocation and offline integrity review.
- [x] Owned stored import/cost/snapshot/observation binding; conditional CPI fee
  profile and literal rulebook-reference mismatch; no automatic semantic approval.
- [x] Supplemental exact-ticker coverage, with absent/empty/multiple rows explicit.
- [x] Native seven-file dry run, all reviewed hashes match, no HTTP/database writes.
- [x] Native persisted seven-file import/readback and fresh conditional CPI binding,
  with all permanent settings unchanged and qualification flags false.
- [ ] Governing rulebook/contract applicability, current/account fees, vintage/
  calibration and full real-market paper qualification.

Focused PostgreSQL **271 / 1,491**, one SQLite-only fixture skip; SQLite **262 /
1,255 passed**. Composer validation/platform, Pint/diff pass. No migration, backfill,
dependency or frontend-source change. Final full PostgreSQL **1,209 / 8,073**, only
the pre-existing console allowlist failure (`mcp.live.decision`), two skips. The
oversized test fixture initially exhausted the full suite's memory budget; a sparse
fixture fixes the test allocation and the final full run completes with no new
failure. Final focused local import/persistence after that change: **15 / 96 pass**.
Full command: `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`.
Deployment/native persisted evidence follows.
[Behavior and import evidence](KALSHI-LOCAL-DOCUMENTS.md).

Verification commands: `vendor/bin/phpunit tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets`;
`vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets tests/Integration/PredictionDocumentPersistenceTest.php tests/Integration/KalshiStreamPersistenceTest.php tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`.

## Kalshi fee-change evidence (December 7 UTC)

Committed/deployed **`cb84b3b`**, verified **13:02 UTC**, no migration/backfill.
Encrypted backup/offsite and isolated **138-table / 1,065,431-row** restore passed.
Readiness/privacy/help/cache/grant/trigger checks passed; all **55 previous flags**,
environment hash, migration count and research-row counts unchanged. New gate off;
no new schedule or execution activation. Fresh document reads at **13:07 UTC**
still returned 429. [Actual rollout and remaining blockers](KALSHI-FEE-CHANGE-EVIDENCE.md).

- [x] Fixed public KXCPI series/event change routes, strict scope and bounded pages.
- [x] Owned immutable cost/snapshot/observation binding; exact current fee drift,
  explicit future changes/override clears and independently retained retrieval times.
- [x] Rejection without partial evidence, interruption/concurrency/revocation guards,
  scoped offline integrity review, new default-off gate and no order path.
- [x] Native two-feed sample at 05:03:09 UTC, empty rows/terminal cursor, no writes.
- [ ] Fee-PDF bytes and current rulebook: native sources still return 429.
- [ ] Full settlement/fee applicability, vintage/calibration and real-market paper admission.

Focused PostgreSQL **254 / 1,391**, one SQLite-only fixture skip; SQLite **246 /
1,168 passed**. Composer validation/platform, Pint and whitespace pass. No migration,
backfill, dependency or frontend-source change. Full serial PostgreSQL **1,192 /
7,973**, only the pre-existing console allowlist failure (`mcp.live.decision`), two
skips (existing environment + SQLite-only fixture). No new failure. Command:
`vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`, guarded test database only.
[Behavior, current sources and precise blockers](KALSHI-FEE-CHANGE-EVIDENCE.md).

Commands: `vendor/bin/phpunit tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets`;
`vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets tests/Integration/PredictionDocumentPersistenceTest.php tests/Integration/KalshiStreamPersistenceTest.php tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`.

## Kalshi document archive and conditional bindings (December 7 UTC)

Committed/deployed **`88a3ba3`**, verified by **04:56 UTC**; migration `000050`
batch **31**. Encrypted backup/offsite copy and isolated **137-table / 1,057,016-row**
restore passed. Readiness/privacy/CLI/grants/immutability/cache checks passed;
all **54 existing flags** and `.env` hash unchanged. New document gate and existing
prediction/stream gates off, no new schedule or trade. [Actual rollout](KALSHI-DOCUMENT-EVIDENCE.md#verified-deployment).

- [x] Fixed public document collector; exact bytes/hash/URI/time; no redirects or retries.
- [x] Additive immutable user-scoped archive and atomic request/result bindings;
  deduplicated versions, separate retrieval receipts, interruption and concurrent claims.
- [x] Owned cost/snapshot/observation fingerprints, reference matches and later
  availability; never backdate qualification or rewrite the original study.
- [x] Default-off document gate, scoped offline integrity review, no order/entry path.
- [x] Native two-document dry run, both hashes match reviewed byte profiles, no writes.
- [ ] Exact fee-PDF bytes/review: fixed endpoint returned HTTP 429 again at 04:44:15 UTC.
- [ ] Full rulebook/settlement semantics, fee applicability and real-market paper admission.

PostgreSQL prediction/unit/persistence/concurrency checks: **230 / 1,269 passed**.
SQLite prediction/unit final: **223 / 1,055 passed**. Final PostgreSQL archive/
persistence after the review-timing guard: **17 / 111**, one SQLite-only fixture
skip. Full serial PostgreSQL **1,169 / 7,851**, one pre-existing console allowlist
failure (`mcp.live.decision`), two skips (existing environment + SQLite-only fixture).
No new failure. `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error` was run
against the guarded test database; no runtime database was tested.
Composer validation/platform, Pint
and diff checks pass. No dependency/frontend change; migration `000050` is additive,
no backfill. [Behavior, native evidence and blocked acceptance](KALSHI-DOCUMENT-EVIDENCE.md).

Commands: `vendor/bin/phpunit tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets`;
`vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets tests/Integration/PredictionDocumentPersistenceTest.php tests/Integration/KalshiStreamPersistenceTest.php tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`.

## Kalshi authenticated stream capture (December 6 Central / December 7 UTC)

Deployment follow-up: committed/deployed **`6c8cb20`**, verified by **2026-12-07
04:02 UTC**. Migration `000049` applied as **batch 30** through the reviewed owner
helper to `postgres` / `"mcp_trading"`. Both new encrypted evidence tables are empty,
have enabled immutable triggers and runtime SELECT/INSERT grants; no pending
migrations or backfill. Config cache is **0600**, with no owner connection cached.

Encrypted backup **`mcp-trading-20261207T035643Z.dump.enc`**, **1,751,607,303 bytes**,
verified and offsite `copied`. Isolated restore passed **135 tables / 1,056,046
rows**, encrypted columns readable, scratch database dropped and zero remaining
restore plaintext files. Independent remote retrieval is not established by copying.
The maintenance window waited for one queued job and two bounded children to finish,
then observed zero jobs/submitting dispatches/children before checkout. Locked
dependency install, frontend build, config refresh and service restart completed.
Readiness **200**, unauthenticated Kalshi access **302**, `/.env` **403** and new CLI
help passed; only previously loaded agents were restored.

All **53** previous effective feature flags and the private runtime environment file
were verified unchanged. The **new native stream flag is false**; research,
observations and paper remain false. Existing native monitoring continues under
its prior settings. No persisted operator capture, new schedule, broker mutation,
permission/policy change or entry activation was used as a deployment test. The
two-book native preflight below was a separate, explicit in-memory candidate read.

- [x] Explicit default-off manual native CPI subscription, fixed WSS/signing/channel
  surface, shared native credentials, maintained locked client and bounded session.
- [x] Contiguous subscription sequence, per-market clocks/UUIDs, snapshots/replacement,
  exact deltas/depth, poisoning on gaps/reset and no retry/reconnect or guessed quotes.
- [x] Separate server publication/delta/local receipt times. Observed 48 ms clock
  skew is preserved with a bounded 0–250 ms transport allowance, never quote freshness.
- [x] Encrypted immutable request/results, fresh owner/binding publication checks,
  one persisted connection claim under concurrency, interruption/no-replay and offline
  retained review after read flags/disconnection, with fixed counts-only CLI output.
- [x] Live authenticated candidate preflight: two CPI books / three messages /
  2,254 bytes at **03:40:31 UTC**, with no database writes or persistent flag change.
- [x] Owner-helper pretend review of `000049` passed against verified `postgres` /
  `"mcp_trading"`; 53 prior runtime flags captured privately before deployment.
- [x] Exact committed release deployment and unchanged disabled stream gate verified.
- [ ] Persisted operator capture/activation under separately configured read gates.
- [ ] Hash-bound contract/fee review, original release vintages and calibration;
  real-market paper/live eligibility stays blocked.

[Scope, time semantics, commands and limits](KALSHI-STREAM-EVIDENCE.md).
Final targeted PostgreSQL: **214 tests / 1,158 assertions passed**. SQLite prediction/
unit tests: **207 / 956 passed**. Includes three concurrent private-capture workers,
immutable triggers, encrypted annotations, schema placement and all prior prediction
accounting/monitoring tests. Final full serial PostgreSQL: **1,152 tests / 7,740
assertions, one pre-existing console allowlist failure and one skip**. The unchanged
failure still omits `mcp.live.decision`; no shared console route/form was changed.
Initial zero-tolerance native preflights were rejected for small clock skew; no
timestamps were rewritten. An initial large-string stress fixture hit the shared
JSON decoder limit before the wire-byte test; the fixture now uses many small fields
to test the intended aggregate bound. The superseded broad run stopped on that
fixture error; final verification uses the corrected fixture and clock tests.

Locked client **amphp/websocket-client 2.0.2** adds 19 packages total, with **zero
existing version changes**. Composer audit reports **34 advisories across eight
pre-existing packages**, none for new dependencies; audit is not a pass and security
remediation is separate. Composer validation/platform, Pint and diff checks passed.
No frontend edit or build requirement in source; no scheduler or order surface.
Migration `000049` adds two forward-only encrypted evidence tables, with no backfill.

Commands:

- `vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets tests/Integration/KalshiStreamPersistenceTest.php tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`
- `vendor/bin/phpunit tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets`
- `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
- `composer validate --no-check-publish`, `composer check-platform-reqs`,
  `composer audit --locked --format=json`, `vendor/bin/pint --dirty --test`,
  `git diff --check`.

## Kalshi research deployment verified (December 6 Central / December 7 UTC)

Committed and deployed **`980745e`**, verified by **2026-12-07 03:15 UTC**. Reviewed
forward-only migration `000048` applied as **batch 29** to `postgres` /
`"mcp_trading"` through the existing private schema-owner helper. Both new evidence
tables are empty, readable/insertable by `mcp_trading_runtime`, and have their
enabled immutable-history triggers. No migration remains pending; no backfill.

Fresh encrypted backup **`mcp-trading-20261207T031048Z.dump.enc`**, **1,751,357,843
bytes**, verified and reported offsite `copied`. The isolated restore drill passed
**133 tables / 1,055,301 rows**, encrypted columns readable, scratch database dropped
and plaintext cleaned. Offsite copy does not prove independent remote retrieval.

The native deployment script completed locked dependency installation, frontend
build, configuration refresh and FPM restart. Scheduler/loaded workers were briefly
interrupted after checking zero queued/reserved jobs, zero submitting dispatches
and zero active bounded Artisan children; only previously loaded agents were
restored. No manually triggered schedule or broker mutation was a deployment test.
Readiness returned **200**, unauthenticated Kalshi access **302**, and `/.env` **403**.
Both new CLI help commands loaded successfully.

All **52** previously captured effective feature flags and the private runtime
environment file were verified unchanged. The new observation flag is **false**;
research and paper flags remain **false**. Existing native Kalshi account/scheduled/
history reads remain enabled. Configuration cache is **0600**, with no schema-owner
connection cached. New-path live preflight, research activation and execution-grade
qualification remain open; no paper/live order capability was activated.

The completed source verification remains **183 / 1,009** targeted PostgreSQL,
**177 / 827** SQLite, and **1,121 / 7,591** full PostgreSQL with the one pre-existing
console allowlist failure and one skip. No application code changed for rollout.

### Preparation evidence

The owner requested committing and deploying the two tested research increments.
The runtime checkout is clean at `62d3255`; its local origin is this development
repository. Read-only preflight verified database `postgres`, quoted schema
`"mcp_trading"`, restricted role `mcp_trading_runtime` and owner `admin`. The owner
helper's selected-path pretend review of `000048` passed: two additive evidence
tables, foreign/unique constraints and immutable triggers, with no backfill.
All 52 existing effective feature flags were captured privately for comparison.
Research/paper are off; existing native Kalshi monitoring/scheduled/history reads
are on. Release will preserve those values and keep the new observation gate off.

Release procedure: commit the reviewed files, fresh encrypted backup and isolated
restore drill, drain existing work during a brief scheduler/worker maintenance
interruption, deploy the exact commit through the existing script with the private
owner migration helper, then verify schema/grants/immutability, private cache,
unchanged environment/flags, readiness and endpoint privacy before restoring only
previously loaded services. No research activation, account policy or trading
permission change is included. Actual commit/backup/deployment evidence follows
only after successful verification; this preparation is not a deployment claim.

## Kalshi contract-bound cost studies — source increment (December 6, 2026)

- [x] Exact versioned hypothetical single-order fill fees: microdollar ceiling,
  explicit balance precision, negative cash-flow floor, partial-fill carry/rebates
  and mixed maker/taker liquidity, with independent worked examples.
- [x] Owned observation/snapshot binding, bounded current market/event/series GETs,
  contract/rule/document-reference change detection and paired event fee overrides.
- [x] Flat/unknown fee models, changed/closed contracts and unknown fee entitlement
  cannot become zero costs, actual fills, forecast outputs or entry eligibility.
- [x] Shared immutable read journal preserves depth request fingerprints, claim
  concurrency, interruption/no-replay behavior and publication authorization.
- [x] New CLI with explicit hypothetical fill inputs, conditional totals and all
  entry gates retained; source defaults and existing runtime settings unchanged.
- [ ] Authenticated timestamped stream capture, hash-bound document/fee applicability
  review, first-release vintages and calibration before real-market paper entries.
- [x] Operator deployment/migration and unchanged disabled research gates verified
  in `980745e`; see the deployment checkpoint above.
- [ ] New detail/event path live preflight and activation; account identity/cash-flow
  completeness and bounded demo execution remain open.

[Behavior, commands, model assumptions and source contracts](KALSHI-CONTRACT-COST-STUDIES.md).
Targeted PostgreSQL **183 tests / 1,009 assertions passed**; SQLite prediction/unit
tests **177 tests / 827 assertions passed**. Includes original depth concurrency and
three concurrent cost workers with exactly one three-GET sequence, immutable results,
schema placement and rollback/redeployment checks. No additional migration; this
increment reuses pending `000048`. No operator DDL, brokerage mutation, flag/policy
change, schedule, dependency update, frontend edit or paid model call.

Commands:

- `vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`
- `vendor/bin/phpunit tests/Feature/PredictionMarkets tests/Unit/PredictionMarkets`
- `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
- `composer validate --no-check-publish`, `composer check-platform-reqs`,
  `vendor/bin/pint --dirty --test`, `git diff --check`.

Full serial PostgreSQL: **1,121 tests / 7,591 assertions, one existing failure,
one skip**. The unchanged console action allowlist still omits `mcp.live.decision`;
no shared UI/route/allowlist file changed. Composer validation/platform, final Pint
and `git diff --check` passed. No frontend build was required because no assets or
views changed. New detail/event provider paths were not exercised live; HTTP and
failure contracts are verified with fakes and primary documentation. Next:
authenticated timestamped provenance and hash-bound semantic/fee review, preserving
all entry gates.

## Kalshi market-data observations — source increment (December 6, 2026)

- [x] Separately default-off manual public CPI book batch and fixed series reads;
  owned snapshot scope, exact decimals, identity/order checks and bounded transport.
- [x] Exact opposite-outcome bid-to-ask conversion; empty/one-sided books remain
  unknown, and missing authoritative source time cannot be replaced by retrieval.
- [x] Immutable staged requests and terminal results; concurrent claim, changed-input
  rejection, no replay after interruption, authorization recheck and sanitized failures.
- [x] Additive migration `000048` tested only on the dedicated PostgreSQL fixture;
  placement, immutable triggers, concurrency and destructive-rollback refusal verified.
- [x] Credential-free public adapter preflight passed: two CPI books / 90 bid levels
  and normalized series metadata at **22:58:53.012529 UTC**. No database write.
- [x] Runtime source/migration deployed in `980745e`, with the observation gate off.
- [ ] Observation activation and persisted native operator read.
- [ ] Authoritative book times, exact per-market rules and applicable fee versions,
  original-release vintages and calibration; real-market paper entries stay blocked.
- [ ] Canonical account identity/cash-flow completeness, bounded demo execution and
  a separately activated production execution boundary.

[Behavior, commands, source contracts and limitations](KALSHI-MARKET-DATA-EVIDENCE.md).
Focused PostgreSQL: **145 tests / 848 assertions passed**, including all prediction
feature tests, observation/foundation/paper concurrency, Kalshi persistence and schema
placement. SQLite prediction features: **139 tests / 675 assertions passed**.
Full serial PostgreSQL: **1,083 tests / 7,430 assertions, one existing failure,
one skip**. The failure is the unchanged console-action allowlist missing
`mcp.live.decision`, already documented before this increment. No shared UI, route
or action-allowlist file changed. Composer validation/platform, targeted Pint and
`git diff --check` passed. No frontend build was required because assets/views
are unchanged.

Commands:

- `vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Integration/PredictionObservationPersistenceTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/KalshiMonitoringPersistenceTest.php tests/Integration/SchemaPlacementTest.php`
- `vendor/bin/phpunit tests/Feature/PredictionMarkets`
- `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`
- `composer validate --no-check-publish`, `composer check-platform-reqs`,
  `vendor/bin/pint --dirty --test`, `git diff --check`.

No operator migration, deployment, runtime flag/policy/credential change, scheduler,
frontend edit or paid model call. No order/preview/cancel/funding path was added or
called. Source defaults remain off. The existing explorer/evaluation/paper engine
does not consume these observations. Next: timestamped provenance and verified
per-market rule/cost binding before real-market paper qualification.

## Kalshi scheduled reconciliation and prepared limits (December 6, 2026)

- [x] Default-off five-minute GET-only schedule, native background-child retention,
  stable present-slot UUIDs, overlap/active-read protection and no retries/backfills.
- [x] Gated current/settled/archive traversal, stable-cutoff checks, economic overlap
  deduplication, archival fill evidence and explicit handoff/settlement-detail gaps.
- [x] Encrypted immutable policy proposals with owned decision/source references,
  base-version concurrency, exact caps, fee inclusion and bonus/deposit exclusions.
- [x] Account-scoped dashboard shows archive observations and prepared-only policy.
- [x] Production history read succeeded at 21:46:35 UTC with empty selected-scope
  settled positions/combined orders/combined fills; handoff uncertainty remains explicit.
- [x] Deployed migration `000047`, activated scheduled/history reads, verified a
  native scheduler-produced slot and prepared the private owner proposal at runtime.
- [ ] Qualified real-market data, identity/cash-flow completeness, demo execution,
  enforced submission-time policy and separate production execution activation.

[Commands, source boundaries and rollback](KALSHI-SCHEDULED-RECONCILIATION.md).
Final targeted PostgreSQL: **118 tests / 695 assertions** including existing prediction
foundations/concurrency/placement plus native sync/policy races and immutable policy
history. Final SQLite: **113 tests / 542 assertions**. Full serial PostgreSQL:
**1,056 tests / 7,277 assertions, one existing failure, one skip**. The sole failure
remains the unchanged console-action allowlist missing `mcp.live.decision`.
Composer validation/platform, Pint and frontend build passed. Owner migration pretend
review passed against the verified runtime schema. A schedule-registration test
caught placement below the legacy guard; the registration was moved before that
return and verified with every legacy schedule disabled. No legacy flag was enabled.
Source defaults remain off; execution is not implemented or activated by this increment.

Runtime evidence: deployed **`62d3255`** after encrypted verified backup
`mcp-trading-20261206T214907Z.dump.enc` (**1,749,253,325 bytes**, encrypted offsite copy
reported copied). Reviewed forward migration `000047` applied to the existing
verified `postgres` / `"mcp_trading"` schema; no pending migration remains. Only
`KALSHI_SCHEDULED_READS_ENABLED` and `KALSHI_HISTORY_READS_ENABLED` were newly enabled;
all prior captured feature flags, including native account reads and existing equity
execution configuration, were read back unchanged. Private environment backup and
owner-only config cache were verified. No new LaunchAgent or task resumption.

The existing scheduler log records `kalshi:reconcile --once` launched in background
at **21:55:12 UTC**. Native run **2** completed at **21:55:14.584720 UTC** with the
expected deterministic scheduled-slot UUID and archive pages complete. No manual
reconcile command or generic `schedule:run` was used to trigger this acceptance read.
The installed scheduler's `AbandonProcessGroup=true` was read back, and the child's
persisted result proves it survived the scheduler parent. Selected-scope settled
positions and combined orders/fills remain empty; handoff uncertainty and unknown
canonical broker identity remain explicit. This is one observed successful slot,
not proof of uninterrupted future availability or complete historical performance.

Prepared encrypted policy **1 / version 1**, referencing original private owner-risk
decision **1** and fresh scheduled observation **2**. It is **prepared_only** with
`execution_authorized=false`; actual values remain outside repository documentation.
Current phase authorization is separately preserved in encrypted owner note **2**.
No active policy, demo/live order, cancellation, funding, LLM loop or broker permission
change was introduced. The dashboard returned **200** with archive/proposal content,
readiness returned **200**, and unauthenticated Kalshi access returned **302**.
No independent browser visual review was performed. Unrelated math-skill files are
untouched. Next: qualified market data and a bounded demo execution milestone, with
identity/cash-flow gaps resolved before any separately activated production boundary.

## Kalshi monitoring — persistent native reads (December 6, 2026)

- [x] Existing-operator native credential binding, Laravel encryption, immutable
  owner/environment/key scope, separate demo/production and local disconnection.
- [x] Staged idempotent collection, all-page validation, exact decimals and source
  provenance, atomic encrypted publication and retained last-valid observations.
- [x] Immutable persistent fill deduplication/conflict rejection, observed broker
  user-ID consistency and explicitly unattributed broker orders/position changes.
- [x] Authenticated account-scoped dashboard and encrypted immutable owner notes
  retaining recommendation/choice/provenance/times separately, with no execution effect.
- [x] PostgreSQL concurrent bind/sync request checks, immutable triggers, scope
  protection, outage/interruption/revocation and stale-data checks.
- [x] Owner email verified as an existing authorized operator in the deployed app;
  no login or authorization grants created in either database.
- [x] Native production collection succeeded at 21:20:35 UTC after balance spacing
  repair; empty positions/recent orders/fills/settlements in primary event exchange 0.
  A prior 429 failed closed, with no automatic retry. Canonical account identity
  remains unknown when no order history exists.
- [x] Runtime rollout/binding: verified deployment, additive migrations, encrypted
  credentials, completed read and authenticated dashboard; actual evidence below.
- [ ] Archived history, other subaccounts/exchanges, canonical identity/key rotation,
  cash-flow/promotional-credit reconciliation, qualified real-market entries, applied
  versioned risk policy, demo execution and a production order boundary.

[Source behavior, commands and limitations](KALSHI-MONITORING.md).
Migration `000046` adds five account-scoped monitoring/evidence tables, with no
backfill or destructive rollback. `000043`–`000045` remain required for the earlier
prediction source and immutable-history function. No new scheduler or Kalshi write
capability. Exact decimal arithmetic, native signing and the existing operator gate
are reused; unrelated math-skill files are preserved.

Verification: final targeted PostgreSQL **108 tests / 635 assertions**; SQLite
**103 tests / 490 assertions**. Full serial PostgreSQL
regression: **1,046 tests / 7,216 assertions, one existing failure, one skip**.
The existing failure is the unchanged `ConsoleInterfaceTest` action allowlist missing
`mcp.live.decision`. Composer validation/platform, Pint, frontend build and diff
checks passed. Owner migration pretend against the verified runtime schema passed;
this is review evidence, not proof of applied DDL. Next milestone remains read-only
coverage/canonical binding and owner-policy preparation before any execution work.

Runtime evidence: deployed **`ace8158`** after encrypted verified backup
`mcp-trading-20261206T212233Z.dump.enc` (**1,749,049,528 bytes**, encrypted offsite copy
reported copied). Four reviewed additive migrations `000043`–`000046` applied to the
verified `postgres` / `"mcp_trading"` schema using the separate schema owner; no
pending migration remains. The first deployment attempt stopped before migrations
because npm was absent from that shell PATH; the documented verified Node path
completed the same deployment. No unrelated runtime source or permissions changed.

The explicitly supplied existing login was verified as an existing operator and
bound to native connection **1**. At **21:26:24 UTC**, persistent production run **1**
completed with empty selected-scope positions/recent orders/fills/settlements.
Credential content and private account values are omitted here. Native credentials
are encrypted, app config cache is owner-only, and only the new Kalshi read flag
was persistently enabled. Existing equity connection count and all previous runtime
feature flags were read back unchanged. Both prediction entry flags remain off.
Encrypted retrospective owner-discussion record **1** preserves recommendation and
actual choice separately; it applies no policy and permits no order.

Authenticated route rendering returned **200**, showed the saved observation and
owner decision without private-key material. Actual readiness returned **200**,
unauthenticated `/mcp/kalshi` returned **302** to login, and `/.env` returned **403**.
No independent browser visual review was performed. The dashboard reads stored
observations; **sync is explicit/manual, with no new recurring collector or trading
schedule**. After five minutes the retained observation is marked stale. Production
writes/preview/cancellation/funding were not used as tests or performed by this work.
Unrelated math-skill files remain untouched. No Kalshi automated trading is active.

## Kalshi onboarding — native read preflight (December 6, 2026)

- [x] Confirmed two owner-installed Kalshi MCP connections through connected-app
  permissions; no duplicate connection or permission changes.
- [ ] MCP portfolio tool invocation: Kalshi tools are absent from this chat's
  exposed inventory despite confirmed authorization.
- [x] Independently gated fixed native balance GET with mandatory environment,
  primary subaccount/event exchange scope, exact-dollar parsing and provenance.
- [x] Native RSA-PSS/SHA-256 and raw Ed25519 signatures, owner-only credential-file
  CLI, sanitized failures, bounded requests and no retry/redirect/order surface.
- [x] Owner-authorized production read with the supplied native Ed25519 key:
  authentication and balance schema verified at 21:05:03 UTC. Financial values and
  credentials remain outside repository documentation/fixtures.
- [ ] Persistent app account/operator binding: no operator is configured in the
  source checkout; the guarded CLI operator acceptance check is not complete.
- [ ] Full holdings/orders/fills reconciliation, encrypted account decision history,
  versioned risk policy, data qualification, demo execution/recovery and an explicitly
  activated venue execution boundary. Automated Kalshi trading remains unimplemented.

[Connection boundaries and operator procedure](KALSHI-CONNECTION-SETUP.md).
No migration/backfill, dependency upgrade, frontend change, deployment or persisted
runtime flag change. The production read enabled its gate only in that process.
No account funding, order, cancellation, transfer or trading activation occurred.
The supplied private-key file was tightened to owner-only permissions.

Verification: PostgreSQL and SQLite `KalshiAccountReadTest` each passed **12 tests /
57 assertions**, including failure statuses, malformed/stale-contract fields,
precise signatures and private-file/operator refusals. Composer validation/platform,
Pint and diff checks passed. The serial full PostgreSQL regression before the final
Ed25519 test addition ran **1,033 tests / 7,111 assertions**, with one known existing
`ConsoleInterfaceTest` failure (allowlist omits `mcp.live.decision`) and one skip.
An earlier overlapping PostgreSQL run was discarded and rerun serially; no operator
database was involved. Next increment: persistent native account binding and
complete read-only portfolio reconciliation, preserving all execution gates.

## Prediction markets — Phase C fixture accounting (December 6, 2026)

- [x] Separate immutable synthetic accounts with a frozen versioned $100 default
  policy, request-idempotent opening cash and exact-decimal balanced journals.
- [x] Account-locked cash/holding reservations and event/group/total risk caps,
  conservative synthetic EV, opposing-side rejection and audit of valid denials.
- [x] Strictly later, fresh, latency-aware book fills, adverse shared fill math,
  partial fills, depth consumption, cancellation, expiry and risk-reducing exits.
- [x] Pending/contested, YES/NO, void and versioned corrected fixture settlements;
  retries do not duplicate cash, and unfunded corrections pause without overdraft.
- [x] Reconciliation, unavailable marks, persistent drawdown/operator/integrity
  pauses, rollback/restart checks and recovery with entry gates off.
- [x] Explicit fixture demonstration, read-only owned account/journal UI and CLI.
  Phase B's research output remains non-eligible and cannot authorize these orders.
- [ ] Real-market paper entries: still blocked pending verified per-market rules,
  quote/depth source times, original release vintages, costs and calibration.
- [ ] Phase D: point-in-time historical evaluation, beginning with vintage-safe
  evidence/fixture replay; do not claim tradable P&L from incomplete history.

[Source boundaries, commands, manual ledger review and limits](PREDICTION-MARKETS-PHASE-C.md).
Migration `000045` adds seven immutable paper tables; existing research/legacy
portfolios are preserved. No backfill, operator DDL, deployment, scheduler,
credential, execution-policy, capital or brokerage mutation. Both development
prediction flags were read back **false**. No dependency upgrade or second strategy
engine: shared decimal/adverse-fill arithmetic is reused; the binary accounting
adapter has no market-data or broker client. Concurrent unrelated math-skill files
were observed and left untouched.

Actual checks:

- `composer validate --no-check-publish`, `composer check-platform-reqs`,
  `npm run build`, targeted Pint and `git diff --check`: passed.
- Final guarded PostgreSQL:
  `vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Integration/PredictionPaperConcurrencyTest.php tests/Integration/PredictionMarketFoundationTest.php tests/Integration/SchemaPlacementTest.php`:
  **84 tests / 477 assertions passed**. Includes independent concurrent workers for
  opening credit, capacity admission, shared-depth fills and settlement, all seven
  new tables' immutable triggers, placement and down-refusal/redeployment.
- SQLite `vendor/bin/phpunit tests/Feature/PredictionMarkets`:
  **80 tests / 356 assertions passed**. Decimal text storage avoids SQLite numeric
  affinity introducing binary floats; PostgreSQL remains authoritative.
- Full `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`:
  **1,022 tests / 7,059 assertions, one existing failure, one skip**. Failure remains
  `ConsoleInterfaceTest::test_populated_pages_protect_every_form_and_expose_only_reviewed_actions`:
  the pre-existing action allowlist omits `mcp.live.decision`. It was reproduced on
  the original UI/routes during Phase A; no existing allowlist or form changed.

Synthetic acceptance: $100 opening cash, three contracts reserved, two later fills
at adverse .55/.56 with .02 fee each, one remainder expired, declared YES payout $2.
Ending cash/NAV **$100.85**, fees **$0.04**, realized net **$0.85**, zero held quantity/
reserve and balanced journals. This is fixture arithmetic, not actual returns.
Research refusal is retained separately; no uncalibrated forecast becomes a signal.

Only `mcp_trading_test` / `mcp_trading` was migrated. No browser visual review,
operator migration/runtime grants, live provider-to-simulation integration,
real-market settlement or investment-performance acceptance was performed. The
fixture-only accounting milestone is complete; broader data gates remain open.
Rollback disables fixture entry gates and keeps history. There is no automatic
resume/reset path. Next: Phase D data/replay foundations, preserving all entry gates.

## Prediction markets — Phase B research (December 6, 2026)

- [x] Fixed read-only Kalshi headline monthly CPI and BLS SA CPI-U adapters, with
  exact numeric lexemes, bounded requests/pagination, no credentials or redirects,
  explicit unavailable capabilities and no automatic retries.
- [x] Immutable operator-scoped evidence/forecasts/side evaluations, point-in-time
  availability at retrieval, UTC microsecond cutoffs and idempotent atomic results.
- [x] Versioned independent descriptive baseline with samples, abstention, unknown
  effective sample size and conservative `[0,1]` uncertainty. Missing costs yield
  unavailable EV, never zero fees or a paper-entry signal.
- [x] Exact-decimal hypothetical binary economics and explorer provenance/benchmarks.
- [x] Dot provider review, independent local public connectivity checks, fake-HTTP
  failure tests and PostgreSQL concurrent deduplication/immutability checks.
- [ ] Execution-grade data gates: exact per-market rule/version binding, release
  vintage evidence, quote/depth timestamps, versioned verified costs and calibration.
- [x] Phase C fixture-only accounting: see the newer checkpoint above; real-data gates remain closed.

[Behavior, file responsibilities, sources, commands and remaining limits](PREDICTION-MARKETS-PHASE-B.md).
Source extends the preserved uncommitted Phase A increment. Migration `000044` adds
`pm_evidence`, `pm_forecasts`, `pm_evaluations` using the existing schema/history
trigger; no backfill, operator migration, deployment, scheduler, policy, credential,
capital allocation or write-flag change. Both prediction flags remain false. The
existing engine and broker boundaries are unchanged; no second engine, paid AI or
order path. The CPI fixture now explicitly uses the monthly baseline profile.

Actual application read-only check at **13:23:37 Central, December 6**: 20 validated
Kalshi CPI markets and 33 usable BLS index observations; missing `2025-10` preserved.
No runtime database write. Quote source time remains unknown. BLS values are current
vintage, not first-release history. Dot independently reviewed official sources;
its inability to verify live JSON is distinguished from local successful checks.

Final commands/results:

- `vendor/bin/phpunit -c phpunit.pgsql.xml tests/Feature/PredictionMarkets tests/Integration/PredictionMarketFoundationTest.php tests/Integration/SchemaPlacementTest.php`:
  **69 tests / 319 assertions passed**, including three concurrent research workers,
  deduplication, all seven tables' immutable triggers and schema placement.
- `vendor/bin/phpunit tests/Feature/PredictionMarkets`: **66 / 247 passed**.
- `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`: **1,007 tests / 6,899
  assertions, one existing failure, one skip**. The failure remains
  `ConsoleInterfaceTest::test_populated_pages_protect_every_form_and_expose_only_reviewed_actions`,
  whose existing action allowlist omits `mcp.live.decision`; reproduced against the
  original shared UI/routes during Phase A. No allowlist/form was altered here.
  Final focused tests include the subsequent raw-provenance/time-zone refinements.
- `composer validate --no-check-publish`, `composer check-platform-reqs`, `npm run
  build`, targeted Pint and `git diff --check`: passed.

Migrations/tests ran only on the guarded `mcp_trading_test` / `mcp_trading` target.
No historical forecast quality, P&L, calibrated odds or trade readiness is claimed.
First-release parsing, real fee application, executable-depth/settlement acceptance,
full synthetic accounting demo, visual browser review and deployment remain unverified.
Next milestone is Phase C's isolated simulation foundation; data gates stay closed.

## Prediction markets — Phase A foundation (December 6, 2026)

- [x] Review supplied specification against current code, lockfiles and repository invariants.
- [x] Default-off operator-scoped synthetic research ingestion, immutable PostgreSQL history,
  bounded/atomic pagination, validated contract rules/decimals/times, sanitized run outcomes,
  authenticated market explorer, and exclusion of shared live-account controls.
- [x] Focused failure, concurrency, schema, rollback-refusal and redeployment checks.
- [x] Phase B research path: see the newer checkpoint above; execution-grade gates remain open.
- [x] Phase C fixture-only ledger/fills/settlement; see the newer checkpoint.
- [ ] Phases D–E: historical evaluation and research review.

Source reviewed: clean `f67d68a` checkout; supplied specification retained unchanged at
`PREDICTION_MARKET_ENGINE.md`. This source increment adds migration `000043` with four
foundation tables; no backfill, runtime DDL, deployment, scheduler/flag change, cash allocation,
broker mutation or external provider call. Both new feature flags remain false. No new
package, second strategy engine or paid AI path. [Review, file map, operation and limits](PREDICTION-MARKETS.md).

Commands actually run: `composer validate --no-check-publish`, `composer check-platform-reqs`,
`npm run build`, `vendor/bin/pint --dirty --test`, `git diff --check` passed. Final SQLite
`vendor/bin/phpunit tests/Feature/PredictionMarkets/FoundationTest.php`: **34 tests / 122 assertions**.
Final guarded PostgreSQL `vendor/bin/phpunit -c phpunit.pgsql.xml tests/Integration/SchemaPlacementTest.php tests/Feature/PredictionMarkets tests/Integration/PredictionMarketFoundationTest.php`:
**37 tests / 182 assertions**, including three concurrent fixture workers and update/delete
trigger enforcement. Migrations ran only on `mcp_trading_test` / `mcp_trading`.

Broad regression `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error` completed
**974 tests / 6,757 assertions, 1 existing failure, 1 skip**. Failure:
`ConsoleInterfaceTest::test_populated_pages_protect_every_form_and_expose_only_reviewed_actions`
omits `mcp.live.decision` from its allowlist although the existing Control Center renders that
form. Reproduced separately with HEAD routes and shared layout temporarily restored
(**1 test / 81 assertions, same failure**); those files were restored afterward. No existing
allowlist or form changed to conceal it. The final focused run covers the additional research
live-control isolation regression added after broad test enumeration. Initial migration-reset
errors were corrected with `CREATE OR REPLACE FUNCTION`; schema rebuild/redeployment now pass.

Not verified: real providers, forecast/economic quality, paper accounting/fills/settlements,
full synthetic end-to-end acceptance, browser visual review or runtime deployment. Phase A
is the completed milestone; the whole engine remains unfinished. Rollback disables the
feature and retains immutable tables; migration down deliberately refuses destruction.
Next milestone: Phase B, using one documented provider and one authoritative evidence category.

## Session workflow

M5 development resumed, October 21, 2026: verified runtime `3f60571` already contains the experiment UI and two completed queued CRM/MSFT comparisons (all variants have zero closed trades; no new experiment started). Added source-only `stored_cadence_v2`: explicit session phase/as-of, completed-window denominators, exact-close/future-local-record exclusion, distinct symbol counts, timestamp diagnostics and observed usable-quote cadence. Shared `StoredStrategyQuote` keeps reporting and signals on the same scoped/provenance/completeness/decimal/freshness checks; no policy or execution change. Composer validation and installed-version inspection passed; focused SQLite **21 / 85**, full guarded PostgreSQL **616 / 4,512**, then final PostgreSQL report checks **7 / 31** after the elapsed-cycle field, plus Pint/diff checks passed. A separate diagnostic read-only PostgreSQL transaction measured the new report without deploying: at 11:19 Central, 1,024 observations / 32 symbols, 31/33 completed windows (93.9%), 1,005 quote-admissible observations at recording. This is partial session evidence, not full-day acceptance or trade readiness. No migrations/backfill, frontend change/build, runtime configuration/deployment, forward-ledger write or broker/model request. Earlier PHP/Herd work preserved. [Evidence, real report and next steps](M5-COLLECTION-READINESS-EVIDENCE.md). Next: reviewed reporting deployment, completed-session measurement and controlled forward-paper prerequisites; parameter controls and broader point-in-time evaluation remain open. M5 partial; M6 unstarted.

Herd runtime consolidation, October 21, 2026 (verified): with owner approval, the investing app’s FPM, scheduler and four workers now use vendor-maintained **Herd PHP 8.5.12**, retaining their existing macOS LaunchAgents and dedicated FPM socket/pool. `php/current` now points to `php/herd-8.5`; small CLI/FPM adapters execute Herd’s pinned `php85` / `php85-fpm` with a separate application ini/scan directory. The patched source build is retained inactive for recovery. Runtime release remains `3f60571`; application `.env`, FPM pool and execution flags were compared and unchanged. Scheduled launches were disabled for draining without killing current work, workers paused/drained, then all six PHP services reloaded with bounded bootstrap retries and scheduling re-enabled. Composer validation/development and runtime platform checks passed. Herd PostgreSQL PHPUnit passed **610 tests / 4,493 assertions**, with the real Herd FPM cold-start/authentication-failure/recovery test enabled through new `MCP_TEST_PHP_FPM_BIN` support (explicit invalid overrides fail, and CLI/FPM versions must match). Live FastCGI verification confirmed Herd’s `php85-fpm`, PHP 8.5.12 and the separate app ini; executable inspection confirmed all four workers use Herd’s `php85`. A graceful research-worker termination recovered automatically under launchd. Investing `/ready` and `/login`, plus Herd development `/login`, returned HTTP 200; doctor confirmed `postgres` / `mcp_trading`. Targeted Pint and diff checks passed. No migrations, backfills, frontend changes, application release, trading activation or brokerage mutation. Evidence/backups are private under `runtime/php-herd-2026-10-21`. [Current operation and update procedure](MAC-SETUP-AND-OPERATIONS.md#herd-managed-investing-runtime). M5 remains partial; M6 unstarted.

Herd development restoration, October 21, 2026 (verified): at the owner’s request, selected patched Herd PHP 8.5.12, started its PHP pool, and linked this checkout as `http://laravel-crypto-trading.test`, isolated to PHP 8.5. Herd updated the development `.env` APP_URL to that address. Doctor confirms the separate `mcp_trading_development` / `mcp_trading` database; Composer validation/platform requirements pass. The initial development login returned HTTP 502 because root Homebrew Nginx/DNS services owned the shared ports. The owner stopped those services; Herd’s Nginx/DNS were then started successfully. `herd status` reports Nginx, DNSMasq and FPM-8.5 active with a healthy socket; development `/login` now returns HTTP 200. The investing runtime remains on its separate patched source build and `/ready` is HTTP 200. No production PHP switch, migrations, frontend changes, trading activation or full test rerun. M5 remains partial.

Herd follow-up, October 21, 2026: the vendor update became available after the source-runtime installation. `herd php:update 8.5 --no-interaction` completed; direct CLI and FPM binary checks now show **8.5.12**, and bare terminal `php` also resolves to that patched Herd version. The newly installed 8.6 option is **8.6.0RC3**, a testing release, and was not selected for the investing app. The updater started Herd pools, so `herd stop php` was reapplied to preserve the owner’s stop request. The investing app remains on its separate 8.5.12 build and `/ready` returned HTTP 200. No application code, settings, migrations or brokerage changes; no full test rerun for this separate vendor update. M5 remains partial.

Security maintenance, October 21, 2026: **the investing application now runs PHP 8.5.12**, built from the owner's downloaded PHP.org release after verifying SHA-256 `81a0f450349e84b08eb43faa85f8a4c835684f3cc1c50471775d1317a046c525` against official release metadata. At source-build time, Homebrew still offered 8.5.11 and Herd 8.5.10; both vendor installations were left unchanged at that point (see the later Herd follow-up above). The separate build lives at `~/Services/investing-ops/php/8.5.12`, selected through `php/current`. All loaded PHP extensions match the former Homebrew runtime. Composer validation/platform checks passed; PostgreSQL PHPUnit passed **610 tests / 4,492 assertions** on isolated `mcp_trading_test`, including the matching FPM cold-start/recovery test; focused upstream OOM/request-parsing/session-upload tests passed **21/21**. The first link attempt selected older macOS LDAP/tidy libraries; explicit Homebrew library paths corrected it. Six PHP LaunchAgents now select the patched runtime (FPM, scheduler and four workers); dispatches were stopped and workers paused/drained before switching. An initial immediate FPM bootstrap hit launchd's unload race; retry succeeded, and subsequent bootstrap operations used bounded retries. A private socket probe verified live FPM **8.5.12** and its separate ini; `/ready` returned HTTP 200 and doctor confirmed `postgres` / `mcp_trading`. Execution/AI/legacy flags were compared before/after and unchanged. Herd PHP was stopped with owner approval; the owner stopped the separate root Homebrew PHP service, and process inspection showed only the patched investing FPM master. No application release, migrations, backfills, frontend changes or brokerage mutations. Deployment scripts now prefer a configured `php/current` runtime; those script edits remain source-only until deployed. Logs, official metadata, build scripts and prior plists/configuration are private under `runtime/php-security-2026-10-21`. [Commands, limitations and vendor transition](MAC-SETUP-AND-OPERATIONS.md#october-21-php-security-runtime). M5 remains partial; M6 unstarted.

1. Open the repository root in VS Code. Read `AGENTS.md` and the target milestone.
2. Inspect the working tree and existing implementations. Report conflicts before overwriting anything.
3. Make a small coherent change; update migrations, tests, and docs together.
4. Run targeted tests, then the broader relevant suite once. Use an isolated PostgreSQL test database for database/concurrency behavior.
5. Record the outcome, commands, limitations, and next step under the milestone. Commit only when requested or consistent with the user's established workflow.

Suggested first prompt:

> Read AGENTS.md and docs/mcp-trading/README.md. Implement milestone M0 from DEVELOPMENT-CHECKLIST.md. Inspect the local environment and existing code first. Preserve unrelated changes. Use the existing mcp_trading PostgreSQL schema after verifying its containing database and ownership. Do not enable scheduler jobs or brokerage writes. Complete independent work when a credential is missing, and report the precise remaining setup requirement. Run the applicable tests and update this checklist with evidence.

Suggested continuation prompt:

> Read AGENTS.md and the current milestone evidence in docs/mcp-trading/DEVELOPMENT-CHECKLIST.md. Implement the next unfinished milestone only, following IMPLEMENTATION-PLAN.md. Reuse existing services where their behavior fits, add meaningful failure-path tests, and document what remains unverified. No real brokerage mutations or live-mode activation are authorized by this development request.

## M0 — Safe local foundation

- [x] Inventory PHP/Composer/PostgreSQL/Nginx/PHP-FPM/Node versions and paths; check lockfile compatibility. Keep Python optional.
- [x] Establish existing test baseline without external broker/AI calls. Document failures before changing behavior.
- [x] Add configurable PostgreSQL `DB_SCHEMA`; use it in `search_path`. Verify `current_database()`, `current_schema()`, and actual migration table placement.
- [x] Create an isolated test database configuration. Add a guard that refuses destructive test setup when database matches runtime or lacks the designated test identity.
- [x] Gate existing crypto schedule dispatch independently. Default new integrations and brokerage writes off.
- [x] Secure all existing broker/decision routes, including reads. Add authenticated server-derived approver identity and authorization enforcement. Use local session authentication and CSRF-protected browser mutation routes.
- [x] Introduce decimal value handling for the new financial domain and prevent float coercion at integration boundaries.
- [x] Add structured logging/redaction and a minimal readiness endpoint; do not expose secrets in health checks.

Acceptance: migration runs in `mcp_trading` in a dedicated fixture database; nothing lands in `public`; unauthorized users cannot read financial data or approve decisions; forged `actor` input cannot impersonate an approver; a fresh scheduler setup does not dispatch legacy trading jobs. Existing tests pass or pre-existing failures are precisely documented.

Evidence: implemented and verified October 16, 2026; see [M0 foundation evidence](M0-FOUNDATION-EVIDENCE.md) for environment paths, initial failures, behavior, database identity/ownership, commands, migration impact and limitations. Final PostgreSQL suite: **31 tests / 185 assertions passed**; SQLite suite: **29 passed / 172 assertions, 2 PostgreSQL-only skips**. Composer validation/platform checks and frontend build passed. Runtime `postgres` / `mcp-trading` / owner `admin` was verified read-only through Laravel; migrations ran only in `mcp_trading_test`, with zero tables in `public`. No schedules or brokerage writes were enabled.

Follow-up verification October 16, 2026: private `.env` now exists; all five runtime migrations are applied in `postgres` / `mcp-trading` as schema owner `admin`, and `mcp:doctor` succeeds. No scheduler jobs are registered; legacy schedules, monitoring and brokerage writes remain disabled. Subsequent setup verification confirmed a valid application key (encryption round trip passed) and one provisioned user matching the operator allowlist. M1 local prerequisites are complete; application-owned OAuth and eligible account binding remain M1 acceptance work. No unattended deployment was performed. Existing dependency audits report 43 Composer advisories across 12 packages and 12 npm vulnerabilities; remediation is a separate reviewed change before unattended deployment. Next product milestone: M1.

Schema reference update, October 16, 2026: the current target is `mcp_trading`. Runtime catalog inspection found `postgres` / `mcp_trading`, owned by `admin`, with 34 tables and no `mcp-trading` schema. Configuration (including private `.env`), readiness checks, PostgreSQL placement assertions and setup instructions now use the underscore name. Historical evidence below and in milestone evidence files retains the schema names observed at the time. Verification: `composer validate --no-check-publish` passed; SQLite PHPUnit passed (67 passed, 363 assertions, 3 PostgreSQL-only skips); PostgreSQL PHPUnit passed (70 tests, 387 assertions); targeted Pint and `git diff --check` passed. `php artisan mcp:doctor` confirmed `postgres` / `mcp_trading`, owner `admin`, with migrations present. Only the isolated `mcp_trading_test` fixture schema was renamed from `"mcp-trading"` to `"mcp_trading"` before testing. No runtime DDL, application migration or backfill was needed; runtime already used the underscore schema. No frontend assets changed. Next product milestone remains **M2**.

## M1 — Read-only Robinhood MCP integration

- [x] Implement broker interfaces/DTOs, fake gateway, error taxonomy, and capability manifest.
- [x] Conduct bounded PHP SDK feasibility spike. If unsuitable, document the failure and implement the narrow Python bridge described in the plan; pin dependencies and add contract tests.
- [x] Implement supported OAuth discovery, authorization callback, secure token storage, serialized renewal, reconnect UX, and revoked-token handling.
- [x] Bind the connection to the operator-selected eligible account; preserve separate advisory account roles.
- [x] Implement complete reads for portfolio, positions, orders, instruments, and quotes; paginate until complete with bounded resource limits that report incomplete rather than silently truncate.
- [x] Store sanitized captured response fixtures only with private identifiers removed.
- [x] Add explicit capability handling for cash flows, holidays, approvals, and unsupported fields; no invented endpoint paths.

Acceptance: user completes the real OAuth consent flow; app retrieves the intended account using its own authorization, renews or reconnects as supported, survives a restart, and reports complete results. Automated tests cover partial pagination, 401/403/429, schema changes, timeouts, and account mismatch. No write tool is available to monitoring jobs.

Evidence: **completed October 16, 2026** for the selected existing account and explicit equity read coverage. See [final M1 evidence](M1-INTEGRATION-EVIDENCE.md) and [PHP SDK decision](M1-PHP-SDK-SPIKE.md). App-owned OAuth negotiated MCP 2025-11-25 and discovered 83 tool schemas. After the proposed Electron onboarding failed, the operator explicitly selected the existing active agentic-enabled account; it was revalidated and bound locally for monitoring. No creation retry or silent account substitution occurred.

Six reviewed read-tool mappings are pinned. Fresh-process reads returned complete portfolio (1), equity positions (2), equity orders (3), exact symbol lookup (1), and quotes (1). Source time is preserved when supplied; missing portfolio/position/order source times remain unknown. Equity coverage is labeled; other asset classes and optional flow/calendar capabilities are not falsely claimed. Real OAuth renewal rotated the refresh token, and another process read successfully with the saved credentials/binding. Sanitized real contract fixtures replace private IDs, amounts, symbols and guidance.

Final verification: PostgreSQL **70 tests / 387 assertions passed**; SQLite **67 passed / 363 assertions, 3 PostgreSQL-only skips**; Composer validation/platform checks, frontend build, formatting and diff checks passed. Two PostgreSQL workers refresh once and restart persistence is tested with fakes. The three-table additive M1 migration is applied in runtime `postgres` / `mcp-trading` as batch 2; there were no further migrations/backfills. Manual integration is enabled on `127.0.0.1:8080`; monitoring, legacy schedules, legacy trading and brokerage writes remain **off**, with no scheduler jobs registered. No brokerage mutation occurred. Existing dependency advisories remain a pre-deployment remediation item. Next milestone: **M2**; not started.

## M2 — Durable monitoring and risk observations

- [x] Add run records, staged/complete snapshots, thesis versions, sleeve attribution, policy versions, incidents, and outbox records.
- [x] Implement idempotent snapshot publication and conservative position reconciliation.
- [x] Implement account/sleeve exposure, pending commitments, data freshness, market sessions, typed invalidations, and pause reasons.
- [x] Add precise flow accounting and performance availability flags; do not infer missing historical baselines.
- [x] Add deduplicated schedules and monitoring/reconciliation queue separation.
- [x] Implement the six dashboard views progressively, beginning with Overview/Holdings/System Health.
- [x] Add archive import preview/report, source hashes, duplicate handling, and quarantine for malformed rows. Commit import only through an explicit operator action.

Acceptance: incomplete sync cannot erase holdings; repeated jobs do not duplicate snapshots; `undefined`/empty run IDs are rejected; a completed-close rule cannot fire from an intraday price; deposits are not gains; unknown flows make return-dependent risk gates unavailable; source/retrieval timestamps and stale status appear in the UI.

Evidence: implemented October 16, 2026; see [M2 monitoring evidence](M2-MONITORING-EVIDENCE.md) for behavior, exact commands, failures/limitations and migration impact. PostgreSQL **93 tests / 562 assertions passed**; SQLite **89 passed / 515 assertions, 4 PostgreSQL-only skips**. Composer validation, frontend build, targeted Pint and diff checks passed. Tests prove competing workers/restart idempotency, stale-worker fencing, complete-only holdings publication, valid UUIDs, completed-close separation, deposit-neutral unitization, unknown-flow availability, source/retrieval freshness UI, scoped access, provider cooldown and archive quarantine/deduplication.

The twelve-table additive migration is applied as batch 3 in verified `postgres` / `mcp_trading`, owner `admin`; no existing records were backfilled/deleted. Manual broker sync published 2 holdings and 3 equity orders. Actual missing source times, stale quote coverage, unsupported flow/calendar history and unknown sleeve mappings remain visible unknowns. All six secured dashboard routes exist; Research is explicitly reserved for M3. Archive commits store historical evidence only and require an explicit operator command; no real archive was supplied/imported. No unattended monitoring, scheduler activation, external notification delivery or brokerage mutation occurred. Monitoring, legacy schedules, legacy trading and brokerage writes remain disabled. Next milestone: **M3**.

## M3 — Research and decision support

- [x] Add market/news adapter with documented vendor coverage and timestamp quality. (Broker quotes/exact lookup plus untrusted operator evidence; no news vendor selected or authorized.)
- [x] Implement material-event deduplication, research cache expiry, and per-thesis research serialization.
- [x] Add API-backed research with strict response schema, trusted source-reference mapping, prompt versions, usage and cost records. (Verified with fake HTTP; a live provider call is blocked on the owner's model, credential and reviewed pricing.)
- [x] Add atomic budget reservation/reconciliation; include fixed costs and pending calls.
- [x] Build Research/Watchlist and thesis-review UI; proposals stay non-executable in this milestone.
- [x] Add daily and weekly summaries with clearly labeled benchmark and performance limitations.

Acceptance: unchanged events do not repeatedly call AI; malformed output/refusal produces a visible failure; injected article instructions cannot invoke tools/change policy; budget exhaustion stops optional calls but monitoring continues; research claims link to supplied evidence; old quotes cannot be presented as current.

Evidence: implemented October 16, 2026. See [M3 research evidence](M3-RESEARCH-EVIDENCE.md) for behavior, exact commands, failures and limitations, and migration impact.
- **Tests:** SQLite **152 passed / 843 assertions, 6 PostgreSQL-only skips**; PostgreSQL **152 / 912 assertions passed** (run twice). Composer validation, frontend build, Pint on changed files and diff checks passed.
- **Coverage:** all six acceptance criteria use a fake model and fake HTTP. Also tested: per-subject serialization; crashed-worker sweeping after rebinding; lapsed leases; deferral on a temporary disconnect; correct thesis targeting; stale, superseded and repeat adoption refused; typed provider failures with unbilled settlement; summaries for closed periods only; CSRF, operator gate and cross-account isolation.
- **PostgreSQL multi-process:** one model call per subject, and reservations never exceed the envelope.
- **Independent review:** found no overspend, double release or authorization flaw; its confirmed defects were fixed and regression-tested.
- **Runtime:** `000007` was found already applied as batch 4 in verified `postgres` / `mcp_trading`. It was not applied by this session's commands; the operator should confirm. This session applied additive `000008` as batch 5. Research tables are empty, existing rows are unchanged and no schedules are registered.
- **Not done:** no AI call, vendor subscription, runtime broker read or brokerage mutation occurred. Research, monitoring, legacy schedules and brokerage writes remain disabled. Live model compatibility, a news/market vendor and M4 incident re-notification remain open.

Next milestone: **M4**.

## Pre-M4 dependency remediation

Completed October 16, 2026 as a separate change on top of commit `deff98e`; only `composer.lock` and `package-lock.json` changed.
- **Before:** 43 Composer advisories across 12 packages and 12 npm vulnerabilities (1 low, 1 moderate, 8 high, 2 critical), the same as the M0 inventory.
- **Composer:** targeted `composer update` of the affected packages with their dependencies. Laravel moved 12.56.0 → 12.70.0, Guzzle 7.10.0 → 7.15.5, PSR-7 2.9.0 → 2.13.1, CommonMark 2.8.2 → 2.10.3 and Flysystem 3.33.0 → 3.36.0, with Symfony components on 7.4.x patches. Six Symfony components that dependency resolution would have moved to 8.1.x were held at `^7.4` with temporary `--with` constraints, because the advisories are fixed in 7.4. No major-version change; `composer.json` is unchanged.
- **npm:** `npm audit fix` without `--force`, all within existing ranges; `package.json` is unchanged. Vite is now 7.3.7. `@coinbase/cdp-sdk` (1.59.0) is unused by the frontend and is documented as optional legacy Node tooling; removing it is a possible follow-up.
- **After:** `composer audit` and `npm audit` report no vulnerabilities. `composer validate` and `composer check-platform-reqs` pass. SQLite PHPUnit: 152 passed / 843 assertions, 6 PostgreSQL-only skips. PostgreSQL PHPUnit: 152 / 912. `npm run build` passes, and the running local app's `/ready` returned 200.

## Operator console interface (off-milestone UI change)

Implemented October 17, 2026 at the owner's request; not an M4 acceptance item and not yet deployed. The existing secured routes (`/mcp/dashboard/{page}`, `/mcp/robinhood`, `/login`) were redesigned into one console: sidebar navigation, a header showing configured execution/monitoring state and the bound account (last four characters only), a global read-only **Sync account** control, dark/light themes, and a narrow-screen layout. No route, controller action, permission, policy, schedule or migration was added; every existing form, CSRF token, safety statement and unknown/stale label is retained.
- **Display:** money is rounded to cents with exact decimal arithmetic (`DisplayFormat`), and the exact broker string stays in the hover title; quantities only lose trailing zeros. Timestamps render in America/Chicago with the exact source instant in `datetime`/`title`; relative ages are client-side hints. Missing values remain `Unknown`.
- **Controls:** operating switches (`MCP_MONITORING_ENABLED`, `BROKERAGE_WRITES_ENABLED`, etc.) are shown read-only on System Health and are deliberately not browser-editable. Manual broker read checks render JSON inline (progressive enhancement; links still work without JavaScript).
- **Operator actions (follow-up, same day):** System Health has authenticated, CSRF-protected, throttled buttons that run the same code as `mcp:health --no-ping`, `mcp:notify --test` (without escalation), `mcp:summary --kind=daily|weekly --account=<own>` and `mcp:doctor`. Each takes a per-action cache lock, logs `operator_action` with the session actor and shows its result on the page. None calls the broker or an AI model or changes policy, mode, schedules or credentials. `mcp:backup`, `mcp:restore-drill` and `mcp:import` stay terminal-only (long-running, elevated privileges or local file input). `OperatorActionsTest` covers operator/CSRF enforcement, no heartbeat ping, provider-acknowledged versus unacknowledged test alerts, refusal without a destination, own-account summary scoping and idempotency, redacted database failure and lock refusal.
- **Assets:** plain CSS/JS in `resources/css/console.css` and `resources/js/console.js` through Vite; no external fonts, CDNs or network assets. Tests call `withoutVite()` so they no longer depend on a local build; the deploy script already builds assets.
- **Tests (initial console):** new `ConsoleInterfaceTest` (every page renders unbound; every POST form carries CSRF; form actions limited to an allowlist of reviewed routes; header follows configuration) and `DisplayFormatTest`. A deliberate removal of one `@csrf` was caught. SQLite PHPUnit **180 passed / 1226 assertions, 13 PostgreSQL-only skips**; PostgreSQL PHPUnit **197 tests / 1332 assertions, 1 skip** (the uncommitted `FpmPostgresStartupTest`: matching PHP-FPM unavailable in that shell). `npm run build`, Composer validation, Pint on changed PHP and diff checks passed. Visual review used synthetic data in an isolated scratch SQLite database, never the runtime database.
- **Tests (with operator actions):** SQLite PHPUnit **187 passed, 13 PostgreSQL-only skips** on repeat runs; PostgreSQL PHPUnit **204 tests / 1397 assertions, 1 skip** (FPM test, as above). One SQLite run hit the pre-existing intermittent `BackupCipherTest::test_round_trip_at_chunk_boundaries` failure, also seen before any console change: for empty plaintext it asserts random ciphertext lacks the byte `x`, which fails by chance. Test defect only; not changed here.
- **Deployed October 17, 2026, 15:26 CDT** (Saturday; no trading session) at the owner's request: `deploy.sh d11fc1c` with no pending migrations. Afterwards `/ready` returned 200, `/login` served the new console and its stylesheet (200), unauthenticated dashboard requests redirected to `/login`, a POST without CSRF returned 419, and all five `mcp/operations` routes were registered. PHP-FPM and the monitoring, reconciliation and research workers restarted with new PIDs. FPM logged a clean start; error logs had no new entries. The scheduler ticked, the heartbeat was acknowledged, and health was `ok`. No migration, configuration or credential change and no brokerage mutation. Signed-in browser use of the deployed actions remains for the owner to confirm.
- **Not verified:** real-browser checks beyond headless Chrome at 500/1440 px were not performed.
- **Observed, not changed:** `MarketCalendar::store` persists `opens_at`/`closes_at` without normalizing non-UTC offsets, so a `-04:00` input is stored as if UTC. The reviewed manifest uses `Z` times and is unaffected; use UTC times for the pre-October 26 refresh or fix this separately.

## M4 — Unattended operations and Release 1

**Closed by owner acceptance with a waiver, October 18, 2026.** The owner explicitly waived the seven-session waiting requirement and directed continued M5 work. Existing drill evidence is retained; **zero of seven proving sessions were completed or reviewed**. This is acceptance of that unverified operational period, not a passed endurance test, investment-performance evidence or authorization for brokerage writes. Historical progress entries below describe earlier checkpoints.

- [x] Configure Nginx/PHP-FPM and supervised workers/scheduler with verified absolute paths. (Six user LaunchAgents installed October 17; restricted runtime database login applied and verified.)
- [x] Add process health, data-age, queue-age, dead-letter, and disk-space checks.
- [x] Configure one external alert destination and independent heartbeat monitoring; verify delivery. (ntfy phone receipt owner-confirmed; actual scheduler outage produced Healthchecks Down email in the owner's inbox October 17. Scheduler and recurring heartbeat recovered; see the acceptance log.)
- [x] Implement daily digest and incident deduplication/acknowledgement/escalation.
- [x] Automate encrypted backups with retention; perform an isolated restore drill. (Daily backup/monthly drill schedules registered; deployed launchd backup and 54-table restore passed. Owner-returned iPhone download and manifest matched the original hash; direct isolated restore passed 54 tables / 105 rows October 17. Owner confirmed the corrected production APP_KEY and separate backup key are accessible from their phone.)
- [x] Test logout/restart/sleep/network outage behavior on the actual MacBook. Record limitations and recovery steps. (October 17: actual logout, short sleep/wake and network recovery passed; first reboot exposed an FPM crash, and a second actual reboot with the scoped fix passed. Login/unlock remains required; see acceptance log.)
- [x] Record the owner's October 18 waiver of the seven-session monitoring requirement. **Waived, not tested: 0/7 completed.** Retain existing alerts, recovery and backup checks and ongoing operational monitoring.

Acceptance: restarting a worker cannot duplicate a business event; scheduler downtime is visible; external monitoring notices a stopped Mac; no secrets appear in logs; restore produces a usable monitoring instance with execution disabled; no brokerage mutation occurred during the proving period.

Current acceptance drill status is maintained in [M4 acceptance log](M4-ACCEPTANCE-LOG.md). October 17: corrected Healthchecks' actual default schedule from 1 day/1 hour grace to 1 minute/10 minutes, verified real missing-ping Down delivery to the owner's Gmail inbox, then restored the scheduler and verified heartbeat acknowledgement and local incident resolution. The temporary recovery guard was removed. Other actual Mac and remote-cloud recovery checks remain open. Seven explicitly reviewed NYSE sessions were loaded with real source provenance; their freshness expires October 24 and must be reverified before October 26. No indefinite calendar or completed seven-session window is claimed.

Owner-assisted follow-up: network recovery verified after the owner reported reconnection. A real unreachable heartbeat at 13:09:56 CDT was followed by scheduled acknowledgement at 13:10:58; HTTP readiness/connectivity, six services and all health checks passed. Fresh read-only reconciliation and same-key replay retained one run/snapshot with zero failed jobs. The owner confirmed iPhone backup/manifest download access; remote restore awaits receipt of those downloaded files. Sleep/wake, logout/login and reboot remain pending, so the combined Mac-recovery checkbox remains open.

Sleep/wake follow-up: macOS power logs confirmed sleep at 13:12:24 and wake at 13:12:44 CDT; post-wake scheduled heartbeat acknowledged at 13:13:17. Six services, web/database health and a fresh scoped read passed; replay retained one run/snapshot, zero failed jobs and disabled writes. Network and this sleep/wake cycle are verified. Logout/login and reboot remain pending, so the combined checkbox remains open. See the acceptance log's resume checkpoint before the owner performs logout.

Reported-login check at 13:17 CDT: services, database/web health and fresh scheduled heartbeat passed without any recovery action. However, supervisor PIDs and the console session (still recorded from October 16) were unchanged. Clarification of lock/unlock versus confirmed Log Out was requested; full logout/login and reboot are not marked passed. Composer validation and diff checks passed; no application code or database migration changed.

Owner clarification: that action was screen lock/unlock. Healthy continuity is verified, but full logout/login remains unperformed. Next is an explicit Apple menu → Log Out confirmation followed by login and service verification; reboot follows separately. M4 remains open.

Confirmed logout/login follow-up: a new console session began October 17 at 13:23 CDT, ending the prior session. All six application services and PostgreSQL restarted automatically with new PIDs; database start was 13:23:49, probes processed 13:24:38–40 and scheduled heartbeat acknowledged 13:24:50. Restricted database identity, fresh broker read and stable-key replay passed with one run/snapshot and zero failed jobs. Initial five-second web readiness request timed out; subsequent requests recovered without intervention (3.003 seconds server time, then about 0.24/0.04 seconds). This startup observation is retained for the reboot check, not claimed fixed. No schema/code/policy change; Composer and diff checks passed. Logout/login automatic recovery is verified. Reboot, remote-copy restore and the seven-session proving period remain pending; M4 stays open.

Actual reboot follow-up: boot identity changed to October 17 at 13:29:14 CDT; services/PostgreSQL restarted automatically, but cold web requests failed HTTP 502 with PHP-FPM SIGSEGV. Crash reports identify libpq's macOS Kerberos lookup after fork. Applied `env[PGGSSENCMODE] = disable` only to the app FPM pool and retained it in the source template. Three fresh master starts / 24 readiness requests passed (maximum 0.412 seconds, no new SIGSEGV); fresh scoped read/replay retained one run/snapshot and zero failed jobs. Native cold-start/recycling/failure-recovery regression and full PostgreSQL suite passed: **186 tests / 1362 assertions**; Composer/Pint/syntax/diff checks passed. No migration, credential/TLS change or brokerage mutation. **Actual reboot with the fix still needs rechecking**, so the combined Mac-recovery checkbox stays open. Remote-copy restore/key recovery and seven trading sessions remain outstanding. Details: [acceptance log](M4-ACCEPTANCE-LOG.md#actual-reboot-exposed-a-web-worker-defect-scoped-fix-installed). M4 remains active; M5 unstarted.

Second actual reboot follow-up: boot identity changed to **13:58:38 CDT**. Without manual repair/restart, all six application services and PostgreSQL recovered. Cold HTTP readiness passed in **1.716498 seconds**, five later requests passed in **0.014–0.068 seconds**, and no new FPM SIGSEGV appeared. Automatic scheduler/heartbeat at **13:59:57 / 14:00:00**, fresh correlated worker probes at **14:02:10–12**, and a fresh scoped read/replay passed (one run/snapshot, zero failed jobs, restricted database login). The Mac-recovery checkbox is now complete for the observed setup; pre-login/overnight operation is not established. Native FPM regression rerun: **1 test / 211 assertions**; Composer/diff checks passed. Existing full-suite result remains **186 / 1362**, not rerun for this documentation-only follow-up. No production code/configuration, schema, credential or policy changed. M4 still needs returned remote-backup bytes for hash/isolated restore, independently recoverable keys and seven actual trading sessions. [Current reboot evidence](M4-ACCEPTANCE-LOG.md#reboot-with-the-fpm-fix--october-17-2026). M5 remains unstarted.

Downloaded cloud-copy follow-up, **14:04:55 CDT**: the owner returned the iPhone-downloaded backup and manifest to Downloads. Ciphertext matched the manifest and recorded original SHA-256; direct restore of those returned bytes verified **54 tables / 105 rows**, readable encrypted fields and disabled restored execution policy. Scratch database/plaintext cleanup passed; selected runtime business counts were unchanged, and HTTP readiness passed afterward. Composer/diff checks passed; no code/configuration/migration or brokerage mutation. Remote-copy recovery is now verified for this exact pair; it is not a guarantee of future iCloud uploads. [Evidence](M4-ACCEPTANCE-LOG.md#downloaded-cloud-copy-restore-passed--october-17-140455-cdt). **Remaining gates at this checkpoint:** key recovery confirmation and seven consecutive trading sessions; see the subsequent owner confirmation below. Calendar must be reverified before October 26; proving has not started. M5 remains unstarted.

Key-storage follow-up: owner reported completion, but the selected IDE `.env` is the development source. Secret-free local comparison confirms development APP_KEY differs from production; production `.env` matches cached runtime configuration. Asked which source was saved, without requesting the key value. This does not establish that the wrong key was saved. Keep off-Mac key recoverability open pending production-source confirmation; seven-session proving is unstarted. No credential/configuration/code change or brokerage action.

Key-source clarification: owner confirmed the saved APP_KEY was from the development IDE checkout. The precise remaining setup is to replace that saved recovery value with the complete existing production APP_KEY from `~/Services/investing-ops/app/.env` and confirm it is accessible off this Mac, alongside the separately saved backup key. No key generation/rotation or application `.env` edit is needed or authorized by this correction. Off-Mac key recovery remains open; seven-session proving has not started. Documentation/diff checks only; no application or database change.

Key recovery confirmed, October 17: after identifying and locating the separate production `.env`, the owner explicitly confirmed the corrected production APP_KEY and saved `backup.key` are accessible through their password manager from their phone. Record this as **owner-confirmed off-Mac key access**, not an independent inspection/decryption of the vault export. No secret value was requested, logged or changed. **The remaining M4 acceptance check is seven consecutive actual trading sessions of unattended monitoring**; zero completed sessions are claimed. Candidate dates and per-session evidence are in the acceptance log. Reverify the calendar before October 26; a material reliability defect restarts the proving window. M4 stays open and M5 remains unstarted. Documentation-only update; diff check passed, no test rerun or migration needed.

Proving preparation, October 17 at **14:32 CDT**: runtime is healthy with existing read-only schedules, restricted database login and disabled execution/research/legacy trading. Scoped consistent baseline records **14 complete runs / 14 complete snapshots**, zero duplicate keys/snapshots, missing complete snapshots or failed jobs, and no open critical incident. HTTP readiness, scheduled heartbeat and queue observations passed; known source-time/quote/flow/classification limitations remain unknown. Private baseline is `runtime/m4-proving-baseline-20261017T193212Z.json`. Targeted PostgreSQL scheduler/calendar/concurrency/health/probe tests: **5 / 44 assertions**; Composer/diff checks passed. No application/migration/configuration change or new schedule/broker mutation. [Per-session review procedure](M4-ACCEPTANCE-LOG.md#how-to-finish-the-remaining-acceptance-period) now specifies exact slot/snapshot reconciliation, evidence limits, calendar refresh and material-defect reset. **Prepared, 0/7 actual sessions complete**; candidate window October 19–27, 08:30–15:00 Chicago, contingent on verified coverage and actual results. Refresh exchange sources before October 26; no automatic refresh/future assistant review was installed. M4 remains open until seven sessions actually pass; M5 remains unstarted.

Evidence: in progress; see [M4 operations evidence](M4-OPERATIONS-EVIDENCE.md). Resumed the interrupted M4 changes October 16, 2026. The baseline passed; follow-up repairs add uniquely correlated queue probes, serialized/no-overwrite backups, full-schema restore counts and all-credential decryption checks, correct PostgreSQL passfile escaping, and a dirty-checkout deployment guard. Final SQLite: **167 passed / 998 assertions, 8 PostgreSQL-only skips** (175 discovered); PostgreSQL: **175 tests / 1082 assertions passed**. Composer validation, frontend build, changed-file Pint, shell/plist checks and native rendered nginx/PHP-FPM configuration tests passed.

Additive migration `2026_10_16_000009_create_mcp_operations_tables` applied as batch 6 in reverified `postgres` / `mcp_trading`, owner `admin`; no unrelated rows were changed. A private backup key was created once at `~/.config/investing-ops/backup.key`. A real encrypted local backup and isolated restore drill verified all **54 tables**, encrypted OAuth readability and disabled restored policies; the scratch database was dropped. Preserve the backup key and `APP_KEY` separately from the encrypted backups.

The separate runtime checkout/LaunchAgents are **not installed**. Operations, monitoring, research, legacy schedules, legacy trading and brokerage writes remain off; no scheduler tasks are registered. No external messages, broker calls, AI requests or brokerage mutations occurred. Owner alert/heartbeat configuration, an off-Mac backup destination and upload verification, runtime installation, Mac restart/sleep/outage checks and the seven-session proving period remain open. M4 remains the active milestone; M5 is not started. Release 1 date: unset.

Service setup continuation: added and tested an authenticated, CSRF-protected phone-subscription reveal screen; topic/token stay off the normal health page. Final PostgreSQL **177 / 1098 assertions**; SQLite **169 passed / 1014 assertions, 8 PostgreSQL-only skips**. Build/Composer/format/diff checks passed. Healthchecks sign-in is open for owner completion. A proposed private ntfy topic and encrypted iCloud backup copy were blocked before execution by automatic approval review because those specific choices were not authorized; explicit destination/configuration approval is pending. No ntfy configuration or iCloud upload was performed. See the M4 evidence for the exact proposal and review reason.


Heartbeat setup, October 17, 2026: the operator supplied a Healthchecks ping URL. It was saved only in private `.env` as `MCP_HEALTHCHECKS_PING_URL`; an application-owned manual connectivity ping returned **acknowledged**, recorded as `heartbeat` component status with `manual_connectivity_test` provenance. The URL is omitted from tracked evidence/output. Composer validation and targeted Operations/PhoneSetup tests passed (**13 tests / 111 assertions**). No migration, background-service startup, account creation, broker call or brokerage mutation occurred. Operations/monitoring/write flags remain false with zero scheduled tasks: this verifies endpoint acceptance only, not recurring heartbeat or alert delivery. A Down indication can occur once this one-time ping ages out. Prior specific ntfy/iCloud choices remain awaiting approval; this update did not configure or transmit to either.


Approved service choices, October 17, 2026: the owner explicitly approved initializing an ntfy topic without messages and copying encrypted backups into iCloud Drive. A random topic was saved in private `.env`; existing topic values would be preserved. `MCP_BACKUP_OFFSITE_DIR` now points to `~/Library/Mobile Documents/com~apple~CloudDocs/Investing Ops Backups`. A fresh encrypted database backup plus manifest was copied there; SHA-256 and manifest hashes match the local files. The folder contains only encrypted backups/manifests; the backup key and `.env` containing APP_KEY remain outside it. macOS reports both files as iCloud items with no upload error, but does not expose a completed-upload flag: remote durability remains unverified. No ntfy message, scheduler or brokerage mutation occurred; operations/monitoring/writes remain disabled. Composer validation and targeted backup/phone/credential tests passed (**7 tests / 44 assertions**); no migration or frontend change was needed. Next operator step: open System Health, select “Show phone subscription setup,” and subscribe in the ntfy phone app. Delivery testing remains a separate action.


Phone delivery check, October 17: owner reported subscription complete and explicitly approved one test. Exactly one test was sent with the existing ntfy client; the provider acknowledged it and its delivery record was saved. Pending alerts were not dispatched. The owner confirmed the test appeared on their phone. ntfy delivery is verified end to end; schedules and brokerage writes remain disabled.


Background-service activation, October 17, 2026: the operator authorized installation and recurring read-only monitoring/operations. A frozen release `d92f0d6a102e06e06016e58729b2a5aacba9e04e` runs at `~/Services/investing-ops/app`; its private local deployment commit did not change the development branch/index (`deff98e`). Homebrew PHP 8.5.11 and Nginx 1.31.7 serve loopback port 8080. Six `local.investing-ops.*` user LaunchAgents supervise PHP-FPM, Nginx, scheduler and monitoring/reconciliation/research-probe workers. Research execution is disabled; that worker handles liveness probes. Production uses `postgres` / `mcp_trading`, owner/login `admin`, with existing data/key/account binding preserved. Development now uses the new empty `mcp_trading_development` / `mcp_trading` database, its own APP_KEY, disabled external integrations and port 8081; no production user/broker credentials were copied into its database.

Eight expected Laravel tasks are registered. A fresh manual read and a scheduled monitoring run completed. Scheduler ticks, all queue probes, recurring acknowledged heartbeats, `/ready` and all current operational health checks passed. Force-restarting the monitoring worker and replaying a completed key left exactly one run/snapshot. A launchd backup copied encrypted files to the approved iCloud folder; a non-repeating restore agent verified 54 tables, readable encrypted credentials, disabled policy and scratch-database removal. Temporary smoke-test jobs were removed. Current AC power already reports sleep=0; no power settings were changed. Research, legacy schedules, legacy trading and brokerage writes remain off.

Tests after isolation: PostgreSQL **178 tests / 1110 assertions**; SQLite **170 passed / 1026 assertions, 8 PostgreSQL-only skips**. Build, Composer validation, shell/format/diff checks passed. Snapshot regression proves developer changes/index and private environment separation. No runtime migration or strategy/policy activation occurred; only the new development database was initialized.

Database-login hardening, October 17: after automatic approval review initially rejected the unapproved change, the operator explicitly approved [the exact role/grant plan](../../deploy/macos/runtime-role-recovery.sql). It is now applied. Production connects as `mcp_trading_runtime`; schema and all 54 tables remain owned by `admin`, and the development login is unchanged. The runtime has data permissions on all 54 tables and 46 sequences, matching default grants for future objects created by `admin`, no administrative privileges or memberships, and no schema-create permission. Transactional CRUD passed and was rolled back; attempted schema DDL was denied (`42501`). Private runtime credentials/config were updated, workers/FPM reloaded, and `/ready`, all health checks, scheduler ticks, queue probes and recurring heartbeat acknowledgements passed. A new encrypted backup under this login was copied to the approved iCloud folder; isolated restore verified **54 tables / 94 rows**, readable encrypted credentials, disabled policy and scratch-database removal. All ten migrations remain applied; no application migration/backfill ran. Composer validation and targeted PostgreSQL operations/backup tests passed (**26 tests / 196 assertions**). Runtime source remains clean; unrelated development changes are preserved.

Remaining M4 work: external heartbeat outage receipt, user-session/logout/reboot/network recovery, remote iCloud durability and seven trading sessions. The deployed snapshot cannot perform DDL; the development checkout now provides the separate owner migration workflow described below. Calendar coverage remains unknown, so monitoring conservatively uses hourly observations rather than claiming verified session cadence. Research, legacy schedules, legacy trading and brokerage writes remain disabled. M5 remains unstarted.

Separate migration connection follow-up, October 17: added a one-off deployment helper using an operator-owned `0600` credentials file outside the checkout. It pins host/database/schema to verified runtime configuration, requires the actual schema owner distinct from runtime, serializes schema deployments with a PostgreSQL advisory lock and purges owner configuration afterward. `deploy.sh --migrate` now uses that helper and stops on status/migration errors before service reload. Owner credentials never enter runtime `.env` or cached config. See [operator setup](MAC-SETUP-AND-OPERATIONS.md#separate-owner-connection-for-reviewed-migrations) and [test evidence](M4-OPERATIONS-EVIDENCE.md#separate-owner-migration-workflow--october-17-2026). This is prepared source work, not a new runtime release; the exact remaining setup is the private file with the existing `admin` database password, then inclusion in a reviewed deployment. No production schema/role/credential change was performed.

Verification for the migration follow-up: full PostgreSQL **185 tests / 1151 assertions**; targeted PostgreSQL operations/deployment/backup **33 / 237**; SQLite credential/deployment guards **4 / 23**. Composer validation, PHP/shell syntax, targeted formatting and diff checks passed. Tests include DDL failure rollback, owner/runtime separation and configuration cleanup, lock contention/recovery, unsafe credential-file rejection, secret-output suppression and fail-closed deployment. No frontend or application migration was added.

Migration-helper deployment, October 17: the operator authorized the remaining setup. Created private `~/.config/investing-ops/migration.json` with existing app-owned `admin` credentials, mode `0600`, outside both checkouts/cloud backup folders; real owner authentication succeeded. Reviewed exact commit **`401d6a233c54893cfa35529ffadd72a35d7c9e9c`** was deployed after an encrypted backup. Compared with the installed snapshot, existing application services, dependency locks, migrations, configuration and routes were unchanged. The first attempt stopped at missing npm; rerunning with the verified installed Node directory on PATH completed locked installs/build/reload. Runtime status and owner pretend checks reported no pending migrations. Runtime `.env`, APP_KEY, database configuration and migration history matched pre-deployment fingerprints; owner connection absent from cached config. Readiness/health and all restarted worker probes passed. Composer validation and repeated targeted PostgreSQL deployment tests passed (**8 tests / 45 assertions**); earlier full-suite evidence applies to this same committed helper. No production DDL, role/grant change, password rotation, research activation or brokerage mutation occurred. The credential/deployment setup gap is resolved; a real production DDL migration remains unverified until a reviewed schema change is needed. Other M4 acceptance checks remain open; M5 is unstarted.

## M5 — Paper evaluation and strategy specification

**Direction change, October 18:** the owner adopted the strategy/execution split in [AGENTS.md](../../AGENTS.md#project-direction). Every 30 minutes, ChatGPT tasks outside the app maintain a dedicated Robinhood watchlist of symbols. The app reads it every 5 minutes, and code eligibility rules, daily symbol profiles and deterministic playbooks make paper decisions. No paid LLM API runs in the app. Items for in-app AI decisions are marked superseded below; their code stays disabled. The new work is listed after the existing data items. [M5 design](M5-DESIGN.md).

- [x] Record owner direction and a concrete design for frequent AI paper evaluation. (October 17: multi-day/week positions, broad US stocks/ETFs, $100 target / $150 maximum monthly AI/data budget; proposed cadences and remaining inputs in [M5 design](M5-DESIGN.md). Design only.) **Superseded October 18** by the rule-based design in the same file.
- [x] Add a browser control-center foundation: editable/versioned paper drafts, allocation/risk/guidance/frequency fields, proposal preview, restore and scoped research/evidence browsing. ([Initial evidence](M5-CONTROL-CENTER-EVIDENCE.md); deployed October 18 in `b9b5146`, authenticated browser acceptance blocked by saved permission.)
- [x] Implement complete saved-mandate application to a separate virtual portfolio, with immutable applied rules and one exact-decimal opening cash entry; preserve balances when rules change. ([Implementation evidence](M5-PAPER-POLICY-EVIDENCE.md); deployed with decisions disabled, actual owner application pending.)
- [x] Connect validated paper-policy activation to the scheduler/decision runner, attach applied policy/guidance versions to AI requests and show configured versus observed cadence. Recheck changed policy/ledger state before accepting a paper proposal. (Disabled-by-default source implementation; no order execution. [Evidence](M5-DECISION-RUNNER-EVIDENCE.md).) **Superseded October 18; keep disabled.**
- [ ] Have the owner define paper starting capital/holdings, account/sleeve allocation, exact instrument eligibility, risk limits, strategy parameters, sizing and order assumptions. Record policy versions. (October 18 decisions: code eligibility rules with a 75-symbol watchlist cap, exits continue after removal, realistic costs, fractional shares and a maximum position of about 20%. These replace the AI entry/exit/sizing discretion recorded below. Still needed: the dedicated list's name, owner confirmation of the starting parameters after replay, and owner application as new settings versions once code supports them.)
  - Subsequent October 18 application: authenticated Control Center forms saved mandate v1, applied policy revision 1 and execution v2. A read-only PostgreSQL comparison confirms all prepared choices, 44 symbols, exactly one $500 opening balance, $0 reserved and zero holdings/orders/decisions. All new AI/paper/live gates remain off. The browser blocker is resolved. Exact instrument eligibility remains unverified, so this broader acceptance item stays open. Populated-record backup/restore is next. [Application evidence](M5-DEPLOYMENT-EVIDENCE.md#applied-owner-settings-verification).
  - October 18 owner intake: $500 cash-only start, active sleeve, 90% position cap, 20% daily loss pause, grouped AI/fractional permissions accepted, 1 bp slippage, 5 bp limit offset, 20-second quotes and proposed cadence accepted. Subsequent owner delegation resolves allocation to 100% active and fee to 1% of each fill value; a real app-owned MCP read resolves Robinhood “On Watch” to 44 instruments. Percentage-fee support and gated watchlist reads are implemented; policy application and real execution eligibility remain pending. [Intake record](M5-OWNER-MANDATE.md); no runtime policy versions applied or activation.
- [x] Add separately versioned execution draft/apply controls, normalized timestamped broker-input storage, and a disabled paper handoff pinned to policy/settings/ledger/source versions. Synthetic end-to-end and concurrency tests pass; actual owner settings and real execution coverage remain pending. ([Evidence](M5-EXECUTION-HANDOFF-EVIDENCE.md).)
- [x] Add separate, short-lived structured AI paper proposals; reuse compatible research transport/budget components without changing M3's research-only contract. Record WAIT/HOLD, rejected, unavailable and no-call outcomes distinctly; duplicate windows retain the same run rather than count a new assessment. (Fakes only; no cross-window decision cache or real provider compatibility claim. [Evidence](M5-DECISION-RUNNER-EVIDENCE.md).) **Superseded October 18; keep disabled.**
- [x] Add independently gated Robinhood stock/ETF observation and dividend-subset reads with exact symbol/instrument binding, schema pins, encrypted independent coverage, date warnings and readiness reporting. Actual AAPL/VTI gateway reads passed; full leverage/inverse and action coverage remain unavailable. ([Evidence](M5-REFERENCE-COVERAGE-EVIDENCE.md).)
- [x] Connect the owner-selected Alpaca data credential names to a default-off GET-only corporate-action adapter with all-quality pagination, exact decimal parsing, encrypted scoped evidence, redacted failures and operator coverage checks. Real authentication/data read passed; event adjustments/late corrections and observed-data clearance policy remain separate unfinished work. ([Evidence](M5-ALPACA-DATA-EVIDENCE.md).)
- [ ] ~~Integrate reviewed broad-universe market/news coverage, timestamped screening and rotating shortlist selection.~~ Superseded October 18: screening and news analysis belong to the ChatGPT strategy tasks. Replaced by the items below.
- [x] Make broker reads efficient: one MCP session per cycle, tool catalog cached per session and stored only when changed, batched quotes, `Retry-After` respected by collection, throttles on broker-read web routes, and no row lock held during the token-refresh request. (October 18 source; synthetic-server tests only, no live broker check. [Evidence](M5-BROKER-READ-EFFICIENCY-EVIDENCE.md).)
- [x] Add watchlist intake: a dedicated Robinhood list named in settings, 5-minute default-off reads through the existing read-only tools, immutable membership revisions, the 75-item cap, skipped non-equity items, 30-minute failed-read grace, removal handling (no new nominations, exits continue), and a quiet-list alert. (Source implementation, synthetic gateway and guarded PostgreSQL verification; not deployed or enabled. Membership gate is ready for the future deterministic signal engine, which remains unimplemented. Owner must select the dedicated list. [Evidence](M5-STRATEGY-WATCHLIST-EVIDENCE.md).)
- [x] Detect orders the app did not create in the agentic account; raise an incident and pause new entries until the owner reviews it. (Default-off source implementation for observed equity orders; immutable encrypted cases/reads/reviews, per-order authenticated review, watchlist nomination and real-data paper-buy gates, with held-position sells independent. No agentic submission path exists, so every observed order requires review. Not deployed or activated. [Evidence](M5-EXTERNAL-ORDER-EVIDENCE.md).)
- [ ] Replace the fixed allowlist with code eligibility rules (classification, tradability, corporate-action clearance, price, liquidity, spread and history), with a recorded reason per symbol. (October 19 source: explicit versioned watchlist-rule policy, decimal thresholds, immutable per-symbol assessments and paper-buy boundary checks implemented. Later October 19: reviewed Alpaca listing and split-adjusted SIP daily-history/dollar-volume sources now supply those checks, and a fully verified synthetic symbol can pass. Full acceptance stays open until migrations, flags and an owner policy are deployed and real symbols are assessed. [Evidence](M5-RULE-ELIGIBILITY-EVIDENCE.md), [sources](M5-MARKET-REFERENCE-EVIDENCE.md).)
- [x] Add default-off opening-reference and bounded batch-collection source paths. Immutable paper opening-minute bid valuations require unchanged accounting; batch reads prioritize holdings, rotate older evidence first, share a session and stop on backoff/budget. Source and guarded PostgreSQL tests only; deployment and measured live cadence remain open. ([Evidence](M5-OPENING-AND-BATCH-COLLECTION-EVIDENCE.md).)
- [ ] Market data: batched 5-minute quotes for the watchlist and holdings; a reviewed source for at least one year of split-adjusted daily bars (verify Alpaca's feed, history, adjustments, limits and terms); an earnings-date source; calendar automation or an expiry alert. (October 19: daily bars and US-listing sources done in source, with a bounded live read-only check. [Evidence](M5-MARKET-REFERENCE-EVIDENCE.md). Calendar automation done in source the same day with a live read-only check ([evidence](M5-CALENDAR-AND-PROFILES-EVIDENCE.md)). Earnings-date source done in source October 19 from the reviewed Robinhood calendar ([evidence](M5-EARNINGS-EVIDENCE.md)). Full-watchlist 5-minute quotes remain.)
- [ ] Add daily symbol profiles, the SPY market filter and playbook assignment (breakout, pullback or no trade), versioned with input fingerprints. Replay over stored history to check the starting parameters, labeled separately from forward results. (October 19: profiles, market filter, playbooks, levels and entry blockers done in source with exact decimals and immutable records. [Evidence](M5-CALENDAR-AND-PROFILES-EVIDENCE.md). Replay remains.)
- [x] Add 5-minute entry and exit signals with reproducible records (rule and parameter versions, watchlist revision, profile, input fingerprint, cutoff), no look-ahead and duplicate-safe evaluation. (October 19 source implementation, independently default-off; immutable atomic cycles, exact-decimal entries, signal-linked paper-position exits and authenticated history. No runtime deployment/activation or order handoff. [Evidence and limits](M5-STRATEGY-SIGNALS-EVIDENCE.md).)
- [ ] Add risk-based sizing (1% risk per trade starting value, ~20% maximum position, 8 open positions) with verified fractional and fractional limit-order support. Add realistic costs: verified commission, sell-only SEC/FINRA fees at versioned rates, bid/ask fills and slippage. Switch the paper handoff to signals instead of `target_weight_pct`/`allow_ai_sizing`, and run paper fills on the 5-minute cycle. (October 19 source: risk/position/cash/sleeve caps, explicit owner signal settings, reviewed dated fees, separate signal handoff and combined five-minute paper processing implemented; next-day exits run without an opening baseline. Fractional LIMIT support and new-day held-portfolio opening valuations remain unverified/unavailable, so this combined acceptance item stays open. No runtime deployment or activation. [Evidence](M5-SIGNAL-PAPER-HANDOFF-EVIDENCE.md).)
- [ ] Add the versioned strategy parameter editor and eligibility/profile/playbook views to the Control Center. The owner applies replacement settings versions.
- [ ] Retire the superseded AI decision code and the legacy crypto live order path in planned, tested changes. (October 22: legacy crypto live order path retired under [crypto C0](#crypto-track--coinbase-and-robinhood-crypto); AI decision code remains.)
- [ ] Adapt existing paper components to equities and the planned order lifecycle.
- [x] Add a disabled offline synthetic simulator on M5's virtual ledger: decimal cash/share reservations, bounded market/limit DAY orders, later-observation partial fills, shared liquidity, idempotent recovery and accounting reports. No model-to-order handoff or runtime deployment. ([Evidence](M5-OFFLINE-SIMULATION-EVIDENCE.md).)
- [x] Implement a separately gated real-data paper fill path using scoped immutable broker inputs, applied execution settings, later observations, shared book liquidity, simulated provenance and rollback/restart safety. Controlled coverage fixtures and PostgreSQL concurrent workers pass; actual source eligibility/action coverage and regular-session validation remain blocked. ([Evidence](M5-REAL-DATA-PAPER-FILLS-EVIDENCE.md).)
- [ ] Simulate orders with bid/ask, spread, session rules, fees, slippage, partial/unfilled behavior, and corporate actions where relevant.
- [ ] Preserve point-in-time inputs and separate paper cash/positions from live holdings.
- [x] Add a default-off historical SIP quote research mode to the existing PHP replay engine, sharing live rule/sizing/cost/fill-price math; archive immutable encrypted snapshots without forward-ledger writes. First real CRM/MSFT full-session scenario completed. One-session flat-start and historical earnings/eligibility assumptions remain; this does not complete point-in-time walk-forward acceptance. ([Evidence](M5-INTRADAY-REPLAY-EVIDENCE.md).)
- [ ] Build walk-forward evaluation from stored point-in-time data, labeled separately from forward paper results. (A rules-based strategy was selected October 18.) Do not label metrics recording as backtesting.
- [ ] Produce signal, order and performance reports after costs: drawdowns, hit rate, average win and loss, holding periods, turnover, watchlist churn, and skipped/unavailable evaluations, attributed to playbook, rule and parameter versions. Compare against SPY buy-and-hold and an equal-weight portfolio of the eligible watchlist; judge only after at least 30 closed trades.

Acceptance: no look-ahead data; limit orders can remain unfilled; impossible fractional/session combinations are rejected; paper and live ledgers cannot mix; cash/position conservation holds; both losing and winning trades retain their original signal evidence (watchlist revision, profile, rule and parameter versions and inputs); an unreadable or over-cap watchlist stops new entries after the 30-minute grace period; a removed symbol's position keeps its exit rules; an order the app did not create pauses new entries. A short profitable sample cannot automatically enable live mode.

October 17 checkpoint (historical): **M5 started at the owner's request October 17, 2026**, before completion of M4's seven actual monitoring sessions. [M5 design](M5-DESIGN.md) records the confirmed direction and remaining mandate/provider inputs. The first [control-center slice](M5-CONTROL-CENTER-EVIDENCE.md) implements encrypted paper drafts, exact validation, history/restore, manually returned proposal preview and paginated scoped PostgreSQL research/evidence. Stale tabs, changed account bindings, duplicate requests, protected fields and concurrent saves are covered. Final SQLite **200 passed / 1405 assertions, 14 PostgreSQL-only skips**; PostgreSQL **214 / 1728 assertions**. Build/Composer/Pint/diff checks and synthetic 1440/500 px visual review passed. One additive table tested only in the guarded test database; no runtime migration/deployment, API call, schedule/policy change or activation. Saved draft settings are not yet supplied to a model or scheduler. Paper ledger/decision execution, model/provider compatibility and attainable cost/latency remain unverified. M4 remains open; M6 unstarted.

Evidence update, October 18: M4 is accepted under the explicit seven-session waiver (0/7 completed). M5 now supports applying complete saved rules to an isolated virtual portfolio, immutable encrypted applied-policy snapshots and an exact-decimal opening cash ledger. Idempotent/concurrent initialization, stale versions/bindings, preservation of existing cash/reservations, capital-change refusal and full rollback on failure are verified. PostgreSQL **224 tests / 1812 assertions**; SQLite **208 passed / 1477 assertions, 16 PostgreSQL-only skips**. Build/Composer/Pint/diff checks and synthetic 1440/500 px visual review passed. Three additional tables tested only in the guarded test database. No runtime deployment/migration, AI request, schedule activation or brokerage mutation. [Current evidence and remaining runner/fill work](M5-PAPER-POLICY-EVIDENCE.md). M5 remains partial; M6 unstarted.

Decision-runner follow-up, October 18: [current implementation evidence](M5-DECISION-RUNNER-EVIDENCE.md) records disabled current-window scheduling from applied policy, bounded model inputs and encrypted request/output/usage audit, strict proposal validation, post-response policy/ledger/auth checks, shared decimal budget reservations and conservative crash/timeout settlement. Two-process duplicate-claim and cross-portfolio budget races pass. Full PostgreSQL **246 tests / 1985 assertions**; SQLite **228 passed / 1634 assertions, 18 PostgreSQL-only skips**. Composer/Pint/build/diff checks and focused synthetic 1440/500 px component review passed. One additive decision table verified only in `mcp_trading_test.mcp_trading`, owned by `joe`; no runtime migration/deployment/enablement or actual AI/broker call. Missing model, application API key, reviewed input/output rates and fixed monthly costs block a real compatibility/cost check. Default local evidence has unknown eligibility/positions, no broad discovery; simulated orders/fills and performance remain unfinished. A probabilistic backup ciphertext test was corrected without changing encryption code. M5 remains partial; M6 unstarted.

Credential follow-up, October 18: the owner added the development API key, and Laravel reads it without exposing its value. No provider call/authentication test was performed. Model, input/output pricing and fixed monthly costs remain unset; research and paper decisions remain disabled. Runtime configuration is unchanged. [Setup evidence](M5-DECISION-RUNNER-EVIDENCE.md#actual-coverage-and-remaining-setup).

Model setup follow-up, October 18: selected development `gpt-5.5`, configured official standard input/output rates **$5/$30 per million tokens**, and verified key acceptance/model metadata visibility through read-only HTTP 200. Generation, billing availability and strict schema compatibility remain unverified; no Responses request or account data was sent. Owner-reported **50 RPD** is insufficient for the proposed **78 five-minute regular-session reviews**, before research/events. Public free-tier access guidance differs from the reported dashboard limits. Fixed monthly costs still need confirmation; no provider quota admission controls or cadence change were added. Both enablement flags remain off, no runtime changes/migration; local configuration/diff verification only. [Details](M5-DECISION-RUNNER-EVIDENCE.md#actual-coverage-and-remaining-setup).

Fixed-cost follow-up, October 18: owner confirmed **$0.00 fixed monthly costs**. Development budget configuration now validates with the selected model/rates and **$100 envelope**. AI configuration fields are complete; research/paper decisions remain disabled. No generation, deployment, migration or service activation; actual generation/quota/cadence compatibility remains unverified. Local configuration and diff checks passed. [Evidence](M5-DECISION-RUNNER-EVIDENCE.md#actual-coverage-and-remaining-setup).

Real-model check, October 18 at **11:48 Chicago**: one owner-authorized direct synthetic GPT-5.5 request through the existing adapter used the paper schema, 2,000 output-token cap and $0.07429 preflight cost estimate. Provider returned **HTTP 429 / `model_rate_limited`** in 1,573 ms; no recognized error code, usage or output was captured. No retry, account data, runtime/database change or recurring enablement. Generation/schema compatibility and actual cost remain unverified. Check the API project's billing/available quota and current rate-limit availability before a later attempt; do not assume this was specifically a billing failure. Both automatic-call flags remain off. Documentation diff check passed. [Diagnostic evidence](M5-DECISION-RUNNER-EVIDENCE.md#first-real-generation-compatibility-attempt--october-18).

Offline simulation follow-up, October 18: implemented the next no-API slice with explicit synthetic eligibility/quotes/size/fees/slippage/session-open equity. Original rationale and point-in-time fill/evaluation evidence are encrypted; unknown valuations/returns stay unavailable. Known corporate actions persist a block pending future audited adjustment. Full PostgreSQL **268 passed / 1,947 assertions, 1 PHP-FPM environment skip**; SQLite **248 passed / 1,774 assertions, 21 PostgreSQL-only skips**. All three new PostgreSQL integration tests ran; Composer/build/targeted Pint/diff checks and 1440/500 px component review passed. Four additive tables tested only in the guarded database. PHPUnit price/fixed-cost settings now isolate private development configuration after an inherited-price dashboard failure. No real API/broker calls, runtime migration/deployment/activation or credential changes. Full provider integration, actual owner settings and performance evaluation remain unfinished. [Evidence](M5-OFFLINE-SIMULATION-EVIDENCE.md). Next work stays in M5; M6 remains unstarted.

Execution/handoff follow-up, October 18: source now supports explicit execution draft/application, per-component broker quote provenance/local availability, selected-sleeve paper positions and a separately gated, idempotent proposal-to-order boundary. Full fake BUY/SELL proposals reach paper orders and later synthetic fills; real broker coverage remains insufficient and cannot be relabeled synthetic. Settings/ledger/auth changes, unknown inputs, WAIT, applied quote age, batch reservations and rollback/retry are tested. Actual owner values were requested and remain unapplied. PostgreSQL **296 passed / 2,102 assertions, 1 existing PHP-FPM environment skip**; SQLite **274 passed / 1,911 assertions, 23 PostgreSQL-only skips**. Two new PostgreSQL races ran; Composer/Pint/build/diff and 1440/500 px synthetic component review passed. Three additive tables and two nullable M5 foreign-key columns migrated only in the guarded test database. No real API/broker call, runtime migration/deployment/enablement, private configuration change or Git commit. [Evidence and exact blockers](M5-EXECUTION-HANDOFF-EVIDENCE.md). M5 remains partial; M6 unstarted.

Deployment follow-up, October 18: deployed exact **`b9b514641c6d573bec1713142f92a26c9cb2d540`** to port 8080 after owner/pretend verification and an encrypted backup. Five additive migrations applied as batch 7: twelve tables and two nullable foreign-key columns in `postgres` / `mcp_trading`, owner `admin`; restricted runtime grants verified, no pending migrations. Original environment/key/database configuration preserved. Six services restored after nine seconds of dispatch maintenance; readiness, fresh correlated worker probes and all health checks passed. Post-migration backup restored **66 tables / 404 rows**, with scratch cleanup. PostgreSQL **311 / 2449 assertions**, SQLite **288 passed / 2047 assertions, 23 skips**, Composer/build/changed-file Pint/diff checks passed; whole-repository Pint reports existing legacy formatting. The $500/44-symbol review bundle validates under deployed code but **no owner policy/cash/setting was applied**: saved browser permission/managed policy still denies access after explicit approval/reset. Prepared private form guide handed off to the owner; normal authenticated application and post-application backup remain pending. All new paper/AI/collection/handoff, brokerage-write and legacy gates stay off; monitoring/operations stay on. M5 remains partial, M6 unstarted. [Current deployment and blocker evidence](M5-DEPLOYMENT-EVIDENCE.md).

Populated M5 recovery follow-up, October 18 at 18:01:25 Chicago: existing backup command created a fresh encrypted 750,870-byte dump, with locally hash-matched encrypted iCloud copy/manifest. The existing scratch-restore workflow plus temporary read-only M5 assertions verified **66 tables / 434 rows**, all **12 paper tables / 6 populated paper rows**, exact settings/ciphertext/decryption, correct references, one $500 opening ledger entry, $0 reserved and no execution activity. Scratch database/plaintext removal and unchanged runtime configuration were independently verified; readiness healthy and all AI/paper/live/legacy gates still off. No migration, deployment, production restore or external broker/model call. New M5 assertions are one-off; filled-record recovery and independent-device retrieval of this backup pair remain unverified. [Recovery evidence](M5-DEPLOYMENT-EVIDENCE.md#populated-m5-backup-and-restore-verification). Next is runtime read-only watchlist verification and remaining M5 real-data work.

Runtime watchlist follow-up, October 18 at 18:08:14 Chicago: enabled only the private runtime read-only watchlist flag and refreshed cached config/workers/FPM. The actual deployed command/gateway returned **44 On Watch items / 44 instrument symbols**, exactly matching applied execution v2 (0 added/removed); no allowlist/policy write. Source time remains unknown. Readiness recovered after the immediate restart probe returned a transient 502; six services loaded. Read-only verification confirms the unchanged $500 ledger/settings and zero execution activity. Monitoring/operations remain on; AI, paper execution, market collection, live writes and legacy schedules remain off. No migration, new schedule, model request or broker mutation. [Verification](M5-DEPLOYMENT-EVIDENCE.md#runtime-read-only-watchlist-activation). Next remains M5 verified real inputs and real-data simulated fills.

Broker execution-input follow-up, October 18: added default-off account-scoped exact-symbol tradability and price-book reads through the existing app-owned MCP gateway, independent encrypted provenance/error records in paper market inputs, and gated manual symbol-read forms. A bounded real check returned complete AAPL tradability and book records at 18:17:27/29 Chicago; source time for tradability and book quantity units remain unknown. No eligibility/corporate-action/fractional-limit coverage was invented; real-data paper fills remain blocked. Full SQLite **297 passed / 2,114 assertions, 23 skips** and PostgreSQL **319 passed / 2,305 assertions, 1 PHP-FPM skip** before the final duplicate-level guard; final focused SQLite/PostgreSQL **16 / 102 assertions each**, Composer/Pint/build/diff checks passed. No migration, runtime deployment/configuration change, AI request or broker mutation. Existing uncommitted operator evidence preserved. [Source, verification and exact remaining provider gaps](M5-MARKET-INPUT-EVIDENCE.md). M5 remains partial.

Verified execution-data controls, October 18: full app-owned broker metadata resolves book size to shares and snapshot time; source now pins those meanings separately from functional schemas and blocks semantic drift. Quote/book matching derives share sizes only with exact symbols/prices, individual fresh source/retrieval times and the applied quote-age limit. Read-only CLI/Control Center readiness reports distinguish every missing requirement, synthetic records and stale/future evidence. A bounded real book read at 18:31:28 Chicago matched the semantic pin; a read-only runtime audit reports 44 symbols, 0 ready, 44 without stored observations. Actual classification/action/fractional-limit source coverage remains unavailable; provider input was requested, so verified execution data and real fills remain incomplete. PostgreSQL **325 passed / 2,372 assertions, 1 PHP-FPM skip**; SQLite **303 passed / 2,181 assertions, 23 skips** (326 total each), Composer/Pint/build/diff checks passed. Fixed PostgreSQL isolation setup for nested command invocation after its first failure. No migration, deployment, permanent runtime settings change, model call or broker mutation. [Evidence and exact completion requirements](M5-VERIFIED-DATA-EVIDENCE.md). M5 remains partial.

Real-data fill source increment, October 18: added `BrokerSimulationQuote`, explicit `RealDataPaperFills`/`mcp:paper-fills`, real-input proposal handoff and independent default-off fill mode. Actual broker evidence stays distinct from synthetic scenarios; same-snapshot re-polls/concurrent orders share liquidity, future/stale/superseded inputs cannot fill, and invalidated orders release reservations without fresh data. Whole shares only; actual classification/corporate-action coverage remains unknown, so runtime fills remain blocked. Full SQLite **316 passed / 2,249 assertions, 24 skips**, PostgreSQL **339 passed / 2,450 assertions, 1 skip** before final timestamp/supersession guards; final focused SQLite **29 / 140**, PostgreSQL **33 / 183**, including concurrent/duplicate workers. Composer/Pint/build/diff checks passed. No migration, deployment, activation, external API call or broker mutation. M5 remains partial. [Evidence and remaining acceptance](M5-REAL-DATA-PAPER-FILLS-EVIDENCE.md).

Robinhood reference-data follow-up, October 18: reviewed all 83 exposed tools and added a default-off reference gate, exact-symbol read-only scanner type mapping and dividend fundamentals subset through the existing OAuth/gateway. AAPL stock/VTI ETF and both dividend reads passed at 19:26:08–12 Chicago; one inconsistent schedule was correctly flagged. These checks do not prove current source freshness or complete corporate actions. Optional reference errors, type/ID/schema mismatches and malformed dates remain unknown; no inferred leverage/inverse/action clearance. Full PostgreSQL **349 passed / 2,526 assertions, 1 skip**; SQLite **326 passed / 2,325 assertions, 24 skips**, Composer/Pint/diff checks passed. No migration, deployment, policy/ledger or permanent gate change. Complete corporate-action coverage remains blocked by the absence of an authoritative exposed source contract. [Evidence](M5-REFERENCE-COVERAGE-EVIDENCE.md).

Alpaca follow-up, October 18: owner configured development keys; bounded HTTP 200 access and the new normalized adapter succeeded, returning three AAPL dividend events at 19:57:36.603054 Chicago. Added a default-off read-only provider, bounded all-quality process-date pagination, lossless JSON numeric strings, encrypted supplemental market-input evidence and `mcp:corporate-actions`. No empty/partial/delayed query grants action clearance or instrument eligibility. Full PostgreSQL **357 passed / 2,585 assertions, 1 skip**; SQLite **334 passed / 2,384 assertions, 24 skips**; Composer/Pint/diff checks passed. No migration, deployment, credential copying, policy/ledger/permanent gate change, AI request or broker mutation. Next remains M5 event accounting/correction policy and leverage/inverse verification. [Evidence](M5-ALPACA-DATA-EVIDENCE.md).


Paper corporate-action source increment, October 18: ordinary domestic cash-dividend entitlements/payments and whole-share forward/reverse splits now reconcile into the isolated ledger behind `MCP_PAPER_ACTIONS_ENABLED=false`. Immutable encrypted phases, exact decimal income/receivables, reservation release, late/corrected/disappearing-event review blocks, rollback/retry and PostgreSQL duplicate-worker application are verified. A derived observed-data policy requires fresh process-date coverage since inception and due-event accounting, retains publication-delay uncertainty and never changes raw provider clearance/source time. Comprehensive corporate-action acceptance and authoritative leveraged/inverse classification remain incomplete. Final full SQLite **350 passed / 2,476 assertions, 25 PostgreSQL-only skips**; PostgreSQL **374 passed / 2,686 assertions, 1 existing PHP-FPM environment skip** (375 total each). Final focused PostgreSQL action/fill/concurrency **33 tests / 206 assertions**. Composer validation, changed-file Pint, frontend build, credential-source scan and diff checks passed. One additive audit-table migration tested only in the dedicated test database; no runtime migration, deployment, activation, new schedule, external provider/model call, broker mutation or commit. No browser visual review or populated runtime restore of the new action records was performed. [Behavior, migration and remaining acceptance evidence](M5-CORPORATE-ACTION-ACCOUNTING-EVIDENCE.md). M5 remains partial; M6 unstarted.


Read-only collection source increment, October 18: added an independently disabled bounded allowlist collector and existing-queue jobs, current authorization/settings/age checks, stable request IDs, lock/uniqueness and rotating baseline cadence (five symbols per five minutes in verified regular sessions, hourly otherwise). No AI or execution path is invoked. Full SQLite **354 passed / 2,502 assertions, 25 skips**; PostgreSQL **378 passed / 2,712 assertions, 1 existing PHP-FPM skip**, 379 total each. Composer/Pint/build/credential-scan/diff checks passed. Deployment and real row population are being verified separately; M5 remains partial. [Collection evidence](M5-COLLECTION-DEPLOYMENT-EVIDENCE.md).


Collection deployment follow-up, October 18 at 20:40 Chicago: deployed source **`0aa7478`**, applied additive audit-table migration `000015` as batch 8 using owner `admin`, and verified restricted-role access/no pending files. Configured app-owned Alpaca credentials and read-only input/reference/book/collection flags while preserving runtime APP_KEY/database identity. **47 observations / all 44 symbols**, 20 reported dividend events; latest fourteen base reads retain `broker_stale_data`. Worker-path collection and scheduler invocation passed; the first top-of-hour batch and regular-session recurring collection remain future observations. Backup `mcp-trading-20261019T014010Z.dump.enc` restored **67 tables / 502 rows**, including one-off exact encrypted/decrypted checks for all **47** market inputs and scratch/plaintext cleanup. Readiness/operations healthy, six services loaded, private cached config. $500 paper cash/$0 reserved and zero orders/positions/decisions/action-ledger records unchanged; all AI/paper execution/action-accounting/live/legacy gates remain off. Read-only collection is on. Classification/action completeness still block M5 acceptance; M6 unstarted. No model request, broker mutation, new service, subscription or external repository push. [Deployment evidence and limits](M5-COLLECTION-DEPLOYMENT-EVIDENCE.md).

Classification and action-coverage source increment, October 19: added a default-off, GET-only SEC EDGAR adapter and immutable encrypted classification records (additive migration `000016`). An ETF qualifies only when its exact class/ticker appears in a current N-CEN (≤455 days) reporting neither Item C.3.c (multiple/inverse of a benchmark) nor the rule 18f-4(c)(5) leveraged/inverse-fund answer. A stock qualifies only as the sole SEC-listed ticker of an operating registrant; a real check showed bank ETN shelves (e.g. 45 BMO tickers) defeat looser mappings. A separately gated policy (`MCP_PAPER_CLASSIFICATION_ENABLED=false`) combines that evidence with a fresh, instrument-bound Robinhood stock/ETF type. Readiness now reports computed whole-share data readiness. Corporate actions: any event that settled before a symbol's first paper fill now reconciles as `no_effect`; pending unsupported events block new exposure; regular-calendar special dividends are paid; reviewed SDK terms cover more event types. Full SQLite **398 / 2,655 assertions, 26 skips**; PostgreSQL **398 / 2,873, 1 existing skip**, including a three-worker classification race. Composer/Pint passed. Real public-data checks: the official N-CEN 3.1 sample and real submissions JSON parse correctly. **No live N-CEN/ticker-file read yet:** SEC requires an owner-declared `SEC_EDGAR_USER_AGENT`. Not deployed, no runtime migration or activation, no broker/model call. UIT ETFs (SPY/QQQ/DIA), non-1940-Act ETPs and multi-ticker issuers stay unknown. Held-share mergers/spin-offs/stock dividends, exposure-free intervals after a first fill, fractional limits and regular-session validation remain open. [Evidence](M5-CLASSIFICATION-AND-ACTION-COVERAGE-EVIDENCE.md). M5 remains partial; M6 unstarted.

Direction change, October 18 Chicago / October 19 UTC: after reviewing the codebase against the owner's target design, the owner adopted the strategy/execution split. The review found that the in-app OpenAI decision runner chooses symbol, side and target weight, which the paper handoff converts into order quantity. It also found no watchlist-file intake, no per-ticker thresholds, no stock rule engine or one-minute data, and a collector that needs about 45 minutes per pass over 44 symbols. Documentation only: updated AGENTS.md, the [M5 design](M5-DESIGN.md), the [owner mandate](M5-OWNER-MANDATE.md) status table, the implementation plan, this checklist, the index, the operator guide and a superseded note on the decision-runner evidence. No code, configuration, migration, deployment or runtime change; all AI gates were already off.

Strategy decisions, later October 18: the owner chose a dedicated Robinhood watchlist (maintained by ChatGPT every 30 minutes) as the bridge, instead of the cloud file documented an hour earlier. The app pulls it every 5 minutes and sets each symbol's strategy itself from its own data. Owner choices: code eligibility rules with a 75-symbol cap; a held position keeps its exit rules after removal; realistic costs instead of the 1% fee; fractional shares and a maximum position of about 20%. The [M5 design](M5-DESIGN.md) now specifies intake, eligibility, daily profiles, breakout/pullback playbooks, exits, risk-based sizing, costs and starting parameters. AGENTS.md, the [owner mandate](M5-OWNER-MANDATE.md), the plan, this checklist and the index were updated. Documentation only; applied execution v2 is unchanged until the owner applies replacement versions. Next M5 work: broker read efficiency, then watchlist intake and eligibility.

Broker read efficiency, October 18 Chicago / October 19 UTC: reads inside `BrokerGateway::within()` share one MCP session and catalog check. The session is reopened after 120 seconds, after an authorization change or after a session-level failure, with a token valid for its lifetime. The monitor, the paper collector and the watchlist reader use it. The encrypted catalog is assigned only when its fingerprint changes. Correction: Eloquent already skipped identical writes unless previous encryption keys are configured; the per-read cost was re-encryption. Quotes now batch up to 25 symbols; failed batches fall back to single reads, and the monitor batches held symbols. A 429 starts a per-connection local pause (`Retry-After`, minimum 30 seconds) that fails later reads without network traffic and stops collector dispatch. Token refresh no longer holds row locks during the request: a cache lock serializes it, and the write-back refuses to overwrite or wipe a credential replaced in the meantime. Broker-read web routes share a 10-per-minute per-user limit. A test-only `BackupCipherTest` teardown fix removed four pre-existing warnings. Full SQLite **385 passed / 2,757 assertions, 26 skips**; PostgreSQL **410 passed / 2,975 assertions, 1 existing skip**; the cross-process refresh race passed five repeated runs with a shared database cache. Composer/Pint/diff checks passed. No migration, deployment, configuration/gate change, live broker read or model call. Live batch limits, unknown-symbol batch behavior and server session expiry remain unverified. [Evidence](M5-BROKER-READ-EFFICIENCY-EVIDENCE.md). Next: watchlist intake and eligibility.


Dedicated strategy-watchlist intake, October 18 Chicago / October 19 UTC: added an authenticated versioned dedicated-list setting, independently disabled five-minute command, encrypted immutable successful revisions and failed-read audit, a 75-total-item cap, recorded non-equity/missing-symbol skips, a strict 30-minute nomination gate, removal/empty-list handling and verified-session quiet-list incidents. A successful unchanged read refreshes retrieval evidence without resetting membership change time. Changed settings/auth/account, same-named replacement IDs, future observations and concurrent duplicate requests fail closed. Synthetic buy/removal/expiry/sell verifies that held-position exits remain independent. Full PostgreSQL **423 passed / 3,065 assertions, 1 existing PHP-FPM skip**; SQLite **397 passed / 2,839 assertions, 27 PostgreSQL-only skips** (424 total each). Final focused PostgreSQL **13 tests / 88 assertions**, including three concurrent workers and outcome constraints. Composer validation, changed-file Pint, frontend build and diff checks passed. Initial full-run failures in fixture cleanup and the dashboard action inventory were corrected; the first focused PostgreSQL run also exposed and resolved an incident-source column-length mismatch. One additive three-table migration tested only in the guarded test database; no backfill, runtime migration/deployment/enablement, dedicated-list selection, external/model call, broker mutation or commit. No browser visual review or populated watchlist backup/restore. This supplies nominations for the future deterministic engine, not full eligibility or automatic entries; existing execution v2 stays unchanged. [Evidence](M5-STRATEGY-WATCHLIST-EVIDENCE.md). Next within M5: external-order detection/review and code eligibility, then market data/profiles/signals. M6 remains unstarted.


External-order detection and owner review, October 18 Chicago / October 19 UTC: added independently disabled detection of observed equity orders during monitoring, encrypted immutable cases/read attempts/reviews, a critical incident latched until every case is reviewed, and per-case authenticated Control Center review. Empty reads, acknowledgments, reconnects and disabling detection cannot dismiss a pending case. Partial pages retain observed orders even when a snapshot fails; retries of the same snapshot retain new read claims and discover additional orders. Watchlist nominations and real-data paper buys stop during a pause; pending buys cancel and release reservations without requiring fresh quotes; sells remain independent. Enabled detection also requires a complete current-authorization equity-order read less than five minutes old with the current contract pin. No app-owned agentic submission path exists, so all observed orders require review. Full PostgreSQL **437 passed / 3,184 assertions, 1 existing PHP-FPM skip**; SQLite **410 passed / 2,935 assertions, 28 PostgreSQL-only skips** (438 total each). Final focused PostgreSQL **14 tests / 121 assertions**, including duplicate detection/review workers and new-order-versus-old-review races. Composer validation, changed-file Pint, frontend build and diff checks passed. An initial concurrency fixture failure during test-schema revision was resolved, and worker output checks were strengthened. One additive three-table migration tested only in the guarded test database; no backfill, runtime migration/deployment/enablement, live broker read, provider/model call, notification delivery, brokerage mutation or commit. Browser visual review and populated restore of the new records remain untested. Coverage is the exposed equity-order feed, not unavailable asset classes/history. [Evidence](M5-EXTERNAL-ORDER-EVIDENCE.md). Next within M5: deterministic eligibility to replace the fixed allowlist, then market data/profiles/signals. M6 remains unstarted.


Deterministic eligibility source increment, October 19: added immutable owner-applied rule policies and encrypted per-symbol assessments, exact decimal minimum-bid/spread/liquidity thresholds, watchlist/held-symbol data universes, current-authorization input provenance, and local CLI/Control Center assessment. New rule mode bypasses the old allowlist only through explicit owner policy selection; disabled rules do not restore legacy entry permission. Full production eligibility stays unavailable: US exchange-listing evidence and daily history/liquidity adapters are not reviewed/implemented. Extra payload/model fields cannot fill those gaps. Real-data paper buys retain an assessment at immutable intent creation and reject unavailable/ineligible results; later selection cancels pending buys and releases cash. Held sells survive removal, disabled evaluation and a replaced old allowlist. The superseded model handoff is blocked in this mode. Full PostgreSQL **454 passed / 3,294 assertions, 1 existing PHP-FPM skip**; SQLite **426 passed / 3,024 assertions, 29 PostgreSQL-only skips** (455 total each). Final focused PostgreSQL **29 tests / 223 assertions** after the explicit listing guard and HTTP assessment retry checks; three duplicate policy workers and three duplicate assessment workers preserve one record each. Composer validation, changed-file Pint, frontend build and diff checks passed. Initial immutable-intent metadata placement and synthetic decision-fixture schema errors were corrected. One additive two-table migration tested only in the guarded test database; no backfill, runtime migration/deployment/owner application/enablement, external broker/provider/model call, credential change, broker mutation or commit. No browser visual review or populated restore of the new records. Full eligibility checklist acceptance remains open pending the sources; M5 is partial and M6 unstarted. [Evidence](M5-RULE-ELIGIBILITY-EVIDENCE.md). Next: review and implement history/liquidity/listing sources, then earnings/calendar, profiles and signals.

Listing, daily-history and liquidity sources, October 19: added read-only Alpaca adapters for split-adjusted consolidated (SIP) daily bars of completed sessions and for asset listing exchange, immutable encrypted per-symbol reference records (additive migration `000020`), `mcp:market-reference` and a gated 06:40 New York daily refresh. Eligibility now takes listing (active `us_equity` on a national exchange; OTC/inactive/non-equity are known failures), 252-session history and the exact 20-session mean of close × volume only from complete records stored by the cutoff and recent enough (30 hours for history, 7 days for listing). A fully verified synthetic symbol now becomes `eligible`. A bounded live read through the app's own adapters returned 275 sessions and listing for AAPL (NASDAQ), SPY (ARCA) and BRK.B (NYSE), and OTC with no SIP bars for TCEHY. Full SQLite **438 passed / 3,154 assertions, 30 skips**; PostgreSQL **467 passed / 3,433 assertions, 1 existing skip**, including a three-process duplicate-worker race. Composer/Pint/diff checks passed. No deployment, runtime migration, enablement, owner policy application, broker call or model request. [Evidence](M5-MARKET-REFERENCE-EVIDENCE.md). Next: earnings-date source and calendar coverage, then daily profiles and signals.

Market calendar and daily profiles, October 19: added a read-only Alpaca calendar adapter and `mcp:market-calendar`. It stores the past 7 and next 60 days, with provider-omitted days as `holiday`; disagreeing sessions from other sources are reported, not overwritten. A gated daily refresh runs at 06:10 New York. Also added benchmark (SPY) history in reference collection, versioned starting parameters, a pure exact-decimal profile calculator (averages, exponential average, ATR, 126-session relative strength, 20-session range, market filter, breakout/pullback/no-trade with levels and separate entry blockers), immutable profile records (additive migration `000021`), `mcp:symbol-profiles` and a gated 06:50 daily run. A live read-only calendar check matched the NYSE 2026 holidays and early closes. Three PostgreSQL race tests (including the earlier SEC classification test) leaked committed fixture rows; they now clean up and scope their queries, after a diagnosed 48-test PostgreSQL failure. Full SQLite **452 passed / 3,244 assertions, 31 skips**; PostgreSQL **482 passed / 3,531 assertions, 1 existing skip** on two consecutive runs. Composer/Pint/diff checks passed. No deployment, runtime migration, enablement, broker call or model request. An earnings-date source needs an owner decision, and every profile carries `earnings_date_unknown` until then. [Evidence](M5-CALENDAR-AND-PROFILES-EVIDENCE.md). Next: earnings source, then 5-minute entry/exit signals.

Earnings-date source, October 19: the owner chose Robinhood. An owner-approved read-only catalog inspection and an owner-run bounded review (`tools/list` plus one 7-day `get_earnings_calendar` call: 334 events, 330 symbols) established the contract: market-wide, all names, up to 31 days, am/pm/unknown timing, tentative flag. Added a gated, pinned read-only operation with strict normalization (events keyed by company, quarter and date), immutable market-wide records (additive migration `000022`), `mcp:earnings-calendar` with a 06:30 New York daily refresh, and a trading-session blackout of 5 sessions using the stored calendar; tentative and untimed reports count, and unknown calendar, window or freshness is unknown. Profiles (now `swing_profile_v2`) take pass, blackout or unknown. Real sample rows pass the pinned schema and normalizer offline. Full SQLite **458 passed / 3,299 assertions, 31 skips**; PostgreSQL **488 passed / 3,586 assertions, 1 existing skip**. Composer/Pint/diff checks passed. No deployment, runtime migration, enablement, order or account read. [Evidence](M5-EARNINGS-EVIDENCE.md). Next: 5-minute entry and exit signals.

Earnings first live run, October 19: after the owner deployed and enabled the earnings read, the first runtime read failed closed (`incomplete_pagination`). An owner-run diagnostic found 207 repeated company-quarter-date keys among 4,875 rows (102 identical, 105 conflicting on estimate, timing or confirmation, never on date). Repeats are now merged to the cautious side (unknown timing, unconfirmed, not yet reported unless all copies agree) instead of refusing the calendar. Read stamps now use Laravel's clock, fixing time-of-day-dependent tests. Full SQLite **459 passed / 3,302 assertions, 31 skips**; PostgreSQL **489 passed / 3,589 assertions, 1 existing skip**. Redeployed as `1cc23c7` (also restoring the `.env.example` template to default-off after a mistaken template edit). The live read at 15:37:58 UTC was `complete`: 4,875 rows became 4,651 events (207 repeated, 105 conflicting) through 2026-11-18. [Evidence](M5-EARNINGS-EVIDENCE.md#first-live-run-and-the-merge-rule).

Market calendar activation and multiple watchlists, October 19: enabled `ALPACA_CALENDAR_ENABLED` in the runtime. The first sync stored 2026-10-12 to 2026-12-18 with no conflicts; the calendar reports Thanksgiving closed and the November 27 early close, and the 06:10 New York refresh is scheduled. At the owner's direction, intake now supports up to five lists with roles: Core candidates and Growth opportunities nominate; Awaiting price or evidence is data-only warm-up. All lists are read in one session into one revision, any list failure fails the read, the 75 cap applies per role, and identities are pinned per list. No migration. Full SQLite **464 passed / 3,330 assertions, 31 skips**; PostgreSQL **494 passed / 3,617 assertions, 1 existing skip**. [Evidence](M5-STRATEGY-WATCHLIST-EVIDENCE.md#multiple-lists-with-roles-october-19). Owner next: save the three lists in the Control Center; then intake can be enabled.

Runtime safety activation, October 19: owner-authorized external-order detection and paper corporate-action processing are enabled on runtime source `abb8461`. A complete account sync found three historical filled buys awaiting individual owner review; the entry pause remains active. Fresh CRM/MSFT assessments pass every other check, including corporate actions; QUAL also remains excluded by its data-only list role. Focused PostgreSQL **51 tests / 326 assertions**, Composer validation and runtime readiness passed. No migration, brokerage mutation or execution enablement; paper cash remains $500 with zero positions. [Activation evidence and limits](M5-EXTERNAL-ORDER-EVIDENCE.md#runtime-activation-october-19-2026). Next: owner case reviews and fresh reassessment, then deterministic five-minute signals within M5.

Deterministic signal engine, October 19: added independently default-off `mcp:strategy-cycle --once`, atomic immutable five-minute cycles, decimal breakout/pullback entries, signal-linked paper-position stop/trailing/trend/time/earnings exits, latched exits, cooldown, fail-closed freshness/provenance checks and authenticated Control Center history. Final full PostgreSQL **511 passed / 3,696 assertions, 1 existing PHP-FPM skip**; SQLite **480 passed / 3,400 assertions, 32 skips** (512 total each). The focused new suite passed **17 tests / 79 assertions** before strengthening the mid-cycle rollback assertion; the final full runs also cover that stronger rollback test. Three concurrent workers commit one cycle. Composer validation, changed-file Pint, frontend build and diff checks passed. Initial failures in timestamp lookup, required test list roles and committed test-fixture cleanup were corrected; no runtime data was involved. One additive two-table migration tested only in the guarded PostgreSQL test database; no backfill, deployment, runtime activation, live signal evaluation, broker mutation, model call or Git commit. Browser visual review and populated restore of the new tables remain untested. [Evidence and exact scope](M5-STRATEGY-SIGNALS-EVIDENCE.md). Next within M5: risk-based sizing, verified costs and signal-to-paper-order handoff; full-universe quote cadence and replay remain open. M6 remains unstarted.

Signal sizing, costs and paper handoff, October 19: added separately owner-applied signal risk/cost versions, exact-decimal whole-share risk sizing under 1% planned-risk/20% concentration/eight-position bounds, cash/sleeve capacity checks, a reviewed dated listed-equity cost snapshot (including the current TAF pause), a separate signal-to-paper intent boundary and a default-off combined five-minute fill/signal/handoff command. Duplicate/restarted handoffs preserve one order/reservation; later observations supply fills; exits can reprice and fill on the next day without a fabricated opening baseline. Final PostgreSQL **527 passed / 3,791 assertions, 1 existing PHP-FPM environment skip**; SQLite **495 passed / 3,486 assertions, 33 skips** (528 total each). Focused new PostgreSQL tests passed **16 / 95 assertions**, including a three-worker handoff race. Composer validation, changed-file Pint, frontend build and diff checks passed. Initial decimal-format/UI-test/fixture-helper failures and a SQLite expiry comparison regression were corrected. Migration `000024` adds two encrypted evidence tables and widens four paper timestamps; tested only in the guarded test database, no backfill or runtime migration/deployment/enablement. The preceding signal migration is also pending in runtime. No live broker/provider/model call or brokerage mutation; only read-only public fee research. No browser visual review or populated restore of the new records. Fractional LIMIT support, new-day held-portfolio entry baselines, full-universe quote cadence and replay remain open, so combined sizing/handoff acceptance and M5 remain partial. [Evidence, sources and exact limits](M5-SIGNAL-PAPER-HANDOFF-EVIDENCE.md). Next: opening valuations, batched collection, fractional contract verification and replay before controlled forward paper activation. M6 remains unstarted.

Opening-reference/collection follow-up, October 19: owner deployment **`80225da`** was verified with migrations `000023`/`000024` applied as batch 10, healthy readiness/doctor, $500 cash/no paper positions, no signal execution policy and disabled signal/paper/AI/live-write gates. This session then added separate default-off opening-minute bid valuations and a bounded full-universe collector with holdings priority, oldest-observation rotation, shared-session batched quotes, preserved quote times, budget/backoff and old-job suppression. Submission rechecks the opening baseline without trusting the candidate order itself. Additive migration `000025` adds one encrypted immutable table; no backfill, runtime migration, deployment, new feed, private configuration change or execution enablement. Final PostgreSQL **539 passed / 3,844 assertions, 1 existing PHP-FPM environment skip**; SQLite **506 passed / 3,531 assertions, 34 skips** (540 total each), including a three-worker valuation race. Composer validation, changed-file Pint and diff checks passed; no frontend assets changed. Fixture/command-registration mistakes were corrected. Two overlapping PostgreSQL test invocations interfered only in the dedicated test database; they were stopped and the final PostgreSQL suite ran alone successfully. Saved broker schemas do not establish fractional LIMIT permission/precision; no review/submission tool was invoked. Live cadence/opening acquisition, fractional verification, point-in-time replay/parameter confirmation, populated restore of the new record and controlled forward paper evaluation remain outstanding. [Exact scope and evidence](M5-OPENING-AND-BATCH-COLLECTION-EVIDENCE.md). M5 remains partial; M6 unstarted.

Replay, fractional contract and measured cadence, October 19: read-only order-tool metadata establishes that Robinhood allows fractional quantities only on regular-hours market orders (up to 6 decimals); fractional LIMIT orders are unsupported. `RobinhoodOrderContract` records it, and new execution versions can no longer request fractional limits. Added a retrospective daily replay (`mcp:strategy-replay`, additive migration `000026`) reusing the live profile/signal/sizing/cost classes, with stated limitations. On real data (2023-07 to 2026-10, 25 nominating symbols) it returned +4.64% at $500 (909 setups unaffordable in whole shares) and +26.35% at $10,000 (max drawdown 11.8%), against SPY +72.32% (max drawdown 19.0%); wider stops did not close the gap. Added `mcp:cadence-report`. The runtime's real 2026-10-19 session measured 77/78 slots, a median 45-minute per-symbol refresh under the old collector, and quote age at retrieval median 4.5 s / p95 15.5 s. Full SQLite **515 passed / 3,588 assertions, 34 skips**; PostgreSQL **548 passed / 3,901 assertions, 1 existing skip**. No deployment, runtime migration, settings change, order or order review. [Evidence](M5-REPLAY-FRACTIONAL-CADENCE-EVIDENCE.md). Owner decisions: fractional market orders, and strategy parameters given the replay. Next: deploy and enable batch collection and measure a full session.

Replay corrections, October 20: `daily_replay_v2` fixes all three review findings. Opening exits precede opening entries and then intraday entries; intraday and entry-day stops cannot recycle cash or position capacity within that session. Equity is recomputed before each entry using opening marks, realized opening sales and prior entry fees. Explicit New York calendar-year window boundaries exclude warm-up trades/performance and bind the requested period into the fingerprint. Nine regression tests were added; five failed against v1 before the fix. Focused PostgreSQL **16 tests / 72 assertions** passed. Full SQLite **524 passed / 3,622 assertions, 34 skips**; PostgreSQL **557 passed / 3,935 assertions, 1 existing PHP-FPM environment skip** (558 total each). Composer validation, changed-file Pint and diff checks passed; no frontend assets changed. No migration/backfill, real provider call, runtime change, deployment, parameter change or execution activation. The October 19 v1 return/sensitivity figures above are superseded and must not support parameter decisions. Next within M5: rerun the corrected real-data replay, then continue cadence and forward-paper acceptance. [Evidence and daily-bar limits](M5-REPLAY-FRACTIONAL-CADENCE-EVIDENCE.md). M5 remains partial; M6 unstarted.

Corrected real-data replay, October 20: owner-authorized `daily_replay_v2` run on one cached complete Alpaca split-adjusted SIP snapshot for the latest stored nominating revision (314, 23 symbols) over **2023-10-20–2026-10-19, 751 sessions**. Three read-only HTTP requests returned 1,027 bars per symbol including SPY/warm-up in 2.289 seconds; each balance took about 34.5 seconds. **$500 → $525.74 (+5.1480%, 6.1421% max daily-mark drawdown, 41 closed trades)**; **$10,000 → $12,421.68 (+24.2168%, 10.4486% drawdown, 182 closed trades and two open positions)**. SPY price buy-and-hold +79.9333%, equal-weight current universe +78.3926%; no benchmark costs/dividends. Current fee assumptions are applied across history, not reconstructed historical rates. The earlier v1 run had 25 symbols and a different period, so changes cannot be attributed solely to fixes. Parameters and policies remain unchanged. Full private input/trade/curve artifacts plus source/snapshot hashes were saved, with a [machine-readable report](M5-REPLAY-V2-2026-10-20.json). Independent exact-decimal P&L/final-equity, trade-count, snapshot and window checks passed. Sandbox network failure and an initial local runner path error were corrected before successful acquisition; no incomplete data was used. No application-code changes in this rerun; the preceding full-suite results still apply. No database write, migration/backfill, runtime configuration/deployment, watchlist edit, model call, order or activation. Next: owner parameter review and measured cadence/controlled forward paper acceptance. Current-watchlist selection and daily-bar timing limitations remain; this is not point-in-time walk-forward or forward-paper acceptance. [Full evidence](M5-REPLAY-FRACTIONAL-CADENCE-EVIDENCE.md). M5 stays partial; M6 unstarted.

Deployment recovery, October 20 local time: after the owner's encrypted backup and failed `--migrate` attempt, verified neither pending migration had applied, the runtime checkout was already `51392ea`, and readiness still passed. The operator-owned `0600` migration file and schema-owner connection passed explicit-path pretend review; the pasted invocation omitted the path export. Completed deployment at exact `51392ea` with the path set only for that command. Additive migrations `000025`/`000026` applied as batch 11 in verified `postgres` / `mcp_trading`, owner `admin`; no backfill. Doctor, `/ready`, no pending migrations and restricted-role reads of both new empty tables passed. No code change or dependency upgrade; no full PHPUnit rerun for this operational recovery (prior release verification remains applicable). Composer validation and documentation diff checks passed. No policy/private settings or execution activation: batch collection/opening valuations/signals/handoff/fills/AI/live writes remain off. Next: enable read-only batch collection and measure regular-session cadence, then controlled forward paper acceptance; M5 partial, M6 unstarted. [Recovery and corrected invocation](MAC-SETUP-AND-OPERATIONS.md#october-20-deployment-recovery).

Read-only batch activation, October 20 local time: at the owner's explicit request, enabled only runtime `MCP_PAPER_BATCH_COLLECTION_ENABLED` and `MCP_PAPER_SESSION_VALUATIONS_ENABLED` on deployed `51392ea`. Preserved the prior private environment, verified no other setting changed, recached configuration, restarted FPM and signaled queue restarts. Doctor, `/ready`, runtime service recovery, new scheduler selection and off-session scheduled skip passed. Two bounded manual after-close cycles selected/recorded all 32 symbols in **48.874 / 54.807 seconds**; start spacing **308.527 seconds**, per-symbol refresh median **311.043 seconds**, p95 **314.227 seconds**. No backoff or budget stop. Both recorded **zero complete base quote observations**: a separate read-only broker diagnostic found stale mixed quote batches; incomplete rows are unknown, not usable coverage. No thresholds were relaxed. $500 cash, $0 reserved, zero paper orders/positions and ledger version 1 were unchanged; no opening valuation was fabricated after close. Signals, handoff, fills, AI and brokerage writes stayed false. Last completed regular-session baseline under the old collector: 365 observations, 32 symbols, 73/78 slots, median per-symbol refresh 34.287 minutes. These manual samples do not establish unattended regular-session cadence or freshness. Full October 21 regular-session measurement (08:30–15:00 Central) remains open, along with controlled forward paper acceptance. Evidence is private runtime `storage/app/private/cadence/activation-2026-10-20/`; [operator notes and command](MAC-SETUP-AND-OPERATIONS.md#october-20-read-only-batch-activation). Composer validation and documentation diff checks passed. No source-code/dependency/frontend/migration change, full PHPUnit rerun or brokerage mutation for this operational activation. M5 partial, M6 unstarted.

Historical quote trial, October 20 Central: added default-off manual `mcp:intraday-replay`, strict historical SIP sampling with nanosecond cutoffs/share units, raw pre-session profiles with unsupported action exclusion, and a quote mode of the existing replay engine. Shared unchanged forward bid/ask fill math via `PaperFillPrice`; no second-language engine, model loop or broker order call. Scope is one completed session, up to two explicit research symbols, five-minute decisions/old-order fills and valuation-only final marks; limits, partial liquidity, reservations, cash/sleeve/risk/daily-loss caps and missing marks are preserved. The new archive mode reuses migration `000026`; no new migration/backfill. Real October 20 CRM/MSFT session: **166 read-only requests / 22.487 seconds**, 79 sampled times, **154/158 usable quote samples**. At $500 there were no orders (four triggered evaluations sized zero); at $10,000 one fill left an open position and marked equity **$9,994.78**, with no closed trades. Both use the same cached inputs; independent exact cash/inventory/equity, price/size, source chronology and snapshot checks passed. This is research, not an edge or forward-paper acceptance. Full PostgreSQL **571 passed / 4,010 assertions, 1 existing PHP-FPM environment skip**; SQLite **538 passed / 3,697 assertions, 34 skips** (572 total each). Composer validation, changed-file Pint and diff checks passed; installed dependencies/lockfiles and frontend assets unchanged. Initial DST fixture and HTTP-fake isolation failures were corrected. No runtime deployment/private configuration change, real paper order/position/balance change, brokerage mutation or migration; runtime remains `51392ea` with batch/valuations on and signals/handoff/fills/AI/live writes off. [Source, results and reproduction](M5-INTRADAY-REPLAY-EVIDENCE.md), [machine-readable report](M5-INTRADAY-REPLAY-2026-10-20.json). Next: multi-session historical carrying with dated earnings/universe/action evidence, owner order-policy review and regular-session/controlled forward-paper checks in parallel. M5 partial; M6 unstarted.

Multi-session research and experiment register, October 20 Central: added `intraday_quotes_multisession_v1` using the existing quote replay step, default-off manual CLI with two to five consecutive full sessions and the existing encrypted archive. Cash/shares, pinned ATR/costs, monotonic trails, holding age, cooldown and exit latches carry; DAY remainders expire, prior completed bars refresh profiles, and per-session opening equity plus a latched daily-loss pause gate entries. Missing opening marks never gate exits. Observed dividend ex-dates in the window and unknown ex-dates reject the scenario rather than inventing entitlements. The [experiment register](STRATEGY-EXPERIMENTS.md) now records hypotheses, fixed comparisons, inconclusive findings and superseded v1 daily evidence. Actual CRM/MSFT October 19–20 inputs: **166 new read-only requests / 24.365 seconds**, prior October 20 snapshot reused byte for byte, **310/316 usable quote samples**. $500: no orders; $10,000: one buy, zero closed trades, one terminal open position, equity **$9,994.778255**. No real position crossed the first close, so real overnight carry remains unexercised; synthetic tests cover overnight stops, partial buy expiry, completed-close trailing/holding updates, unknown opening marks, loss-baseline reset and a loss pause that survives price recovery after partial execution. No edge or parameter change is claimed. Independent exact accounting, chronology, limits/sizes, liquidity and fingerprint checks passed; two cached repetitions matched exactly. Original single-session outcomes also reproduced with archived original source. Final full PostgreSQL **581 passed / 4,064 assertions, 1 existing PHP-FPM environment skip**; SQLite **548 passed / 3,751 assertions, 34 skips** (582 tests each). An initial synthetic opening quote fell before the open and was correctly rejected; the fixture was corrected to sample at the open. Composer validation, changed-file Pint and diff checks passed. No migration/backfill, dependency/frontend change, deployment, runtime private-setting change, policy application, forward-ledger write or brokerage mutation. [Method and limitations](M5-MULTISESSION-REPLAY-EVIDENCE.md), [aggregate report](M5-MULTISESSION-REPLAY-2026-10-20.json). Next: a predeclared broader evaluation with dated earnings/universe and adequate opening evidence, completed trades, regular-session cadence and controlled forward-paper checks. Broad walk-forward acceptance stays unchecked; M5 partial, M6 unstarted.

Durable experiment runner, October 20 Central: added default-off `mcp:experiment start/report/resume` and maintained PHP definition, orchestration, comparison and independent accounting-verification classes. The authoritative DB queue checkpoints each session, each verified variant and the final report; continuation/status/evidence commits are atomic. Frozen owner settings, full parameters, source/process signatures and dataset hashes prevent silent rule drift. Definitions support 1–2 symbols, 2–20 consecutive completed sessions and up to eight bounded variants; the original five-session replay API remains bounded. Completed input datasets can be reused without HTTP for rebuilt rules, with reference deltas withheld for mismatched capital/settings. An isolated `experiments` worker/LaunchAgent template leaves monitoring capacity separate. Three PostgreSQL start processes produced one experiment/job and three concurrent workers committed one session; source/gate/auth changes, queue rollback, stale/expired claims, bounded rate-limit retries, preserved failure history, restart/cache reuse and tampered accounting are covered. Additive two-table migration `000027` tested only in the guarded test database, no backfill. Final full-suite totals: PostgreSQL **598 passed / 4,165 assertions, 1 existing PHP-FPM environment skip**; SQLite **564 passed / 3,837 assertions, 35 skips** (599 total each). The maintained verifier also passed both frozen real two-session results offline (158 frames each, zero/one fills), without refetching data or rewriting evidence. Composer validation, Pint, shell syntax, experiment plist validation and diff checks passed; no dependency/frontend changes. Initial fixture assumptions and a PostgreSQL CHECK null-identity hole were corrected before final verification. No runtime deployment, migration, configuration/credential change, live provider call, forward-ledger mutation, LLM API call or brokerage action. The real queued runtime/LaunchAgent end-to-end and twenty-session provider endurance remain untested. [Callable contracts, evidence and limitations](M5-EXPERIMENT-RUNNER-EVIDENCE.md), [example specification](examples/strategy-experiment.json), [operator procedure](MAC-SETUP-AND-OPERATIONS.md#durable-historical-experiments-source-only). Next: deploy/enable the reviewed research runner and submit a predefined experiment; M5 strategy/forward acceptance remains partial, M6 unstarted.

Experiment-runner deployment/activation, October 21 approximately 07:05–07:07 Central: verified the owner-deployed checkout was `5b59abf` with only `000027` pending. Operator-owned private credentials and owner/target passed explicit-path pretend review; completed deployment with the credential path scoped to that command. Migration applied as batch 12 in verified `postgres` / `mcp_trading`; restricted-role reads, doctor, no pending migrations and `/ready` passed. Backed up the private environment and changed only historical experiment/replay flags; refreshed cached config/FPM and queue workers. Installed and bootstrapped only the new experiment LaunchAgent from the deployed template; plist validation passed and launchd reports the correct database queue worker running with one start/no exit. Before/after checks preserve $500 cash, $0 reserved, ledger version 1, zero paper orders/positions and disabled signals/handoff/fills/AI/legacy/live writes. Both research tables and the experiment queue remain empty: no experiment, provider/model request or brokerage mutation was initiated. No source/dependency/frontend change or full PHPUnit rerun for this operational activation; the release's 599-test implementation verification remains applicable. Private redacted evidence is runtime `runtime/experiment-activation-2026-10-21/`; [operator record and corrected deployment invocation](MAC-SETUP-AND-OPERATIONS.md#october-21-experiment-runner-deployment-and-activation). Next: run the predefined queued historical trial; strategy evidence, regular-session cadence and controlled forward-paper acceptance remain M5 work. M6 unstarted.

Experiment interface source increment, October 21: added authenticated start/resume/history/report and completed-dataset reuse controls over the existing durable runner, plus scoped variant comparisons and paginated simulated trade/position and order-intent tables. Exact-decimal weighted fill prices, partial sales/reentries, fees, pending exit intents and missing terminal marks are covered; open stops use recorded state and no projected profit target is fabricated. CSRF, stale account context, operator isolation, idempotency, disabled gates, checkpoint integrity and escaped untrusted text are verified. Full PostgreSQL **609 passed / 4,281 assertions, 1 existing environment skip**; SQLite **575 passed / 3,953 assertions, 35 expected skips** (610 total each). Composer, changed-file Pint, frontend build and diff checks passed; synthetic desktop browser review covered the form, comparison and trade tables. No migration, runtime deployment/configuration change, real experiment/provider request, forward-ledger mutation or brokerage action. [Interface evidence](M5-EXPERIMENT-UI-EVIDENCE.md), [operator procedure](MAC-SETUP-AND-OPERATIONS.md#experiment-controls-and-trade-tables-source-only). Next: deploy the UI and submit a predefined research comparison; M5 acceptance remains partial, M6 unstarted.

Research variants and fractional decision, October 21: the owner chose fractional shares, which under the reviewed contract means guarded regular-hours market orders. Added shared research bounds (`ResearchVariants`), close-below-50-day exit and market-filter switches plus a bounded filter length, a 6-decimal sizer scale with the $1 minimum, `daily_replay_v3` with `order_mode=fractional_market` (5 bp default market slippage), `mcp:strategy-replay --variant` and the new Experiments page fields. Live parameters, owner settings and the forward paper path are unchanged (whole-share limit orders). Pre-registered DAILY-003 on DAILY-002's 23 symbols, with a reserved holdout:
- **Fractional sizing:** made $500 tradable (zero-size skips 472→69; trades 24→110 in discovery), tracking the $10,000 whole-share account.
- **Rule variants:** none qualifies. Removing the 50-day exit failed the holdout, the 100-session filter failed $10,000 discovery, and removing the market filter passed both periods but was rejected by a 2021–2023 bear check.

Parameters unchanged.

The owner clarified the account's purpose: a $500, high-return satellite; long-term core investing is separate, and this app does not read that watchlist. Added bounded research risk profiles (`risk_per_trade_pct` up to 3, `max_position_pct` up to 50, `max_open_positions`). Pre-registered DAILY-004 at $500 with fractional orders:
- **Both profiles qualify:** moderate (2%/35%/5) and aggressive (3%/50%/3) beat current in all three periods, 2021–2026.
- **Moderate is the better balance:** +2.06% / +33.48% / +8.25% against current −4.50% / +16.82% / +3.28%.
- **Buy-and-hold:** none matches SPY or QQQ in the rising periods.

Applying a larger profile needs an owner decision and a change to the settings code bounds. Full SQLite **589 passed / 4,044 assertions, 35 skips**; PostgreSQL **623 passed / 4,372 assertions, 1 existing skip** (624 total each). Composer, changed-file Pint and diff checks passed; no migration or frontend build needed. No deployment, runtime setting, ledger write, model call or brokerage action. [Evidence](M5-RESEARCH-VARIANTS-EVIDENCE.md), [DAILY-003](M5-DAILY-003-2026-10-21.json) and [DAILY-004](M5-DAILY-004-2026-10-21.json) reports. Next: the forward-paper fractional path (market-order fills with the submission-time price guard, a per-symbol fractional-eligibility source, an owner-applied settings version). M5 partial; M6 unstarted.

Fractional forward-paper path, October 22 (source only):
- **Order type from owner versions:** an owner-applied execution version may now select regular-hours market orders. Signal settings may allow fractional shares only on top of that, with at least 5 bp slippage; risk limits are unchanged.
- **Fractional eligibility:** taken per symbol from Robinhood's `fractional_tradability` in the same fresh tradability read.
- **Market buys:** sized to 6 decimals with the $1 minimum and bounded at the profile's maximum entry plus slippage. They are rechecked at submission (eligibility spread, entry rule, explicit price guard, session baseline, loss pause, external-order pause, limits) and fill immediately against the guarded quote.
- **Market exits:** no price floor. A fraction that is no longer fractional-tradable is recorded, not sold.
- **Limit mode:** unchanged.

Full SQLite **599 passed / 4,108 assertions, 35 skips**; PostgreSQL **633 passed / 4,436 assertions, 1 existing skip** (634 total each). Signal-settings refusals now show their reason on the Control Center form instead of a bare 422 page. Composer, Pint and diff checks passed; no migration, no frontend asset change. No deployment, runtime setting, ledger write, model call or brokerage action. Expected gap to measure first: the signal cycle runs after a market cycle that took about 49–55 s for 32 symbols, against a 20 s quote-age limit, so early-read symbols may be unavailable at evaluation. [Evidence and activation steps](M5-FRACTIONAL-MARKET-PAPER-EVIDENCE.md). Next: owner activation, controlled forward paper and the completed-session cadence report. M5 partial; M6 unstarted.

Batch evaluation and intraday warm-up, October 22 (source only): the combined forward-paper cycle now owns collection when all relevant gates are on and evaluates persisted symbol batches before the next read. Signal cycles accumulate immutable per-symbol outcomes under connection/portfolio locks, with actual per-signal cutoff evidence and duplicate-worker protection; removed unheld symbols cannot delay held-symbol evaluation. A new default-off background warm-up repairs reference/SEC evidence and profiles for missing/stale nominated, data-only and held symbols, at most three per pass with a stage budget, overlap lock and retry throttle. Shared benchmark data is reused; unknown evidence remains unknown. Full PostgreSQL **642 passed / 4,497 assertions, 1 existing environment skip**; SQLite **607 passed / 4,160 assertions, 36 PostgreSQL-only skips** (643 total each). Composer/Pint/syntax/diff checks passed; no frontend assets or migration. Source remains undeployed; cached runtime `0ee4894` forward-paper gates were only read, with brokerage/AI gates disabled. A separate one-time read-only cadence capture is installed for **October 22 at 15:05 Central**, still pending at completion; no result or latency improvement is claimed from runtime yet. No runtime trading configuration, ledger, broker mutation or live provider test. [Evidence and deployment steps](M5-INTRADAY-COLLECTION-EVIDENCE.md). Next: deploy/enable warm-up, inspect the completed baseline, then compare post-change forward-paper freshness and readiness. M5 partial; M6 unstarted.

Visual paper dashboard, October 22 (source only): added authenticated `/mcp/paper` with exact virtual ledger totals, verified stored-opening equity chart, current positions/stops, weighted order/fill history, session evaluations/blocker bars, cadence health and current listing/history/SEC/profile readiness. Date/ticker/state filters and independent pagination are validated; current values and historical tables are labeled separately. Missing marks/valuations stay unknown, data gaps break the chart, and historical experiments/broker holdings remain separate. PostgreSQL uses a coherent read-only transaction; GET has no collection, signal, fill or policy effect. Full PostgreSQL **653 passed / 4,606 assertions, 1 existing environment skip**; SQLite **617 passed / 4,261 assertions, 37 PostgreSQL-only skips** (654 total each). Composer/Pint/build/diff checks and synthetic desktop/390px phone review passed. No migration, dependency, computation-source, runtime deployment/configuration or trading change. Existing operational documentation changes were preserved. [Evidence](M5-PAPER-DASHBOARD-EVIDENCE.md), [usage after deployment](MAC-SETUP-AND-OPERATIONS.md#visual-paper-trading-dashboard-october-22-source-increment). Next: deploy the read-only page and repair/verify background warm-up; forward-paper acceptance remains partial and M6 unstarted.

Quote/book consistency follow-up, October 23 (source only): investigated CRWD signal 1553/input 6215, where quote bid `247.00` and separately observed book bid `247.04` correctly prevented paper handoff. Collection now permits one exact-symbol quote refresh after a mismatch, within the existing session and read budget, preserving the original quote/status/error. Exact bid/ask equality, freshness, share semantics and all other gates remain required; a continuing mismatch stays blocked. Focused SQLite **34 tests / 250 assertions**, all passed. Complete SQLite **673 passed / 41 skips, 4,630 assertions**; PostgreSQL **713 passed / 1 existing environment skip, 5,008 assertions** (714 total each). Composer validation, scoped Pint and diff whitespace checks passed. No migration, dependency/frontend change, deployment, runtime setting, paper ledger write or broker mutation. Extra provider-read cost and live match-rate improvement remain unmeasured. M5 remains partial; next is reviewed deployment and forward-paper observation, with M6 unstarted. [Evidence](M5-QUOTE-BOOK-REFRESH-EVIDENCE.md).

Deployment follow-up, October 23: owner authorized commit/deploy of the isolated quote/book fix `d5cb58b`. Clean-release SQLite **648 passed / 40 skips, 4,441 assertions**; PostgreSQL **688 passed / 5,014 assertions**. Deployment completed with no pending migration; runtime doctor, readiness 200, auth redirect 302 and private-file denial 403 passed. Runtime environment hash and existing trading gates are unchanged, with all live-write gates false. Scheduled CRWD input 6538 at 15:10:51 UTC confirms a completed refresh recovered an exact book match (4 bid shares / 60 ask shares); input 6569 at 15:15:21 UTC confirms continued mismatch remains blocked. Sustained match-rate/cost measurement remains pending. [Deployment evidence](M5-QUOTE-BOOK-REFRESH-EVIDENCE.md#owner-authorized-deployment--october-23).

October 25 read-only Friday review: CRWD paper order 1/fill 2 holds `0.201128` shares at `$250.125`, basis `$50.307141`, virtual cash `$449.692859`, initial/last trailing stop `$225.39944286`; exact-decimal ledger/stop reconciliation passed. The fill preceded deployment. Friday observations matched quote/book 24.9% before versus 78.8% after deployment (different windows/universe); 815 recoveries required 1,144 completed extra quote reads. Post-deployment evaluation source freshness was 93.5% within 20 s versus 95.7% before; full-day cadence was 76/78 cycles, with 13:25 and 14:30 Central missing. No errors were recorded in refresh/execution/reference payloads; provider-wide rate limits/billing were not established. New complete PLTR/ELV reference evidence arrived Sunday, so Friday's missing-evidence outcomes are historical. Sunday entry gate was stale order-history evidence with zero unreviewed external orders. All live-write flags remain false. No code/assets, migration, deployment, runtime mutation or manually triggered collection/evaluation; no PHPUnit/build rerun for this evidence-only review. M5 remains partial. Next: quote-age/cycle-gap diagnosis, current-profile verification and TMO/ELV action reconciliation. [Measured review and limitations](M5-OCT23-FORWARD-PAPER-REVIEW.md).

October 25 source follow-up: read-only timestamp diagnosis found 50 of Friday's 125 late post-deployment evaluations aged out after recording while waiting for their quote batch; 75 were already stale when recorded. The combined cycle now evaluates each persisted symbol before the next gather while preserving quote batching, one MCP session, exact matching, budget/backoff and immutable retry/locking rules. Scheduler logs explain both missing slots: startup at 18:24:59 and 19:29:59 UTC selected events before the due minutes, then elapsed scheduling next ran at 18:26:01 / 19:31:01. The scheduler template now uses wildcard wall-clock `StartCalendarInterval`; the installed agent is unchanged. Focused SQLite/PostgreSQL **18 tests / 189 assertions** each passed. Full SQLite **675 passed / 41 skips, 4,655 assertions**; PostgreSQL **715 passed / one existing environment skip, 5,033 assertions** (716 total). Composer, scoped Pint, plist syntax and whitespace checks passed. No migration, assets, dependency, commit, deployment, runtime setting or trading mutation. Next: reviewed deployment plus scheduler-only plist reload, followed by measured cadence/freshness; TMO/ELV action reconciliation remains. M5 partial; M6 unstarted. [Cause, fix and verification](M5-SYMBOL-EVALUATION-AND-SCHEDULER-EVIDENCE.md).

October 25 deployment follow-up: owner authorized commit/deploy of **`3012873`** and separately approved the pre-existing pending crypto migration `000029` after its owner-scoped dry run. Fresh encrypted backup/isolated restore verified **91 tables / 25,183 rows**, readable encrypted columns and scratch cleanup; migration applied in **batch 14** with no remaining pending migrations. Existing four-table counts/equity contexts, virtual cash, CRWD quantity/basis, order/fill counts, environment hash and trading flags verified unchanged; new instrument-policy table is owner-owned with runtime privileges and zero policies. Runtime doctor, readiness 200, authentication redirect 302 and private-file denial 403 passed. Scheduler-only timing-key replacement preserves all other installed plist fields; observed starts at 21:14:05 and 21:15:03 UTC confirm consecutive wall-clock firing. All live writes, crypto collection/evaluation and AI decisions/research remain disabled. No manual paper collection/evaluation or brokerage mutation. Full-session cadence/freshness verification awaits equities reopening; M5 and crypto C2 remain partial, M6 unstarted. [Deployment evidence](M5-SYMBOL-EVALUATION-AND-SCHEDULER-EVIDENCE.md#owner-authorized-deployment--october-25).

October 25 M5 research follow-up (source only): historical quote replay now accepts the existing applied fractional-market policy, sharing the forward sizing/bounds/fill math, own-submission quote timing, six-decimal quantities and adverse slippage floor. Independent accounting v2 checks fractional fills, source timing and shared displayed liquidity. Cost validation now uses exchange-local dates at the October boundary; source fingerprints include shared price bounds and the reviewed fractional contract. Owner-requested QUOTE-004 rejected CRWD's unsupported July split before quote acquisition; QUOTE-004B separately registers the 17-session CRM/MSFT extension without changing rules or policy. The retained B trial exposed missing opening baselines on 16 later sessions. A data-only +30-second opening observation and unchanged-order/fill guard correct acquisition without relaxing freshness or using late marks; the dataset contract advances to v2. Separately registered QUOTE-004C completed 17 sessions with 17 opening baselines, two buys, zero exits/closed trades, $502.01052279389 final equity (+0.4021%) and 1.2742% observed drawdown; no edge established. Final full SQLite **684 passed / 41 skips, 4,708 assertions**; PostgreSQL **724 passed / one existing environment skip, 5,086 assertions** (725 total each); Composer, frontend build, scoped Pint and diff checks passed. No migration, backfill, deployment, runtime setting, forward-paper ledger or brokerage mutation. Full-window results and limitations are recorded in [fractional quote evidence](M5-FRACTIONAL-QUOTE-REPLAY-EVIDENCE.md). M5 remains partial; next is forward-paper acceptance and reviewed research deployment; M6 remains unstarted.

## M6 — Controlled execution, separately enabled

October 29 submission receipts deployed `5f1dcf8`, nullable migration `000038` batch 22; readiness healthy. Validated direct responses bind broker IDs independently of the echoed reference, retaining both keys/terms encrypted. Lost-response/no-retry behavior stays strict; history-before-response races preserve unrelated external cases. Full PostgreSQL 871 tests / 6,255 assertions / one skip; SQLite 871 / 5,281 / 117 skips; Composer/Pint/build/whitespace and encrypted 106-table restore pass. No ownership backfill, policy or approval change. Subsequent authenticated PSX owner link verified filled exactly once, managed exit context, zero blocking dispatches and no external-order pause. Future live receipts are not yet observed. [Details](M6-SUBMISSION-RECEIPTS.md). M6 remains partial; ordinary observation and recovery/cancellation acceptance remain next.

October 28 reconciliation repair deployed `1532adf` (preserved in separately advanced runtime `1a6c864`): unresolved dispatches stay visible in dashboard/health independently of the latest cycle. Owner linking reconciles fresh stored outcomes/fills; stale evidence keeps submissions blocked. Authenticated CRWD recovery verified filled exactly once, zero blocking dispatches, managed exits and automatic health `ok`. Full PostgreSQL 864 total / 6,172 assertions / one skip; SQLite 864 total / 5,246 assertions / 114 skips; Composer/Pint/build/diff and encrypted 106-table restore pass. No migration, risk/approval change or relaxed reference matching. [Incident, tests and rollout](M6-ORDER-RECONCILIATION-REPAIR.md). M6 remains partial; scheduled observation and existing recovery/cancellation acceptance remain next.

October 26 native rollout correction: original `01a80f5` background worker was terminated by scheduler process-group cleanup at its first read, with zero intents. Stopped automation, confirmed no worker, marked only its interrupted read/cycle failed and cleared its abandoned locks. Added `AbandonProcessGroup=true` to installed/template scheduler; native file-only negative/positive control reproduced and fixed child lifetime, deployment guard 2/16 and plist lint passed. Deployed `656fc2f`; resumed activation v3 at 16:15:24 UTC (policy v1 / controls v4). The ordinary 16:16 run survived the parent, completed reconciliation and recorded live evaluations. [Incident, evidence and actual operation](M6-AUTOMATIC-EXECUTION-EVIDENCE.md#native-scheduler-lifetime-correction). No manual live cycle or order was used as a test.

First corrected scheduled cycle completed 16:18:11 UTC: **16 live evaluations, zero submission attempts/intents**. At 16:18:43 engine/write/account switches were on, checkpoint/activation checks passed and readiness was 200. Deployed Stop/Pause panel rendering verified. No actual fill or profitable strategy is established; next is genuine scheduled admission/fill observation and outstanding cancellation/recovery/hosting acceptance.

October 26 owner-authorized rollout: committed/deployed `01a80f5`, reviewed additive migration `000034` applied after encrypted backup and successful 102-table / 31,514-row isolated restore drill. Runtime engine/write flags true; automatic activation v1 at 16:04:06 UTC pins saved policy v1 and releases setup stop (controls v2). Owner confirmed sole execution; policy/approval settings unchanged. Readiness 200, recovery/activation checks pass, Stop/Pause panel renders. The first normal scheduled run started at 16:06:06 UTC; no manual live cycle or broker mutation was used as a test. [Actual rollout and operation record](M6-AUTOMATIC-EXECUTION-EVIDENCE.md#owner-authorized-deployment-and-activation). M6 acceptance remains partial until genuine outcomes and the remaining operational limitations are addressed.

October 26 automatic-execution increment: owner explicitly requested automatic orders/live-write activation and a UI stop, and confirmed sole-executor cutover. Added background five-minute reconcile-first orchestration, shared batch collection/rules with independent live position state, immutable per-policy/account activation, durable per-account slot dedupe and one attempt/slot, last-boundary activation checks, prominent account-scoped Stop/Pause controls, activation/stop checkpointing and overdue-cycle health. Migration `000034` adds two audit tables without financial backfill. Full SQLite **716 passed / 110 skips, 4,991 assertions**; PostgreSQL **825 passed / one environment skip, 5,882 assertions** (826 total each); final scheduler/automation/restore **17 / 142**, Composer/Pint/build/diff checks passed. Runtime writes were explicitly enabled with emergency disable held during implementation. [Detailed evidence and deployment record](M6-AUTOMATIC-EXECUTION-EVIDENCE.md). No live broker mutation was used as a test. M6 remains partial pending genuine broker-confirmed operation and the documented cancellation/recovery/hosting limitations.

- [x] Bounded scheduled live cycle and explicit account activation; one attempt/slot, restart/stop/policy fencing and shared deterministic live entries/exits.
- [x] Prominent authenticated UI full stop and buy pause, CSRF/account scoping, no stop throttle dependency; activation rollback and health tests.

October 26 operator follow-up, 14:51–14:52 UTC: verified owner-deployed `672a34b` and readiness 200. Configured the previously unset private recovery path, preserving a private environment backup; refreshed config/workers/FPM and successfully initialized the first-use checkpoint with writes false and zero intents. Recovery verification and fresh account eligibility passed. No migration, order intent, live policy, approval-setting change or real trade. [Deployment/provisioning evidence](M6-RECOVERY-TEST-EVIDENCE.md#owner-deployment-and-first-use-provisioning). Next is explicit owner live policy and matching broker approval mode; M6 remains partial.

October 26 recovery safeguard source follow-up: `ExecutionRecoveryFence` independently persists the latest claim key/fingerprint/token/count outside database backups, flushing/syncing it before the claim commits. Claims and the post-preview boundary refuse a missing, invalid or mismatched checkpoint. Real encrypted restores taken before intents, while staged and while in flight cannot resend through the fake gateway. First-use `mcp:execution-fence --initialize` requires operator ownership, writes disabled and no intents; it never resets existing state. Full SQLite **716 passed / 97 skips, 4,958 assertions**; PostgreSQL **812 passed / one existing environment skip, 5,761 assertions** (813 total each). Composer, scoped Pint and whitespace checks passed. No migration, frontend change, runtime provisioning/deployment or brokerage mutation. [Evidence, final verification and recovery limits](M6-RECOVERY-TEST-EVIDENCE.md). Same-Mac rollback detection is implemented; disaster reconstruction/rearm is deliberately unavailable and remains blocked without authoritative records. M6 remains partial.

October 26 deployment/recovery follow-up: verified runtime `66b3a93`, no pending migrations and readiness 200. After the owner enabled account-eligibility reads and live-exit evaluations, refreshed stale cached configuration and workers/FPM; both flags now true and brokerage writes false. Fresh read-only account evidence passed eligibility; the broker reported approval disabled, and no live policy was applied. Added actual read/execution-session refresh concurrency/restart tests and encrypted PostgreSQL restore tests proving restored `submitting`/`accepted` intents cannot resend or permit another account claim. Focused PostgreSQL **34 tests / 199 assertions**, no skips/failures; Composer, scoped Pint and diff checks passed. No production code/schema/assets changed. Restored snapshots that predate submission and still show `staged` remain an explicit recovery/release gate. [Evidence and remaining work](M6-RECOVERY-TEST-EVIDENCE.md). M6 remains partial; no real order or broker approval change.

October 26 source follow-up: owner requested the remaining submission/account/live-exit priorities. Complete local admission now reruns after preview, excluding the current claim from its own session cap. Default-off account-eligibility reads retain current authorization/contract/freshness evidence; failures deny execution without failing monitoring. The shared strategy engine reconstructs live episodes/stops from broker-confirmed app fills, retains partial/latched exits across restart, and enforces live reentry cooldown. Paper/live signals and cycles have separate source identities and a composite foreign key under additive migration `000033`, tested only in `mcp_trading_test.mcp_trading`. The manual `mcp:live-exits` evaluator is default off and never dispatches. Full SQLite **716 passed / 82 skips, 4,958 assertions**; PostgreSQL **797 passed / one existing environment skip, 5,637 assertions** (798 total each). Composer, scoped Pint and whitespace checks passed. No frontend assets changed. No runtime migration/deployment, flag change, provider request or live order. [Detailed evidence and remaining gates](M6-LIVE-EXITS-AND-SUBMISSION-EVIDENCE.md). M6 remains partial.

- [x] Re-run full admission after broker preview, with failures withdrawn before place; test policy/pause/freshness/buying-power/approval/account changes during preview.
- [x] Fresh stored account trading eligibility at claim and pre-send, independently of the local monitoring role (source only; collection defaults off).
- [x] Live exit signals from broker-confirmed app holdings in the shared rules engine, independent of paper positions and watchlist membership, with source/ledger isolation (source only; manual evaluator defaults off).

October 25: owner requested beginning implementation following discussion of a small supervised pilot. The first source increment adds immutable encrypted intents, a transactional dispatch/outbox row, shared-account PostgreSQL ownership, token fencing and conservative `submitting`/`unknown` recovery. Production submission checks always deny, including with the write flag enabled. Full SQLite **690 passed / 47 skips, 4,749 assertions**; PostgreSQL **736 passed / one existing environment skip, 5,173 assertions** (737 total each). Composer and scoped Pint passed. Migration `000030` adds four tables/two trigger functions in the test schema only; no backfill, runtime migration, deployment, flag change or broker call. M6 is now partial; the complete lifecycle, actual dispatcher, live checks, approval support and reconciliation remain open. M5 acceptance is unchanged. [Detailed evidence and remaining gates](M6-EXECUTION-JOURNAL-EVIDENCE.md).

- [x] Initial journal foundation: atomic unapproved intent/outbox creation, immutable signal provenance, exact decimal validation, one stable idempotency key, shared-account claim serialization and conservative crash states (source only; no external dispatcher).

October 25 (second increment): owner requested live policy and submission checks, then broker-confirmed outcomes, with live writes disabled and fakes/PostgreSQL only. Migration `000031` (test schema only) adds versioned live policies, owner buy-pause/emergency controls, broker order bindings, immutable outcomes and deduplicated execution fills. The always-deny stub is replaced by real local checks on broker-confirmed state. Focused SQLite **8 / 77**, focused PostgreSQL **29 / 260**; full SQLite **698 passed / 56 skips, 4,826 assertions** (754 total); full PostgreSQL **753 passed / one existing environment skip, 5,346 assertions** (754 total). No runtime migration, deployment, flag change, live policy on a real account or broker call. [Detailed evidence and remaining gates](M6-LIVE-POLICY-AND-OUTCOMES-EVIDENCE.md).

- [x] Explicit versioned owner live policy with code bounds; intents bound to its fingerprint.
- [x] Separate buy pause and full emergency disable; emergency disable withdraws a claimed-but-unsent order.
- [x] Last-boundary live checks from broker-confirmed snapshot, quote, eligibility, profile, session baseline, daily loss, sleeve/position/risk sizing and per-session cap; sells limited to app-attributed broker-held shares. Account trading eligibility was added in the October 26 source follow-up; runtime verification remains open.
- [x] Broker-confirmed outcome journal: acceptance binding, reconciliation to partial/filled/cancelled/rejected, per-execution fill dedupe, owner link/absent resolution of unknown outcomes, contradiction incidents; app-bound orders excluded from external-order detection.
- [x] Control Center owner forms for live policy, buy pause/emergency disable (one-click engage), unknown-outcome link/absence and reconciliation review; authenticated, operator-only, CSRF-protected, throttled. SQLite **702 / 56 skips**, PostgreSQL **757 / 1 skip** (758 each). No order path.
- [x] Order-tool contract reviewed (stored schemas plus a description-level `tools/list` with an empty call allowlist; order descriptions unchanged since October 19). `ref_id` proof binds app orders automatically; `approval_pending` state for broker customer approvals; documented `new`/`voided` states; read-only approval-setting operation (default off) and policy v2 `require_broker_approval` gate. Migration `000032` (test schema only). SQLite **705 / 62 skips**, PostgreSQL **766 / 1 skip** (767 each). [Evidence](M6-ORDER-CONTRACT-AND-APPROVALS-EVIDENCE.md).
- [x] Execution gateway and dispatcher: separate write session (allowlist `review_equity_order`/`place_equity_order` only, writes flag required), pinned write-schema fingerprints, review alerts withdraw, `ref_id` on place, order/approval/unknown journaling with no retry, owner-run `mcp:live-order`. Fake server and fake gateway only. SQLite **714 / 69 skips**, PostgreSQL **782 / 1 skip** (783 each). [Evidence](M6-EXECUTION-GATEWAY-EVIDENCE.md).

October 18: the owner waived M4's seven-session period and continued M5. This does not authorize M6 brokerage mutations or live-mode activation. Under the October 18 strategy/execution split, M6's execution gateway stays separate from the read gateway and accepts only signal-based orders that passed every M5 gate.

- [ ] Implement durable immutable intents and lifecycle transitions with database constraints.
- [ ] Add atomic submission ownership, per-account serialization, persisted ambiguous states, and outbox dispatch.
- [ ] Integrate actual broker preview/approval requirements and bind approvals to payload/version/expiry.
- [ ] Revalidate all live gates at the last execution boundary; support separate buy pause and full emergency disable.
- [ ] Implement broker reconciliation and execution-level deduplication, including approval-generated reference mapping.
- [ ] Require explicit owner activation and concrete policy parameters; verify old automated executors are paused.
- [ ] Conduct only the explicitly authorized small live pilot and record brokerage-confirmed results.

Mandatory fault tests: two workers claim the same intent; crash immediately before/after external request; response lost after acceptance; duplicate delivery; refresh-token race; partial fill then cancellation; policy changed while awaiting approval; expired quote; manual buy consumes funds; missing order-history page; emergency disable during queued work; restored backup contains stale intents. Every ambiguous external outcome blocks new exposure until reconciled.

Evidence: [initial journal foundation](M6-EXECUTION-JOURNAL-EVIDENCE.md); [live policy, checks and broker-confirmed outcomes](M6-LIVE-POLICY-AND-OUTCOMES-EVIDENCE.md); [order-tool contract, ref_id proof and approvals](M6-ORDER-CONTRACT-AND-APPROVALS-EVIDENCE.md); [execution gateway and dispatcher](M6-EXECUTION-GATEWAY-EVIDENCE.md); remaining M6 acceptance pending. Live authorization: none supplied by this documentation.

## Crypto track — Coinbase and Robinhood Crypto

Adopted October 22, 2026. Scope, owner decisions and effort: [crypto automation plan](CRYPTO-AUTOMATION-PLAN.md). This track authorizes no live crypto order; C7 needs separate owner authorization.

### C0 — Adoption and containment

- [x] Owner adopted the plan; AGENTS.md, the index, the implementation plan and the operator guide were amended.
- [x] Per-venue write flags `COINBASE_WRITES_ENABLED` and `ROBINHOOD_CRYPTO_WRITES_ENABLED`, default false, gate each client's `placeOrder` independently of `BROKERAGE_WRITES_ENABLED`; both test configurations pin them false.
- [x] Legacy live submission removed from `TradeExecutionService`; any non-paper `BROKER_MODE` is refused before a broker call. The approval API and `trading:approve-decision` refuse outside paper mode without changing status or queueing. Read-only legacy reconciliation is unchanged.
- [ ] Record each key's actual permissions. `broker:key-permissions` (Coinbase key-permission read; Robinhood reported as unverified, since that API documents no equivalent) is implemented and tested with fakes. Follow-up October 22: keys are now present in development `.env`, and are now also recognized by runtime configuration (presence-only follow-up). A bounded Coinbase permission GET passed: view/trade/transfer all true. Robinhood permissions remain unverified, so this combined item stays open. No write flags were enabled.

Evidence, October 22 (source only): `LegacyLiveSubmissionRetiredTest` covers live and other non-paper modes for both venues with every write flag on (no client call, no `broker_orders` row, no HTTP), approval refusal through the API and the command, the agentic flag not arming venue clients, and a source scan showing no `app/` code calls `placeOrder`. `BrokerKeyPermissionsCommandTest` covers view-only, trade-capable, incomplete-response and Robinhood cases. Composer validation and Pint passed. On the isolated C0 tree: SQLite **616 passed / 36 PostgreSQL-only skips**; PostgreSQL **652 tests / 4,532 assertions, 1 existing environment skip**. No migration, frontend asset, runtime configuration, deployment or broker call.

### C1–C7

- [x] C1 Read-only crypto market data into `mcp_trading` with provenance. Coinbase only (owner choice), public endpoints only (owner declined a key, so account/order reads are deferred to when one exists). October 22, source only: gateway, collector, reader, `crypto_data` health check, `mcp:crypto-market`, additive migration `000028`, default off; bounded live read-only gateway check passed. SQLite 645 passed / 40 PostgreSQL-only skips; PostgreSQL 685 tests / 4,751 assertions, 1 existing skip (working tree including another session's uncommitted dashboard work). Deployment follow-up: committed and deployed in `261de7e`, migration batch 13; collection remains off. [Evidence](CRYPTO-C1-MARKET-DATA-EVIDENCE.md).
- [ ] C2 Crypto eligibility, profiles, rules and costs in the shared engine. Owner inputs confirmed October 22: any coins subject to eligibility, $400 virtual cash, 5% risk per trade, 25% position cap, 3 open positions, 5% daily loss pause. Source follow-up: shared engine/records now support the crypto virtual sleeve, deterministic stored-data evaluations, precise venue sizing, versioned explicit product fees and policy/cycle concurrency. Migration `000029` is source only and evaluation defaults off. No runtime crypto policy applied; actual fee verification, held-portfolio lifecycle and C3 replay remain pending, so this acceptance item stays open. [C2 evidence](CRYPTO-C2-RULES-EVIDENCE.md). [Inputs and remaining work](CRYPTO-AUTOMATION-PLAN.md).
- [ ] C3 Candle replay and 24/7 forward paper; judge after at least 30 closed trades. October 26 lifecycle increment (source only, not deployed): scheduled `mcp:crypto-paper` cycle, simulated limit orders/fills/exits via the shared ledger and rules, UTC baseline/loss latch, open-position cap, cooldown, held-product collection, fee-tier refresh with owner review (policy contract v3), `crypto_paper` health, migration `000035`. SQLite 840 tests (728 passed / 112 PostgreSQL-only skips, 5,080 assertions); PostgreSQL 840 tests (839 passed / 1 existing skip, 5,990 assertions). Replay (shared engine `crypto_limit` mode, `mcp:crypto-replay`, `mcp:crypto-history` backfill) and the `/mcp/paper/crypto` dashboard are deployed in `b68b847` (migration `000037`, batch 21); backfill added 15,402 daily candles and replay 1 (895 days) returned −22.87% vs BTC +30.01%, profit factor 0.79, 82 trades, max drawdown 48.24% (SQLite 736 passed / 112 skips, 5,139 assertions; PostgreSQL 847 passed / 1 skip, 6,053 assertions). October 27 comparison (replay 2, six variants, two independent halves): no variant helped and stayed profitable in both halves; dropping the fast-SMA exit and five positions were worse; only lower fees helped, and zero fees still trailed BTC buy-and-hold over the full period. Strategy redesign October 27: eight pre-registered candidates over 2021–2026, none passing every pre-set rule; T4 (BTC 200-day trend with volatility target) and R1 (BTC 365-day momentum) built as regime playbooks, with the application replay matching the research after an off-by-one fix (source, pending deployment and an owner policy choice). Remaining: the observation period (at least 4 weeks and 30 closed trades) and the after-cost comparison. Deployment follow-up: committed `b54a6e4`, deployed with `000035` (batch 19) and activated October 26 (fee observation 1, policy v2, paper and fee-refresh switches on); first scheduled cycle 271 placed no order because five-minute candle revisions latched every product. Candle-settlement correction deployed in `0ec26f5` (migration `000036`, batch 20); cycle 276 at 00:15 UTC October 27 evaluated all nine liquid products normally, no order warranted (SQLite 728 passed / 112 skips, 5,084 assertions; PostgreSQL 839 passed / 1 skip, 5,994 assertions). [Evidence](CRYPTO-C3-PAPER-EVIDENCE.md).

- [ ] C4 Shared execution boundary (equals M6).
- [ ] C5 Coinbase and Robinhood Crypto limit-order adapters with M6 fault tests.
- [ ] C6 24/7 operations: wake/supervision, reconcile-first restart, overnight alerts, backup drill.
- [ ] C7 Owner-authorized small live pilot.

C2 source verification, October 22: Composer validation, Pint and diff whitespace checks passed. Complete SQLite suite: 704 tests, 4,495 assertions, 663 passed / 41 skips. Complete PostgreSQL suite: 704 tests, 4,873 assertions, 703 passed / 1 existing environment skip. Final currency-identity guard: focused SQLite 18 tests / 106 assertions and PostgreSQL 19 tests / 123 assertions, all passed. Concurrent workers prove one opening credit and one evaluation window result; rollback/retry, future availability, fee-input validation and equity handoff isolation are covered. No runtime migration, crypto opening cash, signal, order, fill or flag change. New migration `000029` is pending deployment. Next work is verified fees and C3 lifecycle/replay integration; the combined C2 acceptance item remains open. [Details](CRYPTO-C2-RULES-EVIDENCE.md).

C2 cost follow-up, October 23 (source only): added one-shot operator-scoped `mcp:crypto-fees` with a fixed Coinbase spot/CBE fee-tier GET, exact/redacted review evidence, no redirects/retries and no policy or ledger effects. All-in product scope and timezone-qualified fee observations are required; costs and sizing reserve the greater maker/taker rate. Updated policy/evaluation contracts reject older assumptions before recording a cycle. Full SQLite **669 passed / 4,575 assertions, 41 skips**; PostgreSQL **709 passed / 4,953 assertions, 1 existing environment skip** (710 total each). Final version-guard focused runs: SQLite **25 / 189**, PostgreSQL **26 / 206**, all passed including concurrency. Composer/Pint/diff checks passed. Actual account rates and pair-specific applicability remain unverified, so C2 stays open. No additional migration, runtime deployment, opening cash, policy, flag, broker request or order change. Next: actual fee review to close C2, then C3 lifecycle/replay. [Evidence](CRYPTO-C2-RULES-EVIDENCE.md#october-23-cost-review-follow-up-source-only).

C2 fee-page follow-up, October 26 (evidence only): the owner supplied the signed-in Coinbase fee page. Spot tier `Intro` (0.50% maker / 0.90% taker) matches the API read; the 27 product exceptions are all stablecoin/FX/wrapped pairs, so volatile USD pairs take the account-tier rate. Tax/commission (`product_all_in`) attestation and a daily fee-refresh mechanism for continuous paper remain open, so C2 stays open. No policy, cash, flag, request or order change. [Evidence](CRYPTO-C2-RULES-EVIDENCE.md#owner-supplied-signed-in-fee-page--october-26).

Crypto paper activation, October 26 (owner-authorized runtime configuration): collection of 25 Coinbase USD pairs and stored-data evaluation enabled; both crypto venue write flags explicitly false. Policy v1 / portfolio 2 recorded with $400 virtual cash and one-day Intro-tier fee observations (taxes excluded by owner direction). First scheduled read `complete`; first manual evaluation (cycle 270): 9 eligible pairs waiting, 16 below the $10M volume rule, no candidates. No order, fill or broker mutation. C2 remains open only for the recurring fee refresh, which moves to C3 with lifecycle/replay. [Evidence](CRYPTO-C2-RULES-EVIDENCE.md#owner-authorized-crypto-paper-activation--october-26).

## Operator commands: available and planned

C2 authorized read-only follow-up, October 23 at 06:59:57 Central: one fixed Coinbase spot/CBE transaction-summary GET returned HTTP 200 using the runtime's configured operator/credential context, without deployment. Account tier `Intro` reported maker `"0.005"` (0.50%) and taker `"0.009"` (0.90%). Product applicability and tax treatment remain unresolved, so no all-in fee schedule or policy was applied and C2 remains open. No migration, cash, signal, order, credential or flag change. [Observed result and response hash](CRYPTO-C2-RULES-EVIDENCE.md#authorized-live-read-only-fee-tier-check--october-23).

Unimplemented rows remain proposed interfaces. `--account` on M2 commands is the local connection ID, not a brokerage account number.

| Command | Status | Behavior |
|---|---|---|
| `php artisan mcp:live-order --account=<local-id> --signal=<id> [--stage-only]` | M6 available, writes disabled | Owner-run, one signal: plan, stage and (unless `--stage-only`) dispatch through every live gate; denied while `BROKERAGE_WRITES_ENABLED` is false |
| `php artisan mcp:doctor` | M0 available | Redacted database/schema identity checks; read-only |
| `php artisan mcp:sync --account=<local-id> --key=<stable-key>` | M2 available | Foreground broker reads and complete-only snapshot publication |
| `php artisan mcp:reconcile --account=<local-id>` | Standalone command planned | M2 already has a separate read-only reconciliation queue; no submit/cancel |
| `php artisan mcp:monitor --once` | M2 available | One deduplicated dispatch cycle; respects disabled monitoring flag |
| `php artisan mcp:import --file=<path> --dry-run` | M2 available | Bounded JSON archive preview/quarantine report; explicit `--commit --account=<local-id>` archives historical evidence only |
| `php artisan mcp:research --once [--sync]` | M3 available; superseded for continuous use October 18 (keep disabled) | Sweep crashed runs, detect events, queue (or foreground-process) research; no-op while research is disabled or unready |
| `php artisan mcp:paper-decisions --once [--sync]` | M5 source available, disabled by default; superseded October 18 (do not enable) | Current verified-session window only, applied cadence/rules and audited proposals; no orders/fills; no-op while paper decisions are disabled |
| `php artisan mcp:strategy-watchlist --once [--account=<local-id>]` | M5 source available, disabled by default | Read configured dedicated lists, record immutable successful revisions or redacted failures, and update intake incidents. No watchlist edit, policy change, model call or order |
| `php artisan mcp:eligibility --account=<local-id> [--symbol=<symbol>] [--request=<uuid>] [--cutoff=<ISO-time>]` | M5 source available, independently disabled | Record immutable stored-data eligibility reasons; requires an explicitly applied rule policy. No collection, AI call or order |
| Symbol profile command (name to be decided) | Planned | Recompute daily profiles and playbooks from stored history after the close; no broker call |
| `php artisan mcp:strategy-cycle --once [--account=<local-id>]` | M5 source available, independently default-off | Atomic current 5-minute cycle of stored-data entry/exit evaluations. No collection, model calls, order handoff or fills |
| `php artisan mcp:signal-paper-cycle --once [--account=<local-id>]` | M5 source available, independently default-off | Process existing signal-linked paper orders on later stored observations, then signals and handoffs; no collection, AI or brokerage mutations |
| `php artisan mcp:corporate-actions --account=<local-id> --symbol=<symbol> --start=YYYY-MM-DD --end=YYYY-MM-DD` | M5 source available, disabled by default | Redacted read-only Alpaca query coverage; no orders, ledger writes or activation |
| `php artisan mcp:instrument-classification --account=<local-id> [--symbol=<symbol>…] \| --scheduled` | M5 source available, disabled by default | Record public SEC filing classification evidence for applied symbols; no broker call, policy change or order. `--scheduled` is the idempotent daily refresh |
| `php artisan mcp:paper-actions --account=<local-id> --input=<stored-input-id>` | M5 source available, disabled by default | Reconcile supported issuer actions into the paper ledger using newest stored inputs; no network calls or schedule |
| `php artisan mcp:paper-fills --account=<local-id> --order=<paper-order-id>` | M5 source available, disabled by default | Evaluate one existing real-data paper order using stored scoped observations; no collection, AI call, broker mutation or schedule |
| `php artisan mcp:summary --kind=daily\|weekly [--account=<local-id>] [--date=YYYY-MM-DD]` | M3 available | Deterministic summary of a closed New York day or ISO week; no AI call; open periods refused |
| `php artisan mcp:health [--no-ping]` | M4 available | Operational checks; opens and resolves health incidents; pings the heartbeat (`--scheduled` is for the scheduler only) |
| `php artisan mcp:notify --once\|--test\|--digest` | M4 available | Escalate and dispatch alert intents to ntfy; delivered only with provider acknowledgement |
| `php artisan mcp:backup [--init-key]` | M4 available | Encrypted, verified schema backup with retention and an off-Mac copy; `--init-key` creates the key once |
| `php artisan mcp:restore-drill [--file=<path>]` | M4 available | Restore into a scratch database, verify counts, decryption and disabled policy, then drop it |
| `php artisan broker:key-permissions [--broker=coinbase\|robinhood] [<credential-id>]` | Crypto C0 available | Read-only report of a legacy crypto API key's own view/trade/transfer permissions; no order, account or key change |
| `php artisan mcp:crypto-market --once [--scheduled]` | Crypto C1 source available, disabled by default | One read-only Coinbase public market-data read (products, best bid/ask, closed candles) for `COINBASE_MARKET_DATA_PRODUCTS`; no credentials, signals or orders |
| `php artisan mcp:crypto-policy --actor=<operator-id> --request=<uuid> [--base=<current-version>] [--costs=<json-file>] [--fee-review=<json-file>]` | Crypto C2 deployed; C3 `--fee-review` source only | Explicit separate virtual-sleeve policy/opening cash; retries never recredit cash; no collection, flag change or order |
| `php artisan mcp:crypto-fees --actor=<operator-id> [--credential=<active-Coinbase-id>] [--record]` / `--scheduled` | Crypto C2 deployed; C3 `--record`/`--scheduled` source only | One fixed read-only spot/CBE fee-tier GET; `--record` stores an immutable observation; `--scheduled` refreshes stale observations hourly while `CRYPTO_FEE_REFRESH_ENABLED`. No policy, cash, flag or order change |
| `php artisan mcp:crypto-history [--days=1095]` | Crypto C3 source only | One public read of older settled daily candles for replay, recorded as a `backfill` read; no credentials, signals or orders |
| `php artisan mcp:crypto-replay --actor=<operator-id> --portfolio=<crypto-portfolio-id> --request=<uuid> [--start=YYYY-MM-DD]` | Crypto C3 source only | Retrospective daily replay of the current crypto policy over stored candles, labeled separately from forward paper; no network, order or ledger change |
| `php artisan mcp:crypto-policy … --playbook=crypto_regime_trend_v1\|crypto_regime_momentum_v1` | Crypto C3 source only | Applies a regime playbook policy (100% position cap, one position); no order or flag change |
| `php artisan mcp:crypto-paper --once [--scheduled]` | Crypto C3 source only, default off | One 24/7 paper cycle: public collection, shared-rule evaluation and simulated limit orders/fills for each operator crypto sleeve; no venue order |
| `php artisan mcp:crypto-evaluate --actor=<operator-id> --portfolio=<crypto-portfolio-id>` | Crypto C2 source only, default off | Immutable stored-data candidate evidence using shared PHP rules; no schedule, network, order or fill |
| `php artisan mcp:execution-disable --reason=<text>` | Planned | Persist global mutation disable; no automatic liquidation |
| `php artisan mcp:readiness` | Planned | Release gates, latest evidence, and blockers; `/ready` remains the minimal M0 database check |

Do not add an unattended auto-enable command. Live activation belongs to an authenticated operator flow with explicit policy review.

## Test organization

October 22 runtime deployment checkpoint: release `261de7e` is deployed after an explicit private-credential migration dry run. Additive crypto migration `000028` applied in batch 13; all four new tables are owner-owned in database `postgres`, schema `mcp_trading`, runtime DML grants are present, and no migrations remain pending. Doctor/readiness and LAN authentication/private-file checks passed. The visual Paper Trading dashboard is deployed; crypto collection and all live write flags remain off. No trading readiness gate is advanced by this deployment. [Operator recovery evidence](MAC-SETUP-AND-OPERATIONS.md#october-22-release-261de7e-migration-recovery-and-dashboard-deployment).

Keep fast pure-function tests independent of databases. Add a PostgreSQL integration suite for schema placement, transactions, uniqueness, advisory locks and concurrency. Test HTTP/controller authorization and broker/AI DTO contracts with fakes. Use an injectable clock for holidays, early closes, DST, freshness, and approval expiry. Reject unmocked network traffic in automated tests. Frontend checks cover empty, loading, stale, partial, error, and healthy states.

At milestone completion record:

```text
Milestone:
Code/commit reviewed:
Behavior delivered:
Tests and results:
Migration/backfill impact:
External checks actually performed:
Remaining blockers:
Next milestone:
```


November 5 decision tracing increment: encrypted append-only decision records, scoped owner selling controls, historical notes, per-signal submission denials, and Control Center history. Additive migration `000039`; original signals/fills remain intact. See [Decision tracing](DECISION-TRACING.md) for verification and runtime evidence.

November 11 owner-requested session cap: regression verified four permitted claims
and rejection of the fifth, including cancelled claims. Account policy application
and activation are separate authenticated operator steps; no migration or default
policy change. [Evidence and rollout requirements](SESSION-ORDER-LIMIT-2026-11-11.md).

November 27 recovery: reviewed the earnings calendar's added optional inputs and
updated its exact schema pin; added specific automatic contract-change reporting
and regression coverage. PostgreSQL 57 tests / 383 assertions. No migration or
risk-policy change; automatic submission explicitly stopped for recovery.
[Repair and readiness evidence](EARNINGS-CONTRACT-REPAIR-2026-11-27.md).

November 27 owner capacity decision: live position bound raised to 12; paper and
crypto bounds unchanged. PostgreSQL 28 tests / 240 assertions; no migration.
Data audit found only two completed live trades despite many repeated evaluations;
no strategy-edge conclusion or parameter optimization. [Capacity and proposed
forward-review protocol](FORWARD-REVIEW-2026-11-27.md).

November 27 research audit increment: read-only `mcp:strategy-audit` over scoped
stored watchlist/live-equity evidence, with overlapping failures and explicit
unknown discovery coverage. Actual research chats expose paused-task notices,
write-confirmation and ID-resolution blockers, and a $5M/$10M policy mismatch;
the owner-supplied task schedule is daily at 8:00. Research-task addendum and
one paper hypothesis prepared; no task resumed and no live rule changed.
[Audit, diagnosis and paper protocol](RESEARCH-PIPELINE-REVIEW-2026-11-27.md).

November 27 external-task follow-up: owner selected preserving the verified
weekday discovery :00 / catalyst :30 cycle. Both existing prompts saved/reread
with pinned three-list access, liquidity alignment and honest coverage reporting;
paused discovery resumed, both active. Direct reads verified 20/20/27 members.
Connector-required edit confirmation remains in force; no watchlist mutation or
future-run success claimed. Decision #515; documentation-only, no migration or
deployment. [Verified repair and remaining limit](RESEARCH-PIPELINE-REVIEW-2026-11-27.md#verified-external-task-repair-november-27).

November 27 research mechanics increment: source-only `regime_rs_001` quote
variant, fixed baseline comparison, exact excess-return and half-risk admission;
live gate unchanged. No real-data trial, migration or runtime activation. The
point-in-time forward cohort and frozen live-v4 policy comparison remain pending.
[Scope and verification](RESEARCH-PIPELINE-REVIEW-2026-11-27.md#regime-rs-001-mechanics-implementation).

November 27 prospective signal cohort: additive `000040`, default-off independent
capture of actual post-registration equity evaluations, frozen live policy and
versions, encrypted immutable paired observations and report. No fill/portfolio
simulation or performance-checkpoint activation. [Behavior, tests and limits](FORWARD-SIGNAL-COHORT-2026-11-27.md).

Runtime follow-up: deployed `2e03cd5`, owner migration `000040`, doctor/build/
readiness passed. Enabled independent research recorder; cohort 1 registered at
18:27:11 UTC under unchanged policy v4, with zero initial observations and no
incompatibility. Native 18:28 scheduled invocation completed. Registration was
after the app calendar's early close; real prospective entry capture and paired
portfolio performance remain unobserved/unimplemented respectively. Decision #517.

November 27 independent-paper implementation: additive `000041`, two versioned
encrypted books and immutable paired journals, shared deterministic entry/exit/
sizing/cost rules, exact accounting/action handling, queue delivery with freshness
checks, daily/capacity/claim controls, coverage and read-only replay. New research
gate defaults off; separate worker and health probes. No live strategy change.
[Protocol, implementation and tests](FORWARD-PAPER-TRIAL-2026-11-27.md).

Independent-paper runtime evidence: deployed `798260e`, owner migration `000041`
batch 25; PostgreSQL 121 tests / 697 assertions, Composer/Pint/build/doctor/ready
passed. Trial 1 registered at 19:50:42 UTC under unchanged live policy v4 with
two virtual $500 cash-only books. Dedicated worker acknowledged its probe; native
19:51 clock step and read-only replay passed, including persistence after worker
restart. Inception date correctly inadequate after early close; zero fills and
no performance claim. Old internal signal-only recorder retired with history
preserved; external research cadence and live controls unchanged. Decision #519.
Next: prospective coverage, separately reviewed cost amendment before the frozen
December 31 expiry, then the preregistered manual performance checkpoint.

November 27 owner-requested accelerated existing-data test: research-only
reproducible harness over hashed QUOTE-004C inputs and immutable original live
signal evidence, using current-v4 independent-book accounting. 17-session
normal-market replay matched; 356 market-filter waits verified, 44 candidate
entry observations across five names. No weak-market closed-trade outcomes and
no live promotion. PostgreSQL regression tests 30/155 passed. No migration or
runtime change; forward trial preserved. Decision #520 records the owner's goal
and recommendation separately. [Evidence](REGIME-RS-EXISTING-DATA-2026-11-27.md).

November 27 owner-approved live-entry pilot: versioned selective weak-market
pullbacks at half risk, immutable signal policy facts, fresh final-boundary
admission and sizing, strict default/rollback. Additive `000042` records immutable
continuation of the unchanged paper-study books. PostgreSQL 156 tests / 1,099
assertions, Composer/Pint/build passed; no broker write used as a test.
[Behavior and rollout](LIVE-MARKET-ENTRY-PILOT-2026-11-27.md).

Pilot rollout: deployed `02ffe69`; migration `000042` batch 26, build/doctor/ready
healthy. Paper continuation review 1 preserved trial 1, both $500 cash books and
its original one-step verified journal. Final live mode remains strict v4 with
existing automation v9 ON. Chrome refreshed to sign-in; authenticated owner
policy application/rearm and subsequent paper policy-ID continuation remain
pending. Decision #523; no live order used as a test.

Operator follow-up: owner applied pilot policy v5 at 21:20:35 UTC; only entry
mode changed. Paper continuation review 2 preserves frozen v4 risk/books/history
and exact replay passes. Re-enable 409 traced to account eligibility older than
five minutes. Authenticated Enable now refreshes expired metadata read-only
before locked activation, preserving all checks and showing actionable HTML
refusals. PostgreSQL 30 tests / 241 assertions plus Composer/Pint/build pass;
no migration. Owner's final activation retry remains pending.

Activation repair deployed `7365a0a`; doctor/build/ready passed, research review2
and original books/journal remain verified. Authenticated Enable form prepared;
owner final click/result pending. Decision #524.

December 4 quote-contract repair: app-owned discovery confirmed the only schema
delta is a required result symbol. Updated the exact reviewed pin and require
outer/inner symbol agreement; preserved source times, prices and stale/null
refusal. MCP 69 tests / 443 assertions and dedicated PostgreSQL activation,
automatic, quote and forward-paper checks 34 tests / 239 assertions pass.
Composer/Pint/diff checks pass. Exact config-hash continuation preserves the
existing paper books only after ordinary review/replay. No migration, risk or
policy change, or live order test. Runtime deployment/verification follows.
[Evidence and rollout](QUOTE-CONTRACT-REPAIR-2026-12-04.md).

Repair deployed **517eb0b**: build/doctor/ready passed, no pending migrations.
App-owned discovery/fresh quote/account sync pass; existing activation v10 and
policy v5 unchanged, automatic reason null and health OK. Ordinary scheduled
cycle 1064 completed December 4 at 16:08:30 UTC, 41 evaluated / zero attempts /
no failure reason. Paper continuation review 3 replayed 3,079 steps and preserved
books/history; its separate pre-existing ALLE corporate-action alert remains.
Decision 603. No dispatcher or broker write used as a test.
