# Independent forward-paper portfolios — REGIME-RS-001

The owner requested implementing the independent portfolios after the prospective
paired-signal stage. This increment gives baseline and candidate separate virtual
cash, holdings, pending orders, claim counts, realized P&L, income and observed
drawdown. It uses the existing PHP signal rules, risk sizer, price bounds, fill
slippage and reviewed fees. It does not create another strategy engine, place
broker orders, copy live holdings, alter live parameters or edit watchlists.

## Registered comparison

Both books start prospectively with the applied live policy's sleeve capital
($500 under current policy v4), entirely in virtual cash. Existing live positions
and the original paper ledger are separate. The real CRWD selling suspension
belongs to its existing live position episode and is not imported into new
hypothetical paper episodes.

Baseline uses the unchanged signal rules. Candidate differs only when SPY's
filter is explicitly off: existing pullback setup, 126-session stock return at
least ten percentage points above SPY, half baseline risk. The fixed hypothesis
has no parameter search. All other shared eligibility, earnings, freshness,
classification, liquidity, price/chase, risk and capacity checks remain in force.
The trial owns corporate-action accounting rather than borrowing the existing
paper portfolio's entitlements; all other `RuleEligibility` checks are retained.

Registration freezes source/lockfile hashes, rule parameters, authorization,
eligibility/watchlist settings and the owner's full live-policy version. Each
book independently enforces position count/percentage, risk budget, available
cash, sleeve exposure and maximum buy notional. Like the current live boundary,
new buys stop after the session claim budget is used (sells also consume claims),
while protective exits remain permitted. At most one new order per book per
five-minute slot. There is no broker approval or live activation side effect.

## Actual observations and fills

New account-scoped broker market inputs enqueue ID-only jobs **after commit** to
an isolated `forward-paper` database queue. A dedicated local worker evaluates
both books against one fresh frame at its **processing time**. It never rewinds
to a stale job's original quote time. Repeated job/input keys are idempotent;
re-polling a book never replenishes liquidity or creates another claim. Later
market remainders need a later fresh book observation and recheck entry evidence,
size and price bounds. A reduced risk allowance cancels an unfillable remainder.
DAY remainders expire; closed positions enforce the existing reentry cooldown.

Simulated market fills use bid/ask plus adverse policy slippage, exact decimals,
current fractional eligibility, six-decimal maximum quantities and the reviewed
minimum order value. Displayed book size bounds partial fills. Fees apply to
each simulated execution using the frozen reviewed schedule. No queue-priority
or continuous order-book claim is made.

Held exits run independently of list membership. A triggered exit latches even
when a claim must wait. Stop gaps fill at the next actual admissible bid, not the
old stop price. Known completed daily closes restore trailing/progress context
after outages without fabricating historical orders or fills. Missing profile
history cannot invent a time exit; known protective stops can still operate.

Fresh quotes for **all held symbols** are required for equity and new-buy sizing.
Missing marks are unknown, not entry-price substitutions. Removed paper holdings
and pending dividend entitlements stay in the existing read-only collection
universe. Boundary-minute holdings reads reuse `PaperMarketInputs::collectMany`
and its shared MCP session. They are bounded read-only requests, independent of
watchlist freshness and live submission.

## Actions, daily controls and data gaps

Supported cash dividends record exact pre-ex-date entitlements, receivables and
pay-date cash once, even after shares are sold. Dividends are gross; no tax model.
Supported splits adjust shares, entry prices, pinned ATR and stops exactly.
Pending orders cancel at an action boundary. Unrepresentable split precision,
unsupported events, missing known events or revised terms freeze affected levels
or accounting rather than guessing cash-in-lieu, entitlement or prices. The
existing supported-action policy and normalized evidence contract are reused.
Publication delay remains possible.

Daily loss uses a real first-minute observed opening baseline and latches for
the session. A missed opening baseline blocks new entries, preserving exits.
The terminal reference is explicitly the **last verified observation in the
regular session's final minute**, with its actual as-of time. It is not labeled
the exchange's official closing price. A missing terminal sample remains unknown.

Coverage requires opening/terminal valuations, no gaps or entry-data pause, and
every expected five-minute entry slot containing observations for all nominees
and at least one complete held valuation. Early-close calendars determine the
actual slot window. Incomplete days remain in the economic history but do not
count as adequately observed sessions; missing intervals are never reconstructed
as profitable trades or clean zero-opportunity sessions.

The first review remains **60 paired adequately observed sessions and 30 closed
trades per book**, followed by manual weak-market/data-quality assessment. These
are minimum checkpoints, not proof of significance. The candidate must have
higher after-cost total return and no worse drawdown over the full common
forward cohort before consideration. Observed drawdown is limited to admitted
samples; gaps can prevent a performance conclusion. Nothing automatically picks
a winner or changes live policy.

## Persistence, replay and operations

Additive migration `000041` creates immutable trial definitions and journal steps,
plus two versioned encrypted current-state rows. Paired updates and their journal
commit atomically under account serialization. Journal deltas, before/after
hashes, actual source frames, calendar context and events reconstruct both books.
An independent verifier checks cash/share/fee/income/closed-trade conservation at
each step. The read-only replay command uses a repeatable-read database snapshot
and reproduces the shared engine's results without provider calls.

Commands (operator-owned local connection ID):

```sh
php artisan mcp:forward-paper start --account=1 --request=<uuid>
php artisan mcp:forward-paper report --account=1
php artisan mcp:forward-paper verify --account=1
```

`MCP_FORWARD_PAPER_TRIAL_ENABLED` defaults false. When explicitly enabled, a
minute scheduler supplies opening/closing controls, while the isolated worker
consumes fresh inputs. Install only that worker on an existing live installation
with `bash deploy/macos/install-forward-paper.sh`; do not reinstall all services
or disable live writes just to install research processing. The new worker has
an existing-style queue probe and dashboard health check. Version stops record
operator-visible blocked status instead of repeatedly failing thousands of jobs.
Disabling the flag stops future paper processing; it does not liquidate or reset
either book. A second registration cannot reset the forward sample.

Changes to pinned source, account authorization, risk/eligibility/watchlist
settings or reviewed costs stop processing until explicitly reviewed. The
current frozen fee schedule expires **December 31, 2026**; continued evaluation
beyond that date needs a separately reviewed, versioned cost/protocol amendment.
No future fee assumption is silently carried forward. Historical verification
can still use the original source/cost snapshot. The app remains local: a powered
down/sleeping Mac or unavailable source produces missing forward observations.

## Verification

Synthetic PostgreSQL and unit checks cover normal-market equality, weak-market
half-risk and breakout rejection, exact cash/shares/P&L, partial-fill restarts,
duplicate and older books, stale job refusal, pending expiry, loss/capacity/claim
bounds, protective exit latching, removed nominees, gap stops, intermediate daily
trail restoration, dividends/splits and unsupported actions, coverage honesty,
fingerprints, immutable journal, deterministic replay, concurrent starts/ticks,
operator gates and worker-health probes. Unexpected HTTP requests are rejected.
Existing signal/profile/watchlist/replay/experiment/operations regressions are
included. No live brokerage mutation is used for verification. No frontend assets
are changed; the normal deploy rebuilds existing assets.

Pre-deployment verification: PostgreSQL suite **121 tests / 697 assertions**
passed, including real concurrent subprocess registration/ticks and actual durable
queue consumption with fake market inputs. Composer validation, Pint, diff
whitespace checks, shell syntax and launchd plist validation passed. Locked
PHP 8.5.12 / Laravel 12.70.0 / PHPUnit 11.5.55 dependencies were retained.
The schema-owner pretend reviewed additive migration `000041`; no backfill or
existing ledger mutation is included. Verified encrypted backup
`mcp-trading-20261127T194124Z.dump.enc` (1,273,868,503 bytes), SHA-256
`9f01c382880f74824963c428fbc081318d99ac572013b6404867f1eea6d3f7bf`,
was copied offsite before deployment.

## Verified runtime activation

Deployed implementation `798260e` on November 27. The production build,
schema identity check and `/ready` passed. Owner-applied migration `000041`
is batch 25; all three new tables are owned by `admin` with the runtime grants
needed for their respective append/versioned writes and immutable triggers.
No existing ledger was backfilled. Installed only the dedicated
`local.investing-ops.forward-paper` LaunchAgent and enabled
`MCP_FORWARD_PAPER_TRIAL_ENABLED=true`.

Trial **1**, connection 1, registered at **2026-11-27T19:50:42.830352Z** under
unchanged live policy **v4**. Frozen definition SHA-256:
`978df7471b714a50bd94ec8141de4a14d8317c0595571cd837a0806f949e56ff`.
Both books started with virtual cash **$500**, no positions, pending orders or
carry-in. The former internal signal-only cohort remains preserved; its recorder
is disabled (`MCP_FORWARD_SIGNAL_COHORT_ENABLED=false`) because this independent
portfolio study supersedes it. The external discovery/catalyst tasks and their
combined half-hour cadence were not changed.

The worker acknowledged its exact queue probe at **19:50:43 UTC**. The native
scheduler's **19:51:06 UTC** clock step atomically advanced both books to version
2. It correctly recorded the after-close inception date as **inadequate**, with
unknown opening/terminal samples and no backdated observations. Both books still
hold $500 cash, zero positions, zero orders/fills and no accounting/version
blocks. Read-only deterministic verification passed its one journal step, also
after a dedicated-worker restart; `/ready` remained healthy. Research health is
`ok`; this is operational readiness, not evidence of strategy returns. The next
regular session in the stored broker calendar is November 30, 14:30–21:00 UTC
(8:30 a.m.–3 p.m. Central), conditional on local uptime and source availability.

The applied live policy ID/fingerprint was rechecked against the frozen v4
snapshot and is unchanged. No live order, approval, selling control or risk limit
was changed. Account-scoped encrypted **Decision #519** records the owner's
choice, separate recommendation, actual activation and limitations. The next
stage is prospective coverage and later manual review; live adoption remains a
separate decision. Reviewed-cost expiry on December 31 remains a real stop and
will need an explicit versioned amendment before this longer study can continue
into 2027.
