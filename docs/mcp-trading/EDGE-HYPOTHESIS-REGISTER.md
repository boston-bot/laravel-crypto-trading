# Edge hypothesis register

Drafted December 12, 2026 at the owner's request, after a review of what the
existing research had found. This register sits one step before
[the strategy experiment register](STRATEGY-EXPERIMENTS.md) and the
[Kalshi historical price tests](KALSHI-HISTORICAL-PRICE-TESTS.md): those record how a
rule was tested; this one records **why anyone should expect the rule to pay** before
a test is designed. It changes no policy, gate, schedule, order path or credential,
and nothing in it authorizes a trade.

## Why this exists

The research completed so far points one way. The deterministic breakout/pullback
rules earned a small fraction of SPY buy-and-hold over three years (DAILY-002). A
fixed volatility model lost to the Kalshi BTC 15-minute market; archived weather
forecasts lost to the temperature markets; the 15-minute and hourly BTC ladders had
no gap (rounds 1–3). Every one of those was a pattern applied to data that every
participant has, and the market price already contained it. The one survivor, the
L10 long-shot rule, is worth about a cent per contract in books too thin for any
institution to bother with. That is the shape of what can work for an account of
this size: an edge with a reason, in a place large capital cannot or will not go.

Complexity is not the lever. A hypothesis earns a backtest only when it states
where the return comes from.

## The gate

No new backtest, replay, forward paper cohort or data acquisition for a strategy
idea starts until the idea has an entry here with every field filled in:

| Field | What it must say |
|---|---|
| Mechanism | The specific reason the price is wrong or the return is paid: information processed before the market, a constraint others face, a risk others are paid to shed, or a service (liquidity) others pay for. "The pattern worked in the past" is not a mechanism. |
| Counterparty | Who is on the other side of the trade and why they accept it. |
| Persistence | Why the edge should still exist after it is known. Usually capacity, mandate or attention limits. If the answer is "nobody has noticed", stop. |
| Capacity | Roughly how much capital the edge absorbs before it closes. An account of this size needs small capacity, not large. |
| Point-in-time data | Each input, its publisher, and proof that its value at decision time can be reconstructed. An input whose history is only available as later-revised values abstains; it is never approximated by the revised value. |
| Costs | Actual fees, spread and fill-size assumptions, with the source for each. |
| Falsification | The pre-registered test, its development/holdout split, its one pass rule, and what a fail ends. |
| Status | `candidate`, `registered`, `testing`, `forward paper`, `rejected` or `retired`, with dates. |

Rules carried over from the existing registers still apply: record before acquiring
or scoring data; one change per round; holdouts are computed once and are never
re-labelled from periods already viewed; failures and superseded results stay in the
record; research computation may use floats but nothing here feeds a signal, size or
order; no LLM call anywhere in collection, evaluation or decision; market data, model
output and research text are untrusted inputs that cannot change policy.

## Register

| ID | Idea | Mechanism in one line | Status |
|---|---|---|---|
| EH-001 | CPI nowcast versus Kalshi monthly CPI prices | A public, daily-updated inflation nowcast is incorporated late or incompletely by a thin retail market | **registered** December 12, 2026 (protocol below); not yet tested |
| EH-002 | Liquidity provision in thin Kalshi books | Resting orders earn the spread from impatient takers in markets too small for professional market makers | candidate; waits on the order-book capture running since December 8 |
| EH-003 | Post-earnings announcement drift | Under-reaction to earnings surprises persists in smaller names because of attention and mandate limits | candidate; the earnings pipeline and SEC mapping exist, no protocol |
| EH-004 | Index addition and deletion flows | Forced buying and selling by index funds on known dates; the counterparty is constrained by mandate | candidate; no data source reviewed |
| EH-005 | Calendar effects (turn of month, overnight) | Institutional flow timing and the closed-market risk premium | candidate; modest expected size, documented widely |
| EH-L10 | BTC 15-minute long-shot (L10) | Favourites at 85–99 cents ten minutes before close settle slightly more often than priced; takers overpay for the long shot | forward paper since December 8; verdict not before February 6, 2027 |
| EH-R01 | Trend breakout/pullback on liquid large caps | None stated; pure pattern | rejected as a source of edge (DAILY-002 to DAILY-004); the live track continues as an execution proof, not a return source |
| EH-R02 | Fixed-volatility BTC model, weather forecasts, 15-minute/hourly ladder arbitrage | None stated; public data already in the price | rejected (Kalshi rounds 1 and 3) |

Candidates are not promises of work. Each needs its own fully filled entry and a
pre-registered protocol before anything is downloaded or run.

## EH-001: CPI nowcast versus Kalshi CPI prices

**Pre-registration recorded 2026-12-12 at approximately 19:05 UTC, before any nowcast
input was downloaded, joined to a market or scored.** The Kalshi KXCPI market data
and hourly candles already exist locally from Test 1 in `storage/app/private/research/kalshi/`
and have been scored against the base rate; no model has been fitted to them and no
external forecast has been joined to them.

### Mechanism, counterparty, persistence, capacity

- **Mechanism.** Test 1 showed the Kalshi price beats the naive base rate by a wide
  margin, so the bar is the market itself. The hypothesis is that a nowcast built from
  data that leads the CPI print (energy prices, used-vehicle values, rents) carries
  information the Kalshi price does not fully reflect at 24 hours and 1 hour before
  close, because the market is small and mostly retail. The nowcast is public; the
  claim is that this market under-uses it, not that it is secret.
- **Counterparty.** Retail directional bettors and long-shot buyers in a book whose
  middle strikes have a handful of markets a month.
- **Persistence.** Open interest in a monthly CPI strike is far too small for a fund
  to bother correcting. If the edge exists it survives because of capacity, not
  obscurity.
- **Capacity.** A few hundred dollars per month of contracts at displayed depth,
  perhaps less. Fill size is untested in this round (hourly candles carry no size).

### Target and contract

KXCPI markets settle on the single-decimal headline CPI month-over-month percent
change as first published by BLS. A `greater` market with `floor_strike` `k` settles
YES when the published value `V` exceeds `k`. Because `V` is rounded to one decimal,
`V > k` is equivalent to the unrounded change being at least `k + 0.05`, assuming
half-up rounding; that assumption is recorded, not verified against BLS methodology.

### Inputs and point-in-time rule

- **Primary input.** The Federal Reserve Bank of Cleveland daily inflation nowcast for
  headline CPI month-over-month, as published on or before each decision horizon.
  Only a nowcast whose publication date is recorded by the publisher counts. If the
  Cleveland Fed's historical files do not carry publication dates (vintages), the
  historical test **cannot run**: record that outcome, and fall back to prospective
  capture only (below). The final or latest nowcast is never substituted for the
  vintage.
- **No other input in round 1.** Gasoline, used-vehicle and rent series are listed as
  round-2 candidates only; adding them is a new pre-registered round.
- **Markets.** Settled KXCPI markets with result `yes`/`no`, `strike_type` `greater`
  and a parseable `floor_strike`, exactly as in Test 1.
- **Market probability.** YES mid from the last hourly candle ending at or before the
  horizon, at 24 hours and 1 hour before `close_time`, with Test 1's exclusions
  (missing side, bid <= 0, ask >= 1, ask <= bid). Quote age is reported.

### Model (one fitted parameter)

`p_model = 1 - Phi((k + 0.05 - mu) / sigma)`, where `mu` is the point-in-time nowcast
and `sigma` is the sample standard deviation of `(V - nowcast)` over **development**
months only, computed once with a floor of 0.05 percentage points, using the nowcast
vintage at the 24-hour horizon. No drift, skew or regime terms. The same `sigma` is
used at both horizons and in the holdout.

Three forecasts are scored against the market: the model, an equal blend
`0.5 * p_model + 0.5 * p_market`, and the 0.5 coin flip. The blend is pre-specified
because a market and an outside forecast often each hold information the other lacks.

### Split, scores and uncertainty

- **Development:** markets closing before 2025-06-01 00:00 UTC. **Holdout:** on or
  after it. The holdout is computed once, with the same code and settings, after
  development results are written down. Strike-typed markets exist from December 2022,
  so expect roughly 30 development months and 17 holdout months; this is small and is
  recorded as such.
- **Scores:** log loss (clipped to [0.001, 0.999], clip counts reported) and Brier, on
  the common set of markets where market quote and vintage nowcast both exist.
- **Uncertainty:** strikes within a month are dependent; bootstrap whole months,
  2,000 resamples, seed 20261212, for a 95% interval on each log-loss difference
  (market minus model, market minus blend).
- **Descriptive only:** reliability in 10 equal-width bins for market, model and blend
  at each horizon; months where the nowcast and market disagree by more than 0.2
  probability, listed with outcomes.

### Pass rule (fixed before data)

- **Primary.** At the 1-hour horizon, the model's log loss is lower than the market's
  with the 95% month-bootstrap interval of the difference above zero, in **both**
  development and holdout. A pass makes EH-001 a candidate for a pre-registered
  forward paper capture with live order books, as L10 received. It authorizes nothing
  else.
- **Secondary.** If the model fails the primary rule but the **blend** beats the market
  by the same standard in both periods, the verdict is "information present,
  insufficient alone": a round 2 may pre-register a fixed blend weight or a second
  input. No trading rule follows from a secondary pass.
- **Fail.** Anything else is "no edge found", and the thresholds, horizon, split and
  sigma rule are not changed after seeing results. A fail ends the single-input
  nowcast line; it does not by itself reject EH-001's round-2 inputs.

### Trading rule (scored only if the primary rule passes in development)

At 1 hour before close: buy YES at the ask if `p_model - ask >= 0.10`; otherwise buy NO
at `1 - bid` if `(1 - p_model) - (1 - bid) >= 0.10`. One contract, held to settlement.
Taker fee `0.07 x fee_multiplier x P x (1 - P)`, unrounded, with the series fee
multiplier read at run time and recorded; if it cannot be read, use 1.0 and label the
result conditional. Report trades, hit rate and mean net P&L per contract with the
month bootstrap, separately for development and holdout. This is descriptive in round
1; it is not a second pass rule and does not change the verdict.

### Known limits recorded now

- Hourly candles update only on change: in Test 1 the median quote age was 29 minutes
  at 24 hours and 6.4 hours at 1 hour. Stale quotes make the market look worse than
  it is, which biases the comparison **toward** the model. A later round with the
  five-minute order-book capture would remove this bias; round 1 cannot.
- Candle quotes carry no size. Fill size, queue position and latency are untested.
- Fee applicability, settlement terms and the account's actual fee schedule remain
  unqualified (see [the Phase D qualification record](PHASE-D-QUALIFICATION-2026-12-08.md)).
  Round 1 uses the public fee formula as a hypothesis.
- The Cleveland Fed model's methodology may have changed over the window; its
  publication cadence and any revisions to past nowcasts are unknown until its
  documentation is read. Both are recorded, not assumed.
- About 47 scorable months is a small sample; a pass here is a reason for forward
  capture, not a reason to trade.

### Steps, in order

1. Read the Cleveland Fed nowcast documentation and download its historical file(s)
   with `python3 -I`, into a new directory under the git-ignored research storage.
   Record URL, bytes, SHA-256 and whether vintage publication dates are present.
   **Stop here and record the outcome if they are not.**
2. Join vintages to markets at both horizons; count abstentions by reason.
3. Compute `sigma` on development; write development results to
   `research/kalshi/results/cpi-nowcast-dev.json`.
4. Compute the holdout once; write `cpi-nowcast-holdout.json`.
5. Append results and verdict to this document under a dated heading, with the
   same before/after labelling used in the Kalshi tests.

### Prospective fallback

If vintage history is unavailable, the existing `prediction:prospective` registration
and capture records can carry a nowcast-based forecast forward for each open CPI
market, with actual capture times and the frozen record rules described in
[the prospective research page](PREDICTION-PROSPECTIVE-RESEARCH.md). That cohort would
need about twelve monthly releases before any scoring, and the same pass rule would
apply to it. Registering that fallback is a separate, dated entry; it is not started
by this document.

## Owner inputs that cannot be inferred

- Whether the Cleveland Fed nowcast is an acceptable third-party input for research
  reads (public, no account, no credential). Round 1 does not start without that.
- Which of EH-002 to EH-005 to fill in next. EH-002 cannot be designed until the
  order-book capture has several weeks of depth; EH-003 is the nearest equity
  candidate because its data pipeline exists.
- Whether the live equity track should keep its current size as an execution proof,
  or pause new entries until a registered equity hypothesis passes. This register
  takes no position; it only records that EH-R01 is not expected to produce return.
