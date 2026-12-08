# Prediction Market Research & Paper Trading Engine

## 1. Implementation mandate

Extend the existing Laravel Crypto repository with an isolated prediction-market research and paper-trading module. Treat this document as an engineering specification, not a request to rewrite the application. The objective is to determine whether independent probabilistic forecasts outperform executable market prices after costs, using reproducible evidence rather than confidence or win rate alone.

### Non-negotiable boundaries

- Research and simulated execution only. Starting real-money allocation: $0. Starting simulated balance: USD 100, configurable.
- Do not place, preview, cancel, or modify real event-contract orders, transfer funds, or alter existing equity/crypto execution permissions. Do not implement a live order adapter in this phase.
- Existing trading jobs, risk controls, databases, routes, permissions and strategies must retain their behavior. No shared buying power or automatic capital transfers.
- Do not bypass provider access controls, geographic restrictions, rate limits, or terms of service. Use documented read-only APIs and authorized data sources. Do not scrape authenticated Robinhood sessions or use undocumented endpoints.
- Never invent prices, market availability, fees, settlement rules, or forecasts. Missing material data means no simulated entry.
- Initial research universe: macroeconomic releases, monetary policy and corporate earnings. Exclude sports, politics, entertainment and other categories by default; any future expansion requires deliberate review.

## 2. Repository discovery (first task)

Before editing code, inspect composer.json/composer.lock, Laravel/PHP versions, database engine, existing modules, queue driver, scheduler registration, job locking, HTTP client patterns, secrets management, logging, notification services, UI framework, testing conventions, CI, deployment and existing market-data integrations. Identify reusable interfaces and migrations. Search for prediction-market code already present. Produce a concise implementation plan and file map. Follow established repository conventions over illustrative names in this document. Avoid unrelated refactors, new dependencies without justification, and destructive migrations. Never assume this specification describes the repository's actual architecture.

Use a feature flag `PREDICTION_MARKETS_ENABLED=false` by default. Enabling it activates only read-only ingestion and explicitly enabled simulation. Keep `PREDICTION_MARKETS_PAPER_ENABLED=false` until an operator enables it. No live execution flag is needed. Use a separate queue or equivalent isolation if supported. Document deployment and rollback steps.

## 3. Domain architecture

Suggested namespace: `App\Domain\PredictionMarkets` (adapt to repo conventions). Suggested components:

| Component | Responsibility |
|---|---|
| Provider adapters | Read-only market discovery, quotes, order books, status, official rules, settlements |
| Event registry | Canonical event identities, contract mapping, lifecycle and source metadata |
| Evidence ingestion | Timestamped economic observations, earnings data and authoritative source references |
| Forecast service | Independent probability estimates, uncertainty, model version and provenance |
| Evaluation service | Cost-aware expected value, data-quality checks and research decisions |
| Paper execution | Simulated orders, fills, exits, fees and cash reservations |
| Risk service | Exposure limits, correlation groups, stale-data blocks and circuit breakers |
| Settlement service | Verify official outcomes and reconcile simulated accounts |
| Backtest/replay | Point-in-time evaluation with frozen assumptions |
| Reporting | Calibration, returns, drawdown, benchmark and operational monitoring |

Keep HTTP calls and persistence outside pure forecasting and arithmetic classes wherever practical. Inject clocks, provider interfaces and repositories. Store all timestamps in UTC, display in America/Chicago by default, and use the provider's authoritative time zone for event deadlines. Use integer minor units or fixed-precision decimal arithmetic for money, and decimal probabilities in [0,1]. Avoid binary floating-point for ledger accounting. Define rounding and currency behavior explicitly.

### Suggested read-only contracts

```php
interface PredictionMarketDataProvider {
    public function discoverMarkets(MarketFilter $filter, ?string $cursor = null): MarketPage;
    public function getMarket(string $externalId): MarketDetails;
    public function getOrderBook(string $externalId): OrderBookSnapshot;
    public function getSettlement(string $externalId): ?SettlementDetails;
}
```

Each response must preserve provider identity, external IDs, source timestamp, retrieval timestamp and raw payload hash. Capability differences must be explicit (e.g. no order book or historical data); unsupported features should return a typed unavailable result or exception, not fabricated values. Normalize payloads through validated DTOs. No methods accepting trading credentials or submitting real orders.

## 4. Provider and event identity strategy

The currently exposed Robinhood integration does not provide event-contract quotes or execution. Do not assume Robinhood event contracts can be accessed programmatically. Investigate documented read-only APIs of relevant exchanges (e.g., Kalshi) and official public economic/issuer sources. Verify actual endpoint schemas, permissions, availability, fees, pagination and historical coverage before coding adapters. This document deliberately does not pin unverified endpoints or claim current provider access.

An external exchange market is not automatically equivalent to a Robinhood market. Match exact settlement source, threshold, comparison operator, unit, period, release vintage, deadline, timezone, revision policy, payout and cancellation rules. Maintain separate execution venue and research venue fields. Use `unverified`, `verified`, `rejected` mapping states with evidence and timestamps. A similar title is insufficient. Until verified, results are explicitly external-venue simulations and must not be presented as Robinhood-executable prices or opportunities. Prefer same-venue quotes and settlement data for simulation.

Use official sources such as BLS for CPI/employment, BEA for GDP, Federal Reserve for policy, and issuer investor relations/SEC filings for earnings. Confirm whether the contract uses those sources, adjusted versus GAAP measures, initial versus revised releases, exact rounding, and any alternative determination mechanism. Preserve source availability timestamps and document licensing/access restrictions. Never use future revisions to forecast a past event.

## 5. Persistence design

Use prefixed table names or a separate schema according to existing conventions. Use foreign keys, unique constraints, indexed timestamps and non-destructive migrations. Example logical entities (not literal mandatory names):

| Table | Important fields / constraints |
|---|---|
| pm_events | id, canonical_key unique, category, event_time, correlation_group, lifecycle |
| pm_markets | event_id, provider, external_id, title, rules_text/hash, rules_version, payout, tick_size, currency, close_at, status; unique(provider, external_id) |
| pm_market_mappings | source_market_id, target venue/id, status, evidence, reviewed_at; versioned |
| pm_quotes | market_id, observed_at, received_at, yes/no bid/ask, depth, source_hash, sequence, quality flags; indexed by market/time |
| pm_evidence | event_id, source, source_uri, published_at, available_at, retrieved_at, vintage, payload/hash |
| pm_forecasts | market_id, model_key/version, as_of, p_yes, interval_low/high, evidence IDs, feature snapshot/hash, rationale, quality |
| pm_evaluations | forecast_id, quote_id, side, effective_cost, expected_value, cost assumptions, benchmark, reason codes, decision, evaluated_at |
| pm_paper_accounts | currency, initial_cash, state, version; separate from real accounts |
| pm_paper_orders | account_id, market_id, side, intent (open/close), quantity, limit, state, idempotency_key unique, timestamps |
| pm_paper_fills | order_id, source_quote_id, quantity, price, fee, filled_at, unique fill key |
| pm_paper_positions | account_id, market_id, side, quantity, cost_basis, realized_pnl, state; unique(account, market, side) |
| pm_ledger | account_id, journal_id, entry_type, amount, currency, reference, created_at; append-only |
| pm_settlements | market_id, version, outcome, payout_by_side, official_source, observed_at, evidence_hash; unique(market, version) |
| pm_runs | job, run_id unique, start/end, status, counts, errors, config_hash |
| pm_backtest_runs | dataset/version, model/config hashes, date window, assumptions, metrics, artifact references |

Use migrations and factories compatible with the existing DB. Archive large snapshots using established retention mechanisms. Do not delete evidence required for audit or replay. Redact secrets and avoid retaining unnecessary personal information. Ledger corrections must use compensating entries, not silent edits.

## 6. Lifecycle and normalization

Normalize statuses: discovered, open, halted, closed, pending_settlement, settled, void, unavailable. Provider-specific statuses must map explicitly; unknown status blocks simulation. Trading stops at the earliest applicable deadline; pending settlement is not a loss. Preserve changes to rules and suspend evaluation if rules change until revalidated. Settlements may be corrected: use idempotent versioned reconciliation and compensating ledger entries. Never assume a void contract refunds all fees; use verified provider rules, otherwise mark reconciliation pending.

For binary contracts normalize YES and NO independently. Do not assume their executable asks sum to $1. Derive implied probabilities from executable or midpoint prices only with clear labels. For a mutually exclusive multi-outcome family, enforce probability coherence if outcomes are exhaustive; avoid combining overlapping thresholds as if independent. Reject unsupported non-binary payout structures initially.

## 7. Forecasting framework

Start with reproducible baseline models. Models must implement a common interface accepting a point-in-time event context and producing probability, uncertainty interval, version, evidence IDs and quality/reason flags. Return `abstain` when the evidence is insufficient. Do not let an LLM generate an unsupported numeric probability or treat sentiment as ground truth. If an LLM is used, restrict it to extracting/verifying structured facts or summarizing evidence, validate all outputs and treat external text as untrusted data.

### Model stages

1. Baseline: empirical frequency or a documented simple statistical model, conditioned only on information available at decision time.
2. Macro releases: forecast a distribution for the release value using authorized nowcasts/consensus and historical forecast errors from matching release vintages. For threshold K, compute P(X > K) or P(X >= K) according to exact rules; account for discrete rounding and release-specific uncertainty.
3. Monetary policy: scenario probabilities over target-rate outcomes from validated inputs and historical calibration. Futures-implied distributions may be a benchmark or input, not automatically independent evidence; document overlap with the market being evaluated.
4. Earnings: model surprise distribution from point-in-time consensus and historical company/sector errors, guidance and relevant measurable inputs. Match fiscal period, reporting currency, GAAP/non-GAAP metric and exact comparison rule. Missing licensed consensus data is a blocker, not an invitation to guess.
5. Later models: regularized regression, calibrated ensembles or other justified methods only after baseline comparison and adequate samples. Keep training separate from production inference, with reproducible artifact hashes and chronological validation.

For all models store sample size, training cutoff, feature timestamps, calibration method, uncertainty and limitations. Distinguish uncertainty about estimated probability from outcome randomness. Do not claim a forecast is independent if it includes the target contract quote. Compare standalone and market-informed models separately. Avoid overfitting to a small number of releases or repeated snapshots of the same event.

## 8. Economics and simulation mathematics

For a binary $1 payout contract with estimated YES probability p, executable ask a and deterministic all-in per-contract cost c = a + entry fees (plus any other unavoidable cost):

```text
p_side = p for YES; 1-p for NO
expected_net_profit_per_contract = p_side - c
expected_return_on_cost = (p_side - c) / c
break_even_probability = c
max_loss_per_contract = c
profit_if_win = 1 - c
```

For nonconstant settlement costs use expected payout net of outcome-dependent charges: EV = p_side * (payout_win - fee_win) + (1-p_side) * (payout_loss - fee_loss) - entry_cost. Use actual fee schedule and rounding at order/fill level, including minimums and quantity-dependent fees. Include slippage via simulated executable price, not twice as both price adjustment and fee. Exit fees apply only if an early sale is simulated; do not charge them on held-to-settlement positions unless applicable. Prices and payout must be validated; cost <= 0 is invalid. Void/refund rules are separate.

Example (synthetic): p = 0.75, ask = $0.55, entry fee = $0.02, all-in = $0.57. EV = $0.18/contract; break-even = 57%; expected return = 31.5789%. Ten contracts cost $5.70; win profit $4.30; loss $5.70. This is a unit-test example, not a proposed trade or a verified fee schedule.

For mark-to-market reporting use executable bid less estimated closing costs when available, or mark explicitly stale/unavailable. Never mark positions using the model's own forecast or best-case payout. Report realized and unrealized P&L separately. Do not assume a theoretical arbitrage is executable merely because quoted prices appear inconsistent.

## 9. Paper experiment policy and risk controls

The following are conservative *simulation defaults*, not validated optimal parameters or live trading recommendations. Make them configurable, versioned and frozen per experiment. Starting values:

```yaml
paper_starting_cash_usd: 100
max_event_loss_pct_initial_cash: 2
max_correlated_group_loss_pct_initial_cash: 5
max_total_open_loss_pct_initial_cash: 15
pause_drawdown_pct: 10
min_resolved_independent_events_for_review: 100
quote_max_age_seconds: 60
paper_enabled: false
```

The quote freshness default is illustrative and may be adjusted by provider cadence; do not silently weaken freshness or risk checks. The research engine may evaluate all valid markets regardless of whether any simulated position is permitted. Do not optimize thresholds on the final test set. Initially require positive cost-adjusted expected value under a conservative, documented uncertainty scenario before recording an eligible paper signal. Keep selection policy simple, deterministic and auditable; do not implement Kelly sizing, leverage, borrowing, martingale, recovery bets, automatic stake escalation or compounding optimization in phase one.

Use worst-case loss including fees, outstanding reservations and all correlated positions. Group contracts tied to the same release, issuer or shared underlying scenario. Prevent double-counting YES and NO exposure and do not assume correlations disappear across venues. Do not open positions if cash, rules, fees, depth, timestamps, forecast validity, or settlement semantics are unavailable. A paused account requires explicit operator review; scheduler must not reset the account or auto-resume. Do not use existing real portfolio data as simulated cash.

## 10. Simulated execution and accounting

- A paper signal is not a fill. Record intended quantity, timestamp, expiry, observed executable price and policy version.
- Use only subsequent eligible order-book observations (strictly after the decision, plus configured latency) to simulate fills. Do not fill at the signal's midpoint or at the day's best price. Apply documented spread, depth, latency and fee assumptions. If depth is unavailable, default to no fill in the execution-grade experiment; maintain an explicitly labeled indicative research series if useful.
- Marketable simulated buys consume available ask levels, sells consume bid levels. Model partial fills and unfilled cancellations. Never assume passive orders fill merely because a price touches their limit; use a documented conservative model or exclude passive fills initially. Avoid reusing displayed depth across multiple simulated orders within a snapshot.
- Reserve cash and risk capacity transactionally, use row-level locks or repository-equivalent concurrency controls, and release unused reservations on cancellation/expiry. Cash must never become negative. Opening and closing quantities cannot exceed supported limits or holdings. No shorting or margin.
- Append balanced journal entries (cash, reservations where applicable, position inventory, fees, realized P&L) using a documented accounting convention. Do not double-charge fees or count deposits as profits. Validate invariants after every transaction; use a reconciliation job and pause on mismatches.
- On official settlement, close remaining paper quantities at actual side payout. Pending/unknown/contested outcomes stay pending. Void/correction behavior follows verified venue rules. Settlement and fill retries must not duplicate money movements.

## 11. Laravel configuration, jobs and commands

Suggested `config/prediction_markets.php` keys: enabled, paper_enabled, provider list, categories, polling intervals, quote freshness, request timeout, rate limit, retry policy, cash/risk limits, model version, retention, alert routing. Environment values are parsed and validated at startup; no secrets committed to source control. Use documented Laravel-version-compatible queue and scheduler APIs.

| Job | Illustrative cadence | Responsibility |
|---|---|---|
| DiscoverPredictionMarkets | hourly | Paginated market discovery and status refresh |
| RefreshPredictionQuotes | every 5 minutes or provider-appropriate | Capture validated quotes/depth; priority near known releases |
| IngestPredictionEvidence | hourly and event-aware | Capture source releases/vintages and timestamps |
| GeneratePredictionForecasts | on material new evidence / periodic | Produce versioned forecasts, abstentions and explanations |
| EvaluatePaperSignals | after valid quote/forecast | Record evaluations; dispatch simulation only when enabled |
| ProcessPaperOrders | on subsequent eligible snapshot | Simulate fills, cancellations, expiry and reservations |
| ReconcilePredictionSettlements | every 15 minutes | Verify outcomes and apply settlement accounting |
| ReconcilePaperLedger | daily and after settlement | Check accounting invariants and pause on discrepancy |
| BuildPredictionReport | daily | Research quality, metrics, failures and exposure |

Cadences are illustrative; respect data entitlements, quotas, latency and existing worker capacity. A 5-minute polling cadence does not imply a 60-second-old quote is always available: only evaluate when fresh data exists. Use scheduler overlap prevention, distributed locks when supported, idempotency keys, bounded retries with exponential backoff/jitter, HTTP timeouts, cursor checkpoints, and dead-letter/failure tracking. Do not retry permanent 401/403 errors indefinitely. Handle 429 and provider Retry-After. Dependencies should be explicit, not assumed from scheduler ordering. Jobs must no-op safely when disabled, and pending paper settlement reconciliation should have a separately documented operational recovery path.

Suggested Artisan commands (adapt existing naming):

```text
prediction:discover --dry-run
prediction:quotes --provider=... 
prediction:forecast --event=... --as-of=...
prediction:evaluate --dry-run
prediction:paper-status
prediction:paper-pause
prediction:reconcile --dry-run
prediction:backtest --from=YYYY-MM-DD --to=YYYY-MM-DD --model=...
prediction:report --format=json
```

Dry run must not mutate orders, ledger, or account state; document whether ingestion snapshots are persisted (prefer no writes). Require appropriate operator authorization for state changes. Historical --as-of commands must never enqueue current simulation orders. No command for real execution. Paper account resets must create a new experiment/account with preserved historical records.

## 12. Backtesting and validation

Build an event-driven replay using immutable snapshots and official settlement data. Process inputs in availability-time order. A historical dataset needs timestamped market quotes, depth where possible, exact contract rules, contemporaneous evidence, costs and outcomes. If historical executable quotes or fees are missing, report forecasting-only results, not tradable P&L. No synthetic execution data presented as actual historical market data.

- Chronological train/calibrate/validate/test splits; walk-forward re-training where justified. Keep the final holdout untouched until model/policy freeze.
- Group related contracts by underlying event and avoid train/test leakage. Bootstrap uncertainty by event or time block where appropriate. Record effective sample size and multiple-testing limitations.
- Compare with market-implied midpoint forecasts (when valid), simple historical baseline and no-trade baseline. Compare simulated returns using identical fee/fill assumptions, cash and risk policy.
- Log every evaluated market, abstention, rejected signal and unfilled order, not only successful trades. Prevent survivorship bias from missing delisted/settled markets.
- Stress test higher costs, worse spreads, lower depth, delays, stale quotes, missing sources and distribution shift. Label assumptions and report sensitivity.

### Forecast metrics

Brier score = mean((p_i-y_i)^2). Log loss = -mean(y_i*ln(p_i)+(1-y_i)*ln(1-p_i)), with a documented probability clipping epsilon solely for numerical evaluation. Report reliability bins with counts, mean predicted probability and observed frequency; calibration uncertainty, coverage/abstention, and comparisons against baseline. Choose a consistent pre-event observation horizon or weighting so repeated predictions do not inflate sample size.

### Paper performance metrics

Report starting/ending equity, cash, reserved cash, realized/unrealized P&L, fees, net return, maximum peak-to-trough drawdown, turnover, fill ratio, average cost, exposure by event/category/group, win rate with payout distribution, and benchmark difference. Show uncertainty intervals where sample size supports them. Mark-to-market NAV = cash (including reserved cash only once) + conservatively valued holdings. Missing marks must not silently become zero or assumed $1 payouts. Drawdown and valuation coverage should be reported together.

### Research review gate

At least 100 sufficiently independent resolved event forecasts is a minimum *review point*, not proof of a durable edge. Review held-out calibration versus benchmarks, realistic net performance, uncertainty, cost sensitivity, sample diversity, data availability, operational reliability and drawdown. Poor evidence means continue research, simplify, or stop. No metric or test outcome automatically authorizes live trading. A separate future specification and explicit user decision would be required for real execution.

## 13. Dashboard and API

Follow existing UI stack, authentication and authorization. Add a Prediction Markets section without changing crypto/equity dashboard behavior. Every page displays `RESEARCH / PAPER ONLY` prominently. Include source venue, last refresh time, stale indicators and an explicit disclaimer for unmapped Robinhood contracts.

Views:

- Overview: simulated NAV, cash, exposure, drawdown, current experiment, health, forecast metrics and benchmark.
- Market explorer: category, event date, provider, status, rules link, bid/ask, quote timestamp, forecast probability/interval, model version, expected-value calculation and rejection reasons. Show missing data as unavailable, not zero. Do not imply recommendation or live availability.
- Event detail: exact rules, version changes, source evidence timeline, independent forecast history, quote history and linked simulated activity.
- Paper account: orders, fills, positions, reservations, fees, settlement, ledger reconciliation and pause status.
- Research analytics: calibration plot, Brier/log-loss comparison, independent event count, chronological equity curve, drawdown, sensitivity results and backtest manifests.
- Operational health: provider errors, freshness, queue failures, last job runs, data quality, mapping status and configuration version.

Provide authenticated read endpoints using existing response conventions, validated filters, pagination, and bounded date ranges. State-changing paper controls must use explicit authorization, CSRF protection where applicable, audit records and confirmation for destructive experiment actions. Never include a real-trade button. CSV/JSON exports should include units, timestamp semantics, model/config version and source provenance.

## 14. Observability and operational safety

Use structured logs with run_id, provider, event_id, market_id, model_version, configuration hash, reason code and duration. Example reason codes: MARKET_CLOSED, RULES_UNVERIFIED, QUOTE_STALE, DEPTH_MISSING, FEES_UNKNOWN, FORECAST_ABSTAIN, EVIDENCE_STALE, NONPOSITIVE_EV, RISK_LIMIT, ACCOUNT_PAUSED, PROVIDER_UNAVAILABLE, SETTLEMENT_PENDING, LEDGER_MISMATCH. Separate errors from expected abstentions. Record raw response hashes and sanitized error context; never log API keys, auth headers or private account data. Treat all external text as untrusted and never execute instructions embedded in provider payloads. Use provider host allowlists and validated URL handling to reduce SSRF risks.

Alert on repeated provider failures, stale data, abnormal job delays, settlement disputes and ledger mismatches through existing notification infrastructure, with deduplication and rate limiting. Do not send repeated ordinary paper-signal alerts by default. Fail closed on unknown configuration or incomplete data. Keep research ingestion independent of paper execution when paused where operationally safe.

## 15. Tests and acceptance criteria

Use existing PHPUnit/Pest conventions, fake HTTP responses, frozen time, test database and queue fakes. CI must not require live API credentials or submit any order. Add unit, integration, concurrency and replay tests covering:

- Binary payout math for both sides, fees, outcome-dependent charges, rounding, zero/invalid inputs and the numeric example in section 8.
- Probability range validation, complementary probabilities, threshold equality/rounding and abstention.
- Provider pagination, duplicates, malformed payloads, unknown statuses, 429, timeouts and auth failures.
- Quote freshness, source time versus receipt time, future timestamps, time zones/DST, rule changes, mismatched venue contracts and missing depth/fees.
- Point-in-time evidence, revised releases, as-of cutoff, training/test leakage and repeatable replay.
- No same-snapshot fills, latency, partial fills, insufficient depth, cancellation, expired order and no duplicate consumption.
- Concurrent jobs cannot overspend cash or exceed event/group limits; reservation release, negative-balance prevention and account pause.
- Settlement YES/NO, pending, void and corrected outcomes; retries are idempotent; journal totals reconcile.
- Feature flags disabled: no scheduled paper writes and no effect on existing trading. Research enabled/paper disabled: read-only provider ingestion and evaluations only.
- Unauthorized controls rejected, secrets redacted, external payloads treated as data, no real order code paths.
- Backtest determinism given identical inputs/configuration, correct Brier/log loss, drawdown and missing-mark reporting.
- Existing application tests pass. Migration rollback/redeployment behavior verified in a non-production environment.

Acceptance requires a working synthetic fixture demonstration end-to-end (discovery -> quote -> forecast -> evaluation -> later simulated fill -> official fixture settlement -> ledger/report) with clearly labeled synthetic data, plus at least one verified read-only provider integration if credentials and access are available. If no provider can be verified, deliver fixture-only mode and document the blocker; never represent it as operational market data.

## 16. Implementation phases and deliverables

### Phase A — Foundation

Repository audit, module boundaries, configuration, migrations, provider interfaces, fixture adapter, immutable data ingestion, rule validation, run logging and basic market explorer. Deliver architecture notes and tests.

### Phase B — Research

One verified external read-only provider if available, one authoritative evidence category initially, baseline forecast, uncertainty/abstention, expected-value evaluation and market benchmark. Add provenance views and unit tests. Do not expand categories until the first works end-to-end.

### Phase C — Paper simulation

Isolated simulated account, ledger, risk checks, realistic execution assumptions, idempotent settlement and reporting. Keep paper flag off by default. Run synthetic acceptance tests and manually review ledger before enabling simulated experiments.

### Phase D — Historical evaluation

Point-in-time datasets, chronological replay, calibration, benchmarks, stress tests and experiment manifests. Explicitly list missing history or licensing constraints. Begin prospective paper research only when data integrity is adequate.

### Phase E — Review and handoff

Document actual results, model limitations, failure modes, data costs, operational requirements and whether further research is justified. No live trading implementation. Deliver README, environment variable examples without secrets, migration/deployment instructions, scheduler/worker requirements, test commands and rollback plan.

## 17. Instructions to the coding agent

Implement incrementally using the existing repository conventions. Before changes, report the discovered architecture, proposed file map, assumptions and unsupported capabilities. Do not block on optional provider credentials: use clearly marked fixtures and preserve adapter boundaries. If a dependency is unavailable, implement the safe subset and document the gap. Do not silently modify unrelated code or remove existing safeguards.

At the end of each phase provide:

1. Files created/modified and rationale.
2. Migrations, configuration changes and dependency additions.
3. Commands actually executed and test results (distinguish passed, failed and not run).
4. Verified provider capabilities and unresolved blockers.
5. Any deviations from this specification and why.
6. Next implementation step and any decisions requiring the repository owner's input.

Definition of done for the initial project: an isolated, auditable, reproducible research and simulated-execution module with no live trading capability, validated data provenance, explicit uncertainty, realistic costs, robust failure handling, preserved existing application behavior, and documentation sufficient for another developer to operate and assess the experiment.
