# Twelve-position policy and forward review — November 27

## Owner decision and implementation

The owner requested more concurrent holdings because cash is idle and explicitly
selected **12 positions**. Raise the live policy validator bound from 8 to 12 and
its Control Center label; apply a new account policy changing only that field.
Do not change the paper/crypto bounds, four-order session limit, $25 order cap,
0.25% risk per trade, 10% maximum position, 2% daily loss pause, market filter,
broker approvals or CRWD selling suspension. Twelve slots do not guarantee cash
deployment or entries. Automatic trading stays stopped pending owner activation.

Verification: Composer validation; dedicated PostgreSQL live policy/boundary
tests (28 tests, 240 assertions). The new test applies 12, admits the capacity
check at 11 holdings, blocks at 12 and preserves the daily-loss gate. Validation
rejects 13. Scoped Pint passed after import formatting. No migration/backfill.

## Data audit, before changing strategy

Runtime read on November 27, approximately 10:12 Central:

- 32,913 live strategy evaluations on 14 distinct dates, October 26–November 12.
  Account execution cycles include partial sessions; these are not 14 fully
  observed independent samples or 32,913 independent trades.
- Ten broker-confirmed fills: eight BUY and two SELL fills. CNC and PSX are the
  only two completed live round trips. Six app-attributed holdings remain open;
  XLE/XLV are additional broker holdings. No strategy-performance inference from
  two completed trades is justified.
- Approximately 108,405 stored strategy evaluations (paper/live/crypto combined),
  73,968 market-input rows and 5,246 watchlist revisions. These are database-wide
  inventory counts, not a clean equity evaluation dataset. Counts keep growing.
- Two completed durable experiments; prior replay investigations are retained in
  the experiment register. Daily replay has current-universe selection bias;
  several quote trials have few or no closed trades. Previously viewed periods
  cannot become untouched holdouts by relabeling them.
- November 13–27 lacks live evaluations because of the broker contract gate.
  Owner-reported shutdown intervals have unknown exact boundaries. Do not invent
  decisions, fills or stop executions for these periods.

Enough evidence exists for operational/blocker analysis and exploratory replay.
It does not establish an edge, dependable Sharpe, win rate or better stop length.
Keep outage impact, manual controls and rule behavior separately attributable.

## Proposed forward protocol, recorded before new performance

This is a review protocol, not a new strategy, scheduled task or order authority.
The owner has approved the capacity change, not a strategy parameter change.

1. Use the new 12-position account policy as the start of a separately labeled
   cohort after application and explicit activation. Preserve original entry
   policies for carried holdings; report carry-in inventory separately from new
   entries. Pin the actual policy fingerprint, signal/profile/parameter versions,
   cost schedule, initial snapshot and watchlist revision in any evaluation.
2. Freeze entry/exit parameters. Do not remove the market filter to force trades
   or choose winners by repeatedly searching this small live sample. Any later
   strategy variant needs its hypothesis, single change and success criteria
   recorded before evaluation, using the existing PHP engine.
3. Separate operational checks (daily) from performance review. A proposed first
   performance checkpoint requires both 60 adequately observed trading sessions
   and 30 completed new-entry trades. These are review targets, not proof of
   significance; sparse trading extends the window rather than relaxing rules.
   Record gaps and continue measuring reliability during outages.
4. Report after-cost total equity return including open holdings, drawdown,
   completed-trade net expectancy, turnover, exposure/cash time and rejection
   reasons. Split breakout/pullback, rule HOLD/WAIT and execution/data failures.
   Do not omit open losers, pretend missing marks are zero, or claim known
   returns when flows/marks/baseline are unverified.
5. Compare the same dated capital and flows with an appropriate SPY total-return
   benchmark and a cash benchmark only when those observations exist. A
   cash-heavy strategy is not expected to match fully invested market exposure;
   report that exposure difference explicitly. No fabricated benchmark returns.
6. Keep paper, exploratory retrospective replay and live broker outcomes
   separate. A shadow 8-versus-12 capacity comparison would require a frozen
   dataset or parallel paper cohort; the existing eight-position paper policy
   also differs in other settings and is not automatically that control.

The immediate follow-up is reliable forward collection, not a parameter search.
See [the experiment register](STRATEGY-EXPERIMENTS.md) and [decision tracing](DECISION-TRACING.md).

## Verified policy application

Release `5405429` deployed healthy after verified encrypted/offsite backup
`mcp-trading-20261127T161309Z.dump.enc`; frontend build completed and no migrations
were pending. The authenticated Control Center applied policy v4 at 10:15:31
Central. Decrypted payload comparison confirmed only `max_open_positions`
changed 8 to 12; automatic OFF, emergency disable and CRWD suspension remain.
Decision records #494/#495 preserve the request and application. The forward
protocol above is proposed guidance, not a newly enabled evaluation automation.
