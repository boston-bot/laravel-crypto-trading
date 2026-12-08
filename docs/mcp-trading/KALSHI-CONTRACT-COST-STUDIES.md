# Contract-bound Kalshi cost studies

The next [authenticated-stream increment](KALSHI-STREAM-EVIDENCE.md) now provides
bounded private sequence/clock evidence and a successful native two-book preflight.
It retains all quote-time, semantic, fee, vintage and calibration blockers.

Deployment follow-up: committed/deployed **`980745e`**, migration `000048` batch 29,
verified December 7 at 03:15 UTC (December 6 Central). Research/observation/paper
remain disabled; all prior flags/environment were preserved. Verified encrypted
backup/restore, schema/grants/immutability and readiness/privacy checks passed.
[Actual rollout evidence](DEVELOPMENT-CHECKLIST.md#kalshi-research-deployment-verified-december-6-central--december-7-utc).

December 6, 2026 initial source checkpoint, before deployment. Extends
[public market-data observations](KALSHI-MARKET-DATA-EVIDENCE.md). It implements
exact hypothetical fill costs and contract-change guards, not verified account
fees, execution-grade quotes, demo execution or real-market paper eligibility.

## Delivered behavior

`prediction:cost-study` requires an existing authorized operator, an owned Kalshi
CPI discovery snapshot and a successful owned depth-observation result that binds
that exact snapshot/source/rule identity. Synthetic discovery and another cost
study cannot substitute for the original observation. Input/source fingerprints,
operator scope and observation availability are checked before reading providers.

The command accepts explicitly hypothetical fills for one logical buy or sell order
and an explicit balance-precision assumption. It makes three bounded credential-free
GETs: selected CPI market detail, its CPI event metadata with `exclude_markets=true`,
and fixed `KXCPI` series metadata. Tickers are selected from stored identities and
validated before URL construction. Arbitrary URLs/queries, credentials, redirects
and retries are unavailable. HTTP retains the existing timeouts and two-MiB bound.

The result freezes current decoded responses, original response hashes, retrieval
times and the original snapshot/observation fingerprints. The selected market,
event, series and exchange 0 identities must match. Future/invalid market metadata
time is rejected; metadata time is never treated as book time.

Rule text, strike, payout, tick structure and close time must match the discovery
record exactly. Changes to optional expiry, settlement, strike-bound or early-close
fields also count as changes. Contract/terms URL references must match the original
observation. Changed contract material/reference, a closed/unknown market, or an
unsupported fee model produces unavailable costs with explicit reasons. It never
silently approves new rules or follows a document URL. An unchanged URL does not
prove unchanged document bytes or verified settlement semantics.

Event fee overrides take precedence over the series fields only when the type and
multiplier are both present. A partial override is rejected. Null/omitted overrides
mean no override reported. `quadratic`, `quadratic_with_maker_fees` and
`quadratic_with_combo_maker_fees` have reviewed calculation mappings; `flat` and
unknown models remain unavailable. Missing/malformed rates do not become zero.

## Exact conditional fee model

`KalshiFillFees` uses the existing PHP `Decimal`/Brick Math utility. Every rate,
multiplier, price, quantity, fee and cash flow is a quoted decimal; floats, exponent
notation, excessive precision, duplicate fill IDs and mixed buy/sell directions
within an order are rejected. At most 100 explicitly hypothetical fills are accepted.
Prices have at most four decimal places, quantities at most two; source-bound
studies additionally require the original contract's tick grid.

The versioned configuration `prediction_markets.kalshi_fee_model` freezes rates,
maker factors, source references and model/rounding versions into each study. The
initial assumptions use taker coefficient `0.07` and maker factors `0`, `0.25` or
`0.5` according to the reported fee type, multiplied by the reported effective
series/event multiplier. CPI is **not** assumed maker-free: a reported maker-fee
type produces its nonzero maker coefficient. The original fixture paper policy
and its synthetic flat fees are unchanged.

For each supplied fill the model computes:

1. Model fee `coefficient × multiplier × quantity × price × (1-price)` and trade
   fee rounded upward to six decimal dollars.
2. Signed notional revenue (negative for a buy), then `revenue - trade_fee` rounded
   **downward**, including negative values, to the explicitly selected balance grid.
3. The rounding fee needed for that grid, carried across every fill of the order.
4. An accumulated rounding rebate in grid increments, capped so the current net
   fee never goes negative. Unrebated carry remains explicit.

Net fees, signed cash changes, all fee components and carry are returned per fill
and in total. Maker/taker transitions keep the same order accumulator. Recomputing
the frozen fill list starts from zero and yields identical results; there is no
hidden process state. Buy and sell studies are separate logical orders/accumulators.
No exit, settlement, void or cancellation charge is invented or automatically added.

The caller must explicitly assume balance precision `0.0001` or `0.01`. It is not
inferred from API-key ownership, a broker account or a subscription. Account
entitlements/discounts, future fee changes and a hash-bound historical official fee
schedule remain unverified. These are **conditional cost calculations**, not an
all-in executable fee quote. No spreadsheet/LLM input can change account policy.

## Persistence and recovery

`ResearchReadJournal` now shares the existing `pm_data_requests` / `pm_data_results`
claim/publication logic between depth observations and cost studies. Versioned
input fingerprints keep the two request types distinct. Existing depth request
fingerprints are preserved. User-row serialization, immutable history and unique
terminal results still enforce a single read sequence for concurrent copies of a
UUID. Reusing a UUID for different inputs/configuration is refused; a completed
request returns its original result without HTTP.

An interrupted request remains `pending_or_interrupted`; there is no automatic
restart/replay. An explicit new UUID makes a new present-time read. Authorization
is rechecked at staging and publication, and current process-loaded gates are
checked before retaining successful provider evidence. Errors retain only a fixed
sanitized rejection. Dry runs perform reads/calculation without writing requests
or results. No retrospective observation or broker fill is manufactured.

No additional migration or backfill is needed. This source work depends on the
previous increment's migration `000048`. At the initial source checkpoint only the
dedicated test schema was migrated; the deployment follow-up above records the
later operator migration. Rollback disables observation reads and preserves history.

## Commands and gates

After separately reviewed deployment and explicit research/observation activation:

```sh
php artisan prediction:cost-study --actor=<id> --request=<uuid> --snapshot=<id> --observation=<result-id> --precision=0.0001 --fill=buy,taker,0.50,1.00 --fill=buy,maker,0.49,2.50 --dry-run
```

Remove `--dry-run` only to persist the research study. Repeat `--fill` in hypothetical
fill order; repeated UUIDs return the original result. The CLI prints fixed labels,
validated hypothetical fee/cash totals and blockers, never provider instructions
or source links. A cost-unavailable result has null totals, not zero. It is not a
proposal to submit the supplied quantities or prices.

Both research and `PREDICTION_MARKETS_OBSERVATIONS_ENABLED` must be enabled. Source
defaults remain off. No existing operator flag, risk policy, cash, credential,
schedule, UI, paper account or brokerage state was changed by this work. There is
no new LLM, scheduler, strategy engine or order/preview/cancel surface.

Every result remains `eligible_for_paper=false` and `execution_authorized=false`.
No existing forecast, entry gate, simulated ledger or live boundary consumes these
studies. Quote source time, first-release vintage, semantic review and calibration
remain blockers. WebSocket `sending_ts_ms`, per-market exchange clock, delta time
and local receipt time are distinct; none is silently substituted for a missing
authoritative quote source time. Authenticated streaming capture is not implemented
or exercised by this increment.

## Verification and next milestone

Tests cover the official rounding example's supplied model-fee arithmetic,
independent partial-fill/single-fill equivalence, buy/sell grids, fractional counts,
maker/taker carry and rebate caps, restart/replay, event overrides, changed rules,
changed document URLs, unavailable/unknown fees, invalid scopes/times, revocation,
upstream failures, disabled/dry-run behavior and absence of orders/forecasts.
Three concurrent PostgreSQL study workers make exactly three HTTP calls in total,
producing one immutable study result. Existing observation concurrency and immutable
triggers remain tested. Final targeted PostgreSQL: **183 tests / 1,009 assertions
passed**; SQLite prediction/unit tests: **177 tests / 827 assertions passed**.
Full PostgreSQL: **1,121 tests / 7,591 assertions, one pre-existing console-action
allowlist failure and one skip**. The failure still omits `mcp.live.decision` from
the unchanged reviewed-action list. Composer validation/platform, final Pint and
diff checks passed. No frontend assets or views changed. Exact commands are in the
development checklist.

Primary sources reviewed: [fee schedule including CPI maker exceptions](https://kalshi.com/docs/kalshi-fee-schedule.pdf),
[per-fill rounding/accumulators](https://docs.kalshi.com/getting_started/fee_rounding),
[event overrides](https://docs.kalshi.com/api-reference/events/get-event),
[series fee types](https://docs.kalshi.com/api-reference/market/get-series),
[cached market detail](https://docs.kalshi.com/api-reference/market/get-market),
and [WebSocket timestamp/clock semantics](https://docs.kalshi.com/websockets/orderbook-updates).
No live requests to the newly added detail/event paths were performed; new-path
behavior is verified with fake HTTP and official contracts. Operator deployment
was subsequently verified in the follow-up above; feature activation remains off.

Next: authenticated timestamped stream provenance and hash-bound contract/fee
document review. Then vintage-safe evidence/calibration can qualify real-market
paper work. Account identity/cash-flow completeness and a separately bounded demo
milestone remain independent gates before production execution.
