# Prediction paper — Phase C fixture accounting

December 6, 2026. Source-only, default off. This is the owner-requested **fixture-only
accounting milestone**, building on [Phase B](PREDICTION-MARKETS-PHASE-B.md). It does
not authorize deployment, actual event-contract orders or real-market simulated
entries. Existing equity/crypto strategy, capital, permissions and execution stay
unchanged. Prior uncommitted work is preserved; no framework/package upgrade.

## Scope and boundaries

`PREDICTION_MARKETS_ENABLED` and `PREDICTION_MARKETS_PAPER_ENABLED` both default false.
Both must be true for new accounts, reservations, fixture books and simulated fills.
A paper flag with the module disabled is refused. Neither command nor UI enables
flags. There is no scheduler, LLM call, inbound integration or broker adapter.
No public Kalshi/BLS data is fetched by the paper execution/accounting services.

Only twelve code-defined `synthetic_cpi_1` … `synthetic_cpi_12` scenarios are accepted.
They are local synthetic identities, with four correlation groups of three events.
They have no provider market ID, brokerage account, research signal or live buying
power. The scenario version freezes synthetic probability bounds and grouping.
Data explicitly labeled `synthetic_fixture` can supply whole-contract, one-cent
books for these scenarios only; external origins, IDs and unknown terms are refused.
Transcribing an observation into a fixture does not make it real-market performance.

Phase B forecasts still produce `eligible_for_paper=false`. They are never handed
to this simulator as approval or an entry signal. The acceptance demonstration
records discovery/evidence/forecast/evaluation and their refusal, then exercises
accounting from a separate, fixed synthetic scenario. Its hypothetical positive
conservative EV is a test assumption, not evidence of model quality. This deliberate
separation preserves all unresolved real-data gates rather than relabeling the
uncalibrated baseline as a qualified signal.

The implementation reuses `Decimal`, `BinaryEconomics` and shared `PaperFillPrice`.
The existing `PaperLedger` has spot equity/crypto portfolio identities and lifecycle;
binary payouts use a prediction-specific accounting adapter, not those portfolios.
There is no new strategy engine or second database writer outside Laravel.

## Versioned experiment and admission

`FixturePaperPolicy` freezes the configured starting cash, risk bounds, mode,
currency, synthetic fee/slippage and lifecycle assumptions into each immutable
account. Default starting cash is $100; limits use **initial cash**, never compound
with gains. Configuration changes apply only to a newly requested experiment.
Reusing the account request UUID with changed policy is refused; creating a new
experiment requires a new UUID and preserves all old history.

| Parameter | Initial value | Enforcement |
|---|---|---|
| Event worst-case loss | 2% | Filled remaining gross cost + entry fees + open-order reservations |
| Correlation group loss | 5% | All three synthetic events in a group, including reservations |
| Total open loss | 15% | All held/open exposure, no credit for hoped-for sales |
| Drawdown pause | 10% | Complete conservative NAV versus verified recorded peak |
| Synthetic fee | $0.02 per contract per fill | Explicit version, exact whole-contract multiplication |
| Adverse slippage | 10 basis points | Shared bid/ask fill math, rounded adversely to cents |
| Entry latency | 1 second | Source snapshot strictly after decision and at/after latency |
| Quote/mark age | 60 seconds | Source age, independently of receipt |
| Order life | 30 seconds | Expiry evaluated before any fill |
| Void | Refund remaining purchase notional | Keep incurred entry fees; explicit fixture rule only |

Risk bounds and cash are validated in code, with finite upper limits; event ≤ group
≤ total. Quantities and prices must be bounded quoted decimals, quantities whole
and prices in `(0,1)` on the cent grid. Both outcomes remain distinct; opening
opposite sides of the same event is unsupported and refused, including outstanding
opposing orders. Closing orders reserve quantities across all pending exits, with
no shorting or borrowing. Entry costs must have positive EV under the fixed
synthetic conservative scenario, independently of the Phase B forecast.

Admission rechecks owner scope, gates, pinned policy, account pause, settlement
state, conservative valuation, cash and all risk capacity inside the account lock.
Unknown marks block entries. Rejected valid requests leave sanitized immutable
reason/fingerprint records; existing intent UUIDs cannot silently change terms.
No fee, threshold, slippage, venue or risk setting comes from a provider payload.

## Persistence, execution and accounting

Migration `000045` adds seven tables in the existing `mcp_trading` schema:

- `pm_paper_accounts`: immutable owner, experiment request and frozen policy/hash.
- `pm_paper_journals` / `pm_paper_entries`: immutable action history and signed,
  balanced cash/reservation/inventory/fee/capital/realized entries.
- `pm_paper_orders`: immutable requests, bounds, quantities and deadlines.
- `pm_paper_books`: scoped synthetic source/receipt times, depth and fingerprints.
- `pm_paper_fills`: order/book/level evidence, price, quantity and fee.
- `pm_paper_settlements`: versioned declared fixture outcomes and reconciliation.

Foreign keys/unique identities and PostgreSQL triggers protect history. All seven
tables reject UPDATE/DELETE; corrections use new journals. Orders/positions/cash
are projections rebuilt by `FixturePaperState`, not mutable caches. Financial
PostgreSQL columns are `numeric(38,18)`; the SQLite fixture uses decimal **text** so
its numeric affinity cannot introduce binary floats. Every financial interface
accepts decimal strings and uses exact arithmetic/explicit rounding.

Every transition locks the immutable account row on PostgreSQL and commits its
journal, evidence and entries in one transaction. Creating an experiment credits
cash exactly once under the owner/request unique identity. Concurrent requests
serialize. Partial fills release price improvement and retain only the remaining
worst-case reservation. Cancellation/expiry releases the unfilled reservation;
closing orders reserve holdings instead of cash. No shared buying power is used.

Fills use asks for opens and bids for closes, strictly later source snapshots,
freshness, latency and limit checks. They consume depth by account/book/outcome/
ladder/level across orders. Duplicate sample keys or alternate aliases for the same
scenario/source instant cannot create new liquidity. Passive touch fills are not
modeled. Missing depth is unfilled, not guessed. Reprocessing a sample cannot fill
it twice. No database transaction spans an external request.

Each money journal sums to zero. Opening credit is capital, not profit. Reserves
move cash between available/reserved accounts. Fills transfer gross purchase cost
to inventory and expense fees once. Closing/settlement removes gross inventory and
records realized gross P&L; reporting allocates entry fees to realized/unrealized
P&L so fees are not double charged. Proportional basis allocation rounds explicitly
to 18 places and the final close takes all remaining basis.

Replay verifies journal balance, opening capital, reserved cash, inventory, fees,
realized amounts and nonnegative balances. It also checks fill origin, price,
latency/expiry/freshness, fee math, depth and settlement position evidence. Reports flag missing/inconsistent evidence without writing; a transition or explicit
reconciliation latches a pause instead of repairing records. A failed post-write
reconciliation rolls back the action before separately latching a pause. Damaged
projections never move money and NAV is unavailable until reviewed.

## Settlement, pauses and recovery

Pending/contested outcomes cancel unfilled orders but retain held quantities and
basis. Their NAV is unavailable; they are not losses or assumed $1 payouts. A final
fixture YES/NO outcome pays only remaining winning quantities. A fixture void
refunds their notional under the frozen rule, without refunding entry fees.

Versions must be consecutive. A retry of the same outcome/version has no financial
effect; changed content under an existing version is refused. Corrections compare
the replacement total payout with the prior payout and append only the difference,
without reopening or erasing settled positions. An unfunded debit stays pending
review, records its requested outcome/version, and pauses; cash never goes negative.
Unfilled-entry reservations are released. A later explicit retry can reconcile it
after funds are available, but cannot automatically resume entries.

Complete marks use available bid depth, adverse slippage and estimated closing fees.
Already consumed bid depth is excluded. Stale/missing/insufficient marks produce
unavailable NAV/unrealized P&L/drawdown, not zeros or assumed payouts. Reserved cash
is included once. Complete observations preserve the NAV peak; breaching the frozen
drawdown threshold latches a pause and cancels pending entries. Closing held
quantities and settlement recovery remain possible; neither reconciliation nor a
new snapshot resumes a paused account. There is intentionally no resume/reset
command in this increment. Operator review and a separately requested new experiment
preserve the paused history; they do not erase a pause or grant real trading rights.

The status view and recovery actions work with both entry flags off. They require
an authorized operator and an owned account. Recovery can pause, cancel/expire,
reconcile and apply declared synthetic settlement; it cannot create new orders or
simulate more fills while off. The new web page is read-only, protected by the
existing financial authorization/privacy middleware, excludes live-account forms,
and clearly labels all balances/history as synthetic. The service records UTC
synthetic effective times separately from actual record times. The demo is an
explicit retrospective synthetic exercise, never a reconstructed live fill.

## Synthetic acceptance and operator commands

After a separately reviewed deployment/migration and explicit operator enabling of
the two fixture gates (not performed by this task):

```sh
php artisan prediction:paper demo --fixture --actor=<operator-id> --request=<uuid>
php artisan prediction:paper status --actor=<operator-id> --account=<paper-id>
```

The fixed demo includes synthetic research evidence, its non-eligible evaluation,
an independent scenario order, two later partial fills, expiry and declared YES
settlement. Repeating its account request returns the same completed history;
it cannot recredit opening cash. Static fixture dates are preserved, with separate
recording time, and future effective times are refused. A partially completed demo
uses the same immutable request/sample/version identities on retry.

Manual review of the deterministic demo ledger (USD; reserve is part of cash):

| Step | Available cash | Reserved | Gross inventory | Fees expensed | Realized gross credit |
|---|---:|---:|---:|---:|---:|
| Opening | 100.00 | 0.00 | 0.00 | 0.00 | 0.00 |
| Reserve 3 at limit .56 + .02 fee | 98.26 | 1.74 | 0.00 | 0.00 | 0.00 |
| Later fill 1 at adverse .55 | 98.27 | 1.16 | .55 | .02 | 0.00 |
| Later fill 1 at adverse .56 | 98.27 | .58 | 1.11 | .04 | 0.00 |
| Expire remaining 1 | 98.85 | 0.00 | 1.11 | .04 | 0.00 |
| Fixture YES settlement pays 2 | 100.85 | 0.00 | 0.00 | .04 | .89 |

Final signed balances reconcile: `100.85 + .04 - 100 - .89 = 0`. Net realized P&L
is `.89 - .04 = .85`; NAV is `100.85` with no remaining position/reservation. These
are synthetic arithmetic acceptance results, not investment performance.

Recovery commands, also available when entry gates are off:

```sh
php artisan prediction:paper pause --actor=<operator-id> --account=<paper-id>
php artisan prediction:paper expire --actor=<operator-id> --account=<paper-id>
php artisan prediction:paper reconcile --actor=<operator-id> --account=<paper-id>
php artisan prediction:paper settle --fixture --actor=<operator-id> --account=<paper-id> --scenario=synthetic_cpi_1 --outcome-version=2 --outcome=no
```

Choose the next version and intended declared fixture outcome deliberately; the
example is not an instruction to correct a particular account. No action accepts
an arbitrary broker market or submits/changes a brokerage order. CLI failures are
sanitized. `/mcp/prediction-paper/{account}` exposes owned status, orders, positions
and immutable journals; the research page links the latest ten owned experiments.
No web mutation endpoint or real-trade button is added.

## Verification, migration and next step

Use existing lockfiles: PHP 8.5.12, Laravel 12.70.0, Brick Math 0.14.8 and PHPUnit
11.5.55. No dependency change. Tests use frozen time, synthetic users/books and
HTTP stray-request prevention. Failure coverage includes default-off boundaries,
wrong owner, external origins, decimal validation, reservations/caps, shared depth,
partial/cancel/expiry, exits/oversell protection, unknown marks, drawdown, pending/
void/corrected settlement, unfunded corrections, durable pauses, transaction rollback
and restart, research refusal, authenticated history and idempotent demo. Separate
PostgreSQL worker processes test concurrent account creation, risk admission, fill
consumption and settlement, plus all seven tables' triggers, placement and migration
rollback refusal/re-execution. Final focused PostgreSQL: **84 tests / 477 assertions**; SQLite: **80 / 356**.
Full PostgreSQL: **1,022 / 7,059**, one existing console action-allowlist failure
(`mcp.live.decision` absent from the original test allowlist) and one skip. Build,
Composer validation/platform checks, Pint and diff checks passed. Exact commands
and the preserved baseline failure are in the development checklist.

Migration `000045` is additive with no backfill. Only the guarded PostgreSQL test
database was migrated. Deployment/runtime grants, configuration changes and actual
browser visual review were not performed. Use the existing operator guide for any
future deployment: verify database/search path, back up, apply with the migration
credential, verify runtime grants and rebuild assets. Rollback disables both fixture
gates and retains immutable tables; `down()` deliberately refuses deletion. No
scheduler/worker needs starting for these manual fixture actions.

The fixture accounting milestone is complete; real-market paper admission is still
blocked. Verified per-market rules, first-release vintage history, quote/depth times,
versioned actual fees, calibration and settlement provenance remain open data gates.
The next planned phase is **D: point-in-time historical evaluation**, starting with
vintage-safe datasets and deterministic fixture replay. Missing historical executable
quotes/costs must yield forecasting-only results, never tradable P&L. No live event
contract capability or activation is part of any milestone delivered here.
