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

## Research standards (adopted December 12, 2026)

These apply to every entry designed from this date. They were not in force for EH-001
or the Kalshi tests; those records are not re-labelled. The operating plan that uses them
is [the quant research program](QUANT-RESEARCH-PROGRAM.md).

1. **Multiple-testing ledger.** The scoreboard keeps a running count of pre-registered
   tests and survivors, with the number of survivors chance alone would produce. Each
   entry states, before its data is read, how many tests precede it. A survivor is
   "unproven" until an out-of-sample forward sample confirms it; a historical pass is
   never more than a reason to capture forward.
2. **Power before running.** Each entry states the smallest edge its sample could detect
   with the pre-registered interval (the minimum detectable effect), computed from the
   per-unit variance of an analogous test or from the sample itself before outcomes are
   joined. If that is larger than the edge the mechanism could plausibly produce, the
   entry is downgraded to a screen (below) or not run, and says so.
3. **Economic threshold.** The pass rule carries a minimum edge after all costs, in
   cents per contract or basis points per trade, below which a statistically clear
   result is still "not worth it" for this account's capacity and operating risk. The
   threshold is set from the capacity field, not from what the data later shows.
4. **Sizing under uncertainty.** When an entry passes, its sizing note uses the lower
   bound of the interval, not the point estimate, in a fractional Kelly with a hard cap
   from owner policy, and states the expected length and depth of losing streaks a true
   edge of that size produces. Nothing here sizes a live order; owner policy in code does.
5. **Regime and decay.** Every result is also reported by half, by calendar year, and
   under the fee schedule the account actually pays. A pass that rests on one period is
   reported as such and ranks below one that does not.
6. **Research log.** The queue in the program, with each idea's score and why it ranks
   where it does, is the log. Ideas considered and not run are listed with the reason.

**Overfitting: a discount, not a veto.** The owner's instruction is to look for history
of an idea working, weigh the risk that the history is fitted, and not reject an idea
for that risk alone. Two stages make that workable:

- **Screen (exploratory, labelled).** A bounded exploration on development data only:
  the number of variants tried is fixed in advance and recorded (default: at most five),
  every variant's result is kept, and the best result is reported next to what the best
  of that many null variants would show. A screen can rank ideas and choose the one
  specification that goes to confirmation. It never produces a verdict and never touches
  holdout data.
- **Confirmation (pre-registered).** One specification, one pass rule, holdout computed
  once. The pass rule's bar is raised by the screen's size: the entry states the
  adjustment used (default: the interval must clear the economic threshold, not zero,
  and the holdout must agree in sign and in rough size with development).

A pattern with history but no mechanism may enter the screen; it enters confirmation only
once its register entry has a mechanism. Holdout periods already viewed by any earlier
test on the same data are named and are never re-used as holdout.

## Register

| ID | Idea | Mechanism in one line | Status |
|---|---|---|---|
| EH-001 | CPI nowcast versus Kalshi monthly CPI prices | A public, daily-updated inflation nowcast is incorporated late or incompletely by a thin retail market | **rejected** December 12, 2026: the market beat the single-input nowcast model and the blend in development and holdout ([results](#eh-001-results-computed-2026-12-12-after-the-pre-registration)); round-2 inputs not started |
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

## EH-001 results (computed 2026-12-12, after the pre-registration)

Script: `research/kalshi/cpi_nowcast_test.py` (`dev`, then `holdout` once). Reports:
`research/kalshi/results/cpi-nowcast-dev.json` and `cpi-nowcast-holdout.json`.
Per-market rows stay in the git-ignored research storage. Order of events, all UTC on
December 12: pre-registration committed as `0733a0a` at 21:46:08; nowcast file
downloaded at about 21:47 and filed at 21:49:23; development scored at 21:53:42 and
written down; holdout scored once at 21:55:08.

### Step 1: the input and its vintages

- **File.** The Cleveland Fed publishes no spreadsheet or CSV. Its nowcasting page
  draws its charts from `/-/media/files/webcharts/inflationnowcasting/nowcast_month.json`
  (7,734,884 bytes, SHA-256 `289883c3f008233d96d37972b6d5784c95eead9177822c904a659dc6bc1505b5`,
  file comment `2026-12-11 00:00`), kept with a manifest under
  `storage/app/private/research/cleveland-fed-nowcast/`. It holds one chart per target
  month from July 2013 to December 2026 (162 months), each with a dated series of the
  daily nowcast for headline CPI, core CPI, PCE and core PCE month-over-month, plus the
  actual once released. Dates are `MM/DD` labels in chronological order; the year is the
  target month's year, advanced when the month label wraps. Every chart that has an
  actual CPI point starts its CPI series in the target month and has no CPI nowcast on
  the release day itself (159 of 159 checked).
- **Vintage dates exist**, so the historical test could run. The publisher's FAQ gives
  the update time ("every business day around 10:00 a.m. Eastern time"); the user's guide
  describes the chart as "the history of inflation nowcasts"; and the Cleveland Fed's
  2023 Economic Commentary (EC 2023-06) states that for 2013 Q3 onward it evaluates "the
  inflation nowcasts that were generated and published to the Cleveland Fed website in
  real time". A nowcast dated `D` was treated as available from 10:00 Eastern on `D`.
  Because Kalshi CPI markets close at 8:25 or 7:25 Eastern, the 1-hour decision uses the
  previous business day's nowcast (median age 21.5 hours) and the 24-hour decision the
  one before that. Whether the file was ever regenerated after a model change cannot be
  verified from the publisher's documentation; it is recorded as a limit, not assumed.
- **Fee context.** `KXCPI` in the stored December 10 series listing has fee type
  `quadratic_with_maker_fees` and multiplier 1. It was not needed: the trading rule was
  never scored (below).

### Sample and exclusions

534 settled KXCPI/CPI markets in 65 events, 413 with strike type `greater` (the other
121 excluded, as in Test 1). Development (close before 2025-06-01): 250 markets, 29
events, December 2022 to April 2025. Holdout: 163 markets, 18 events, May 2025 to
October 2026 (the October 2025 CPI that BLS never published has no market in the data;
the November 2025 event settled on BLS's 0.2 while the Cleveland Fed's own actual for
that month is 0.02, the one event where the two disagree; it is scored on Kalshi's value
as pre-registered). Nowcast vintages were available for every market at both horizons.
The market quote was the binding exclusion:

| Period | Horizon | Markets | No candle | One-sided or crossed | Scored | Months |
|---|---|---|---|---|---|---|
| Development | 24 h | 250 | 239 | 2 | **9** | 6 |
| Development | 1 h | 250 | 56 | 71 | **123** | 29 |
| Holdout | 24 h | 163 | 39 | 48 | **76** | 18 |
| Holdout | 1 h | 163 | 1 | 89 | **73** | 18 |

The 24-hour development set is too small to say anything. Median quote age at 1 hour:
7.4 hours in development, 29 minutes in holdout.

### Sigma (fitted once, on development)

Residual `V - nowcast` over the 29 development events, nowcast at the 24-hour vintage:
mean -0.053 percentage points (the nowcast ran high; every 2023 event is negative, by
0.14 to 0.22), sample standard deviation **0.1229**, above the 0.05 floor. The same sigma
was used at both horizons and in the holdout. The model has no bias term by design.

### Scores

Log loss (lower is better), clipped to [0.001, 0.999]; the only clipping was 5 model
probabilities in development. Difference = market minus model (or blend): positive would
mean the model is better. Intervals: 95% month-block bootstrap, 2,000 resamples, seed
20261212.

| Period | Horizon | n | Market | Model | Blend | Market - model (95%) | Market - blend (95%) |
|---|---|---|---|---|---|---|---|
| Development | 1 h | 123 | **0.339** | 0.485 | 0.372 | -0.146 (-0.250 to -0.035) | -0.033 (-0.075 to +0.014) |
| Development | 24 h | 9 | 0.436 | 0.451 | **0.432** | -0.015 (-0.154 to +0.174) | +0.004 (-0.063 to +0.095) |
| Holdout | 1 h | 73 | **0.282** | 0.394 | 0.325 | -0.112 (-0.183 to -0.052) | -0.043 (-0.073 to -0.016) |
| Holdout | 24 h | 76 | **0.274** | 0.386 | 0.319 | -0.112 (-0.177 to -0.055) | -0.045 (-0.073 to -0.022) |

Brier scores tell the same story: development 1 h market 0.104, model 0.164, blend
0.118; holdout 1 h market 0.082, model 0.126, blend 0.095. The coin flip scores 0.693
and 0.250.

**Verdict under the pre-registered rules: fail on the primary rule and fail on the
secondary rule, in both periods. "No edge found."** The market's log loss is lower than
the model's at the 1-hour horizon in development and holdout, with the whole bootstrap
interval on the market's side both times. The blend is also worse than the market: not
significantly in development, significantly in the holdout at both horizons. The trading
rule was therefore never scored, as pre-registered. No threshold, horizon, split or sigma
rule was changed after seeing results.

### Descriptive (computed after the verdict)

- Where model and market disagreed by more than 0.2 in probability, the model's side won
  11 of 42 times in development and 5 of 20 in the holdout.
- Market reliability at 1 hour in development: 31 markets priced under 0.1 settled YES
  3% of the time; 32 priced over 0.9 settled YES 97% of the time. The model's bins run
  from 0% to 91% over the same range and are too confident in both tails.
- The blend's holdout interval excludes zero on the wrong side, so the nowcast adds
  nothing to the market even at half weight.

**What it means.** By the morning of the release the Kalshi CPI price already contains
whatever the Cleveland Fed nowcast knows, and more. The nowcast's inputs (past CPI and
PCE, gasoline, Brent) are public and widely followed, and the market's traders have the
same inputs plus other forecasts. A thin retail book does not mean an uninformed one. The
one-parameter normal model also carried a 2023 bias the pre-registration forbade
correcting; a bias term would have helped in development and is exactly the kind of
after-the-fact fix the protocol rules out. Per the pre-registration this fail **ends the
single-input nowcast line**; EH-001's round-2 inputs (gasoline, used vehicles, rents) are
not rejected by it, but each would need its own mechanism argument for why it is not
already in the price, and this result makes that argument harder.

**Cautions.** Hourly candle quotes are stale (median 7.4 hours at 1 hour in development),
which biased the comparison toward the model and still did not help it. Candles carry no
size. 47 scored months is small, but the direction is the same in every cell of the table
above.

## Owner inputs that cannot be inferred

- ~~Whether the Cleveland Fed nowcast is an acceptable third-party input for research
  reads (public, no account, no credential). Round 1 does not start without that.~~
  Resolved December 12, 2026: the owner's instruction to "continue evaluating the next
  strategy and testing it" was taken as acceptance of this public, credential-free
  input, and round 1 ran the same day (results below). No other third-party input is
  accepted by this; each new one is a separate owner decision.
- Which of EH-002 to EH-005 to fill in next. EH-002 cannot be designed until the
  order-book capture has several weeks of depth; EH-003 is the nearest equity
  candidate because its data pipeline exists.
- Whether the live equity track should keep its current size as an execution proof,
  or pause new entries until a registered equity hypothesis passes. This register
  takes no position; it only records that EH-R01 is not expected to produce return.
