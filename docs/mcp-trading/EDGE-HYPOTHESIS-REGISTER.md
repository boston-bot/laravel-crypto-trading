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
| EH-003 | Post-earnings announcement drift in small and mid caps | Under-reaction to earnings news persists in smaller names because of attention and mandate limits | **rejected** December 13, 2026: fail on both rules in both periods; the drift after a two-day delay is a few tenths of a point before costs, smaller than the cost of trading it ([results](#eh-003-results-computed-2026-12-13-after-the-pre-registration)) |
| EH-004 | Index addition and deletion flows | Forced buying and selling by index funds on known dates; the counterparty is constrained by mandate | candidate; no data source reviewed |
| EH-005 | Calendar effects (turn of month, overnight) | Institutional flow timing and the closed-market risk premium | folded into the EH-S01 screen (candidates S1 and S2), December 13, 2026 |
| EH-S01 | Held-data anomaly screen: five published anomalies on the bars already downloaded for EH-003 | Each candidate's mechanism is stated in its row; the screen ranks them on development data only and promotes at most one to a confirmation entry | **registered** December 13, 2026 ([protocol](#eh-s01-held-data-anomaly-screen)); exploratory, no verdict |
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

## EH-003: post-earnings announcement drift in small and mid caps

**Pre-registration recorded 2026-12-12, before any EDGAR or Alpaca data for this test
was downloaded.** Designed under the research standards above; the first entry to carry
a power estimate and an economic threshold. Thirteen pre-registered tests precede it
(ten prediction-market tests, three equity experiments DAILY-002 to 004).

### Mechanism, counterparty, persistence, capacity

- **Mechanism.** After an earnings announcement, prices of smaller companies keep moving
  in the direction of the announcement reaction for weeks. The reason is attention and
  mandate: few analysts and no index-tracking flow follow these names, so the
  information in the announcement is absorbed slowly, and the funds that could correct it
  cannot hold positions small enough to matter.
- **Counterparty.** Holders who sell good news early to lock in gains, and holders who
  are slow to sell bad news (disposition effect), plus liquidity-driven flow that ignores
  the announcement.
- **Persistence.** Documented since the 1960s and still present in small caps in recent
  decades, precisely because the capacity is too small for institutions. If it has
  disappeared since 2020, this test will say so; that is a legitimate outcome.
- **Capacity.** Thousands of dollars per name in the $100M–$1B bucket before the spread
  widens; far more than this account needs. Capacity is not the constraint; costs are.

### Universe (point-in-time where the data allow)

- US common stocks listed on NYSE, NASDAQ, AMEX, ARCA, BATS or NYSEARCA according to the
  Alpaca assets list, **both active and inactive**, mapped to an SEC CIK whose EDGAR
  entity type is `operating` (this excludes funds and ETFs). The mapping uses the SEC's
  current `company_tickers.json` plus the ticker fields in each registrant's submissions
  file, so companies that no longer file are under-represented. That survivorship is a
  known limit (below); the share of inactive symbols with and without a CIK is recorded.
- **Formation filters**, evaluated at the close of day +1 (defined below) using only
  data available then: close ≥ $5; market capitalization between $100M and $5B, where
  shares outstanding is the latest `dei:EntityCommonStockSharesOutstanding` fact filed
  before that date; median daily dollar volume over the prior 60 sessions ≥ $1M.

### Events and timing

- An event is an 8-K filing whose items include `2.02` (Results of Operations), taken
  from the registrant's EDGAR submissions, with its `acceptanceDateTime`. One event per
  company per 20 trading days (the first wins).
- **Day 0** is the session in which the announcement was tradable: the acceptance date's
  session if accepted before 09:30 Eastern; the next session if accepted at or after
  16:00 Eastern or on a non-session day; the acceptance date's session otherwise, with the
  count of such intraday acceptances reported.
- **Signal: earnings announcement return (EAR)** = the stock's return from close(day −1)
  to close(day +1) minus the equal-weighted return of all universe stocks with bars on
  those sessions. It is model-free, needs no consensus data, and is known at close(day +1).
- **Ranking.** Each event's EAR is ranked against the EARs of all events in the trailing
  252 sessions (at least 300 of them; otherwise the event is a warm-up observation and is
  not scored). Quintile 5 (highest EAR) is the long leg, quintile 1 the short leg.
- **Holding.** Enter at close(day +2), exit at close(day +61): 60 sessions. A stock that
  stops trading before day +61 exits at its last available close, with the count reported.
- **Return.** Excess return = stock return over the holding window minus the
  equal-weighted universe return over the same window (both from split-adjusted SIP daily
  closes; dividends are not included on either side). The long leg's excess over SPY is
  reported descriptively, because the account can only hold the long leg.

### Costs

Robinhood commission zero. Spread and slippage, applied per side at entry and exit: 10 bp
half-spread plus 5 bp slippage for market cap $1B–$5B; 25 bp plus 5 bp for $100M–$1B.
Round trip 30 bp and 60 bp. These are assumptions, not measurements (SIP quote history is
not pulled in round 1); a doubled-cost sensitivity is reported.

### Split, scores, uncertainty

- **Data window.** Alpaca bars from the earliest date the app's reader allows (about
  2,400 days before the download, roughly May 2020) to the last completed session.
  Events in the first 252 sessions are warm-up for the ranking.
- **Development:** events with day 0 before 2024-01-01. **Holdout:** events with day 0
  from 2024-01-01 whose day +61 is inside the data. The holdout is computed once, after
  development is written down, with the same code and settings. Earlier equity holdouts
  (2021-10-20–2023-10-19, 2025-10-20–2026-10-19) were on 23 named large caps under
  different rules; they are named here and are not treated as untouched.
- **Statistic.** Mean per-event excess return after costs, for Q5 − Q1 (long minus
  short) and for Q5 alone. Intervals: 95% block bootstrap over calendar months of day 0,
  2,000 resamples, seed 20261212.

### Power (estimated before data; recomputed by the implementer before outcomes are joined)

Expected events after filters: roughly 1,200–1,800 names, four per year, about three
development years and two and three-quarter holdout years, so about 3,000–4,000 events
per quintile in development and 2,500–3,500 in holdout. Small-cap 60-session excess
returns have a standard deviation near 20%. Naive standard error of the Q5 − Q1 mean is
then about 0.45%; month clustering roughly doubles it. **Minimum detectable effect:
about 1.5–1.8 percentage points per event at 95%.** Published small-cap drift over this
horizon is 2–5 points historically and 1–3 in recent decades, so the test can detect a
plausible effect but not a faint one. Before joining signals to outcomes, the implementer
computes the actual event counts and the development-period standard deviation of
60-session excess returns across all universe stock-dates, records the implied MDE, and
labels the run **underpowered** if it exceeds 2.5 points. An underpowered run still runs.

### Economic threshold and pass rules (fixed before data)

- **Threshold.** +1.0 percentage point per event after costs for Q5 − Q1. Below that the
  edge is within one cost assumption of zero and not worth the operating risk.
- **Primary (mechanism).** In **both** development and holdout: the Q5 − Q1 mean excess
  return after costs has a 95% month-bootstrap lower bound above zero **and** a point
  estimate at or above +1.0 point. A pass means the drift exists in this universe and
  period. A fail ends the EAR-drift line in small and mid caps; it does not by itself
  reject other earnings-based signals.
- **Tradability (required for any forward proposal).** In both periods the Q5 mean
  excess return after costs over the equal-weighted universe has a lower bound above zero
  and a point estimate at or above +0.5 point. The account cannot short, so a primary pass
  without this is "mechanism present, not tradable here" and goes to round 2 (a
  long-only design), not to forward paper.
- **Regime reports (descriptive, not part of the verdict).** Results by half of each
  period, by calendar year, by size bucket, under doubled costs, and with the exit at
  day +21 and day +41. Long-leg excess over SPY. Count of intraday acceptances and of
  events exiting early.

### Sizing note (applies only on a pass)

Fractional Kelly at one quarter, using the lower bound of the Q5 excess-return interval
and the observed per-event variance, capped by owner policy (risk per trade and maximum
position in code), spread over at least 20 concurrent names. Report the expected length
and depth of losing streaks a true edge of the lower-bound size produces at that sizing.
Nothing here sizes a live order.

### Known limits recorded now

- **Survivorship.** Companies that stopped filing before the download are missing from
  the CIK mapping; names that delisted after poor results are the ones most likely
  missing, which flatters the long leg and weakens the short leg. The share of inactive
  symbols with and without a mapping is reported, and the long-only tradability result is
  read with that bias in mind.
- Acceptance time is the filing time; a press release can precede the 8-K by minutes to
  hours. Entering at close(day +2) makes the signal robust to that.
- Shares outstanding from a 10-Q cover page can be a quarter stale; market cap buckets
  are approximate.
- Returns exclude dividends on both sides; spreads are assumed, not measured; SIP bars are
  consolidated closes, not fills.
- EDGAR bulk files and Alpaca SIP history are the only inputs. Alpaca's coverage of
  inactive symbols is verified in step 1 and recorded; if it is poor, the universe is
  effectively survivors and the entry says so.

### Steps, in order

1. **Owner input (blocking).** The SEC fair-access policy requires a declared automated
   tool identity with a contact address. The owner supplies the `SEC_EDGAR_USER_AGENT`
   string to use for research reads. Nothing is downloaded from `sec.gov` before that.
2. **Download with manifests** into `storage/app/private/research/pead/`: EDGAR bulk
   `submissions.zip` and `companyfacts.zip` (from `www.sec.gov/Archives/edgar/daily-index/`
   `bulkdata/` and `xbrl/` respectively) and `company_tickers.json`, at most one request
   every 150 ms; the Alpaca assets list (`status=all`, `asset_class=us_equity`) and
   split-adjusted SIP daily bars for every universe symbol over the full window, at most
   100 symbols per request and 100 requests per minute, using the keys the app already
   holds (`ALPACA_KEY`, `ALPACA_SECRET` from the main checkout's environment; never
   printed). Record URL, bytes, SHA-256 and time for every file.
3. **Coverage checks, before any outcome is joined:** share of inactive symbols with a
   CIK; bar coverage for a sample of 20 inactive symbols; event counts per period; the
   recomputed MDE. Write these to `research/pead/results/pead-coverage.json`.
4. **Development:** `python3 -I research/pead/pead_test.py dev` →
   `research/pead/results/pead-dev.json`. Write it down in this document.
5. **Holdout, once:** `pead_test.py holdout` → `pead-holdout.json`. The script refuses to
   run if the file exists.
6. Append results and the verdict under a dated heading here; update the checklist and
   the scoreboard; merge to `main` and push.

### Implementer brief (paste into the Opus session once step 1 is answered)

```
Entry: EH-003 post-earnings announcement drift — docs/mcp-trading/EDGE-HYPOTHESIS-REGISTER.md#eh-003-post-earnings-announcement-drift-in-small-and-mid-caps
Branch: research/eh-003-pead, cut from main (pre-registration is already on main)
Read first: AGENTS.md; docs/mcp-trading/QUANT-RESEARCH-PROGRAM.md; the EH-003 entry; research/kalshi/common.py and research/kalshi/cpi_nowcast_test.py for the house style (dev|holdout modes, holdout refuses to rerun, manifests, results JSON, rows kept private)
Data: EDGAR bulk submissions.zip, companyfacts.zip, company_tickers.json (User-Agent = the owner's SEC_EDGAR_USER_AGENT value, read from the environment, never printed or committed; ≤ 1 request per 150 ms); Alpaca /v2/assets and /v2/stocks/bars (feed=sip, adjustment=split, timeframe=1Day, ≤ 100 symbols per request, ≤ 100 requests per minute, keys from the main checkout's .env, never printed). Storage: storage/app/private/research/pead/ with MANIFEST.json entries per file.
Build: research/pead/fetch.py (downloads + manifests), research/pead/pead_test.py with coverage|dev|holdout modes exactly as the entry specifies: universe, filters, day-0 rule, EAR, trailing-252-session quintiles with 300-event warm-up, entry +2 close, exit +61 close, equal-weighted universe benchmark, cost schedule by size bucket, month-block bootstrap (2,000 resamples, seed 20261212), primary and tradability rules, regime reports, MDE recomputation before outcomes are joined.
Run order: coverage → dev → write down in the register → holdout once.
Record: dated results heading in the register (sample, exclusions, coverage, MDE, tables for both periods, verdict against the fixed rules); checklist section; draft scoreboard row. Do not interpret beyond the fixed rules; leave "what it means" for the research lead.
Stop and record if: the owner's User-Agent is not set; Alpaca refuses SIP history; inactive-symbol bar coverage is below 50%; event counts are under half the estimate.
Do not: place orders, touch gates, schedules, policy or application code, call any LLM, change any threshold, window, split or cost after seeing results, or print any credential.
```

### Implementer note, 2026-12-13: stopped after coverage, before any outcome was joined

Steps 2 and 3 are done; development and holdout have **not** run. The implementer
stopped because the data differ from what the entry assumes on a point that changes every
excess return, and because several mechanical readings change numbers. The research lead
answers the questions below (a dated line per answer is enough); the implementer then
runs `dev` and `holdout` without further changes. No return over any holding window has
been computed for any event.

**Data (step 2).** Manifest at `storage/app/private/research/pead/MANIFEST.json`
(git-ignored), User-Agent and Alpaca keys read from the main checkout's `.env`, never
printed. Free disk 25 GiB before, 22 GiB after.

| File | Bytes | SHA-256 | Retrieved (UTC) |
|---|---|---|---|
| `company_tickers.json` | 791,148 | `9686b680…e3f186` | 2026-12-13 16:51 |
| `submissions.zip` | 1,585,130,406 | `6afb3649…5f31` | 2026-12-13 16:52 |
| `companyfacts.zip` | 1,431,965,201 | `81279ea2…ab82` | 2026-12-13 16:52 |
| Alpaca assets (`status=all`, `us_equity`), paper host, not refused | 15,712,581 (33,623 assets) | `187236be…32f8` | 2026-12-13 16:51 |
| Alpaca SIP daily bars, `adjustment=split`, 5,463 symbols incl. SPY | 55 batch files | per file in manifest | 2026-12-13 |
| Alpaca SIP daily bars, `adjustment=raw`, same symbols (see question 2) | 55 batch files | per file in manifest | 2026-12-13 |
| Alpaca SIP daily bars, 20 random inactive listed symbols (seed 20261212) | 1 batch file | `ffdccb64…a5f9` | 2026-12-13 17:09 |

Bars: 2020-05-18 (2,400 days before the download) to 2026-12-11, 1,652 sessions. Alpaca
did not refuse SIP history. `sec-index.json` (registrant type and tickers) is derived
locally from `submissions.zip`.

**Coverage (step 3)**, `research/pead/results/pead-coverage.json`, computed under the
provisional conventions listed in that file:

- **Universe.** 16,154 listed `us_equity` assets: 13,258 active (5,460 with an operating
  CIK) and 2,896 inactive. Inactive with an operating CIK: 105 (3.6%); without any CIK:
  2,766 (95.5%). Of the 105, **103 are tickers an active asset holds today**, so they map
  to the ticker's current registrant, not the delisted company. The universe therefore
  contains essentially no company that stopped trading; it is the survivors as of the
  download, as the known-limits section anticipated. 4,496 operating CIKs; 535 have more
  than one listed symbol.
- **Inactive bar coverage.** 20 sampled from the universe's inactive symbols: 15 have bars
  (but these are mostly reused tickers). 20 sampled from all 2,302 plain-ticker inactive
  listed symbols: 18 have bars. Above the 50% stop line either way.
- **Acceptance time.** `acceptanceDateTime` is UTC: of filings accepted at or after 17:30
  Eastern after conversion, 11,034 carry the next filing date and 626 the same; before
  17:30, 203,838 the same and 76 another. Converted to Eastern for the day-0 rule.
- **Events.** 89,222 8-K Item 2.02 filings in the window; 84,925 after the 20-session
  rule (and 2 with day 0 after the last session); 30,321 pass the formation filters
  (exclusions: market cap 24,124; price 15,246; no shares fact 7,328; dollar volume 5,523;
  under 60 volume sessions 1,385; missing day −1/+1 bar 951; window edge 47). Warm-up or pool under 300: 3,454. Development: 11,669 scored
  events, Q1 2,383 and Q5 2,446, 32 months (day 0 2021-05-18 to 2023-12-22), 531 intraday
  acceptances. Holdout: 13,875 scored, Q1 2,855 and Q5 2,763, 33 months (2024-01-02 to
  2026-09-15), 456 intraday; 1,323 more have day +61 beyond the data. Development counts
  are below the 3,000–4,000 estimate but above half of it.
- **MDE.** The development-period standard deviation of 60-session excess returns over all
  universe stock-dates is **267.6%**, not the roughly 20% assumed, so the literal MDE is
  30.2 points (development) and 28.0 (holdout): **underpowered**. Restricted to stock-dates
  whose unadjusted close was at least $5 at the window start (descriptive only), the
  standard deviation is 24.5% and the MDE 2.76 and 2.56 points, still above 2.5.

**Why it stopped: the benchmark.** Alpaca's history for one ticker can join two different
securities: an old equity printing near $0.10 for months and the new equity after a
bankruptcy reorganization or similar event at $30–70 (GPOR, CBL, DBD, CRC, SN, PARA, AAC,
VII and others). That produces 60-session returns above +1,000% on 941 development
stock-dates, and the literal equal-weighted universe benchmark's 60-session mean ranges
from −22% to +50% across development start dates. The benchmark enters the EAR (signal),
every excess return (both rules) and the MDE.

**Questions for the research lead** (the provisional answer is what `coverage` used):

1. **Benchmark universe.** Keep "all universe stocks with bars on those sessions"
   literally, or restrict it, for example to universe stocks whose unadjusted close is at
   least $5 at the window's first session, or to stocks passing all formation filters
   then? The same choice sets the MDE's standard deviation. *Provisional: literal.*
2. **Prices for the $5 and market-cap filters.** Split-adjusted closes are not the price
   available at day +1 (a later reverse split multiplies earlier prices). *Provisional:*
   the unadjusted close of day +1, from a second download of the same bars endpoint with
   `adjustment=raw` (not listed in step 2); returns and EAR stay split-adjusted.
3. **One symbol per company.** 535 CIKs have several listed symbols (units, warrants,
   rights, preferreds, second share classes, ETNs). *Provisional:* the first of the CIK's
   tickers in `company_tickers.json` order, then the submissions `tickers` order,
   represents the company in events and in the benchmark; other symbols are left out.
4. **Ranking pool.** "All events in the trailing 252 sessions": events that pass the
   formation filters, or every event with an EAR? *Provisional: filtered events,* window
   = day +1 in the 252 sessions ending at this event's day +1, same-day events included.
5. **Holding-window benchmark.** *Provisional:* the mean of each universe stock's
   buy-and-hold return from entry to the event's actual exit session (stocks with bars on
   both), mirroring the EAR definition, rather than a daily-rebalanced compounded mean.
6. **Remaining mechanical conventions** (8-K/A excluded; dedup before filters; shares
   fact = latest filed strictly before day +1's date, then latest period end; median
   dollar volume over the 60 sessions ending at day +1 with all 60 bars required; missing
   day −1, +1 or +2 bar excludes the event; early exit = last bar on or before day +61;
   costs subtracted per leg; halves split at the calendar midpoint): listed in full under
   `conventions` in `pead-coverage.json`. Confirm or amend.
7. **Survivorship and power.** The universe is effectively survivors and the run is
   underpowered under either standard deviation above. The entry says an underpowered
   run still runs; confirm that development and holdout should proceed once 1–6 are
   answered.

### Research lead answers, 2026-12-13

Received from the research lead session on 2026-12-13, before any outcome was joined;
recorded verbatim.

1. Benchmark universe: restrict. The benchmark set on any window is the universe primary symbols that pass all three formation filters at the window's FIRST session (raw close ≥ $5; market cap $100M–$5B from the latest shares fact filed strictly before that date times the raw close; median raw dollar volume over the 60 sessions ending at that session ≥ $1M, all 60 bars required). Reason: the comparison set should be the investable set the strategy itself trades, and the ticker-join contamination lives almost entirely in sub-$5 prints. Use the same rule for the EAR benchmark (first session = day −1), the holding-window benchmark (first session = entry, day +2) and the MDE standard deviation. No outlier trimming or winsorizing anywhere. Descriptive only: report the count of benchmark stock-dates with a 60-session split-adjusted return above +300% and the symbols involved, and the count of scored events whose stock prints a single-session split-adjusted return above +300% or below −80% between day −1 and exit, with their tickers; the verdict uses all events regardless.

2. Formation prices: confirmed as provisional. Raw (unadjusted) SIP close of day +1 for the $5 and market-cap filters and for dollar volume; split-adjusted closes for EAR, holding returns and the benchmark. Record the adjustment=raw download in the manifest and in the results section as a step-2 addition made 2026-12-13 before any outcome was joined.

3. One symbol per company: confirmed as provisional (first ticker in company_tickers.json order, then submissions tickers order; only primary symbols in events and benchmark). Descriptive only: count the chosen primary symbols whose Alpaca asset name contains Warrant, Unit, Right, Preferred, Pref, Depositary or Note, and list them; do not change the choice in this round.

4. Ranking pool: confirmed as provisional. Events that pass the formation filters, whose day +1 lies in the 252 sessions ending at this event's day +1 inclusive, same-day events included; at least 300 in the pool; quintile = min(5, floor(5 × share of pool EARs strictly below this EAR) + 1); scored only if day 0 is at or after session 252.

5. Holding-window benchmark: confirmed as provisional, with the benchmark set from answer 1. Mean of each benchmark stock's buy-and-hold return from the entry session to the event's actual exit session, over stocks with bars on both sessions; no daily rebalancing.

6. Remaining conventions: all confirmed as listed in pead-coverage.json (UTC acceptance converted to Eastern; SPY bars define sessions; exact form 8-K, 8-K/A excluded; dedup before filters; shares fact latest filed strictly before day +1 then latest period end; 60-bar median dollar volume; missing day −1/+1/+2 bar excludes; early exit at last bar on or before +61 with the benchmark on the same sessions; costs 15 bp and 30 bp per side by bucket at entry and exit, Q5 net = excess − 2c, Q1 short net = −excess − 2c, Q5−Q1 = mean(Q5 net) + mean(Q1 short net); month bootstrap as written; halves at the calendar midpoint; MDE formula as written, now on the answer-1 set).

7. Proceed. The survivorship finding (universe is the survivors as of the download; 103 of 105 inactive mapped symbols are reused tickers) is the known limit realized: record the numbers in the results section as a limit, change nothing. The run is labelled underpowered if the recomputed MDE on the answer-1 benchmark set exceeds 2.5 points, as the entry says, and still runs. Primary, tradability and regime reports are unchanged.

### Research lead interpretation (2026-12-13)

**What the numbers say.** The verdict is a fail, and it is not only a power problem.
The point estimates are far below the economic bar in both periods: long minus short
−0.55 and +0.32 points per event against a +1.0 bar, long leg −0.06 and +0.23 against
+0.5. Even with a sample large enough to shrink the intervals to nothing, this effect
would not have been worth trading. Before costs the long leg did drift a little (+0.35
and +0.65 points over 60 sessions), so a faint under-reaction may exist; the 30 to 60
basis point round trip the account would pay is the same size, and it takes all of it.
The year rows show why the literature's averages do not carry over: 2022 was a reversal
year (−3.8 points long minus short) and 2024 a drift year (+2.9); the effect is a regime
variable, not a persistent premium. The universe is survivors, which flatters the long
leg; it failed anyway.

**What it does to the queue.** The EAR-drift line in small and mid caps is closed, as
pre-registered. The lesson is the cost floor: a cross-sectional equity idea in this
universe must show at least a point of gross edge per holding period before it is worth a
confirmation run, because the round trip costs 30 to 60 basis points. That rules out
anything with a daily turnover on single stocks and points the next cycle at two places:
anomalies with monthly holding periods where the historical gross edge is a percent or
more, and market-level timing on SPY where the round trip is a basis point or two. Both
can be screened on the bars already downloaded, at no data cost, which is what EH-S01
below does.

**What it says about the program.** This was the first entry designed under the
standards. The power estimate was wrong by a factor of thirteen before the benchmark
question was caught, and the implementer's stop-and-ask on the ticker-join contamination
is exactly the behaviour the program wants. The answers were recorded before any outcome
was joined, so the result stands as pre-registered.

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

## EH-S01: held-data anomaly screen

**Pre-registration recorded 2026-12-13, before any of the five candidates was computed.**
This is a **screen** under the research standards: exploratory, development data only,
fixed list of five candidates, every result kept, no verdict and no holdout. Its output is
a ranking and at most one specification promoted to a confirmation entry, which is
pre-registered separately and is the only thing that touches the holdout. Fourteen
pre-registered tests precede it (eleven prediction-market and equity tests under the
register and three equity experiments).

### Why a screen, and why these five

EH-003 established the cost floor for single-stock ideas in this universe: 30 to 60 basis
points per round trip. The bars already downloaded (5,463 symbols, split-adjusted and raw,
2020-05-18 to 2026-12-11, with SPY) can answer, at no data cost, which published anomalies
clear that floor on development data. Each candidate has a stated mechanism; none has been
looked at on this data. Five is the fixed count; the best of five null results is reported
beside the best observed result so the reader can see what luck alone would show.

| Candidate | Mechanism | Universe | Signal and portfolio | Holding | Costs per side |
|---|---|---|---|---|---|
| S1 overnight premium | The closed-market risk premium and institutional selling at the open | SPY only | Hold SPY from each close to the next open (overnight only) versus buy-and-hold | Daily | 1 bp half-spread + 0.5 bp slippage, two sides per day |
| S2 turn of the month | Month-end institutional flows and pay-cycle inflows | SPY only | Hold SPY from the close of the second-to-last session of each month to the close of the third session of the next month; cash otherwise | 4 sessions a month | Same as S1, two sides per month |
| S3 short-term reversal | Liquidity provision to one-month price pressure | EH-003 benchmark set | Rank by the prior 21-session return; long bottom quintile, short top quintile | 21 sessions, formed on the last session of each month | EH-003 schedule: 15 bp ($1B–$5B) or 30 bp ($100M–$1B) |
| S4 12-1 momentum | Under-reaction and flow persistence | EH-003 benchmark set | Rank by the return from session −252 to session −21; long top quintile, short bottom | 21 sessions, monthly | EH-003 schedule |
| S5 52-week-high proximity | Anchoring: investors sell near the prior high, delaying good news | EH-003 benchmark set | Rank by close divided by the maximum close of the prior 252 sessions; long top quintile, short bottom | 21 sessions, monthly | EH-003 schedule |

### Fixed definitions

- **Development data only:** sessions from 2020-05-18 to **2023-12-29**. No session in
  2024 or later is read by the screen. (That holdout was used by EH-003 for a different
  signal and is named here; a confirmation entry will say so again.)
- **Benchmark set and filters** (S3–S5): exactly EH-003's answer-1 set at the formation
  session: primary symbol per operating CIK, raw close ≥ $5, market cap $100M–$5B from
  the latest shares fact filed strictly before the formation date, median raw dollar volume
  ≥ $1M over the 60 sessions ending at formation with all 60 bars present. Quintiles are
  formed within the set at each formation session (cross-sectional, so no warm-up beyond
  the signal's own lookback). Equal weights within a quintile.
- **Returns:** split-adjusted closes (and opens for S1), dividends excluded on both sides.
  S3–S5 excess return = quintile return minus the equal-weighted return of the benchmark
  set over the same 21 sessions, mirroring EH-003. S1 and S2 are measured against SPY
  buy-and-hold over the same period.
- **Costs** are charged at every entry and exit as listed; for S3–S5 the per-stock bucket
  at formation decides the rate; stocks held across consecutive formations are treated as
  sold and re-bought (an upper bound on cost, recorded as such).
- **Statistics.** For S3–S5: mean net excess return per stock-month for the long leg and
  for long minus short, with a 95% block bootstrap over formation months (2,000 resamples,
  seed 20261213). For S1 and S2: annualized net return of the strategy minus annualized
  SPY buy-and-hold return, with the same bootstrap over calendar months, plus maximum
  drawdown of each. Each candidate also reports its gross figure and its result under
  doubled costs.
- **Minimum detectable effects**, recorded before running: S3–S5 about 0.5 points per
  stock-month for the long leg and 0.7 for long minus short (about 9,000 stock-months per
  quintile, 12% monthly dispersion, clustering factor 2); S1 and S2 about 4 to 6 points
  annualized (43 months of daily SPY data). S1 and S2 are therefore screens for a large
  effect only, and are labelled so.

### Reading the screen (fixed before running)

- **Promotion rule.** A candidate is promoted to a confirmation entry only if its net
  figure clears the economic threshold **and** its bootstrap z-score exceeds 2.6 (the
  level at which the best of five independent null results would appear about 5% of the
  time). Thresholds: S3–S5 long-only net ≥ +0.3 points per stock-month **or** long minus
  short ≥ +0.5; S1 and S2 net annualized excess over buy-and-hold ≥ +2.0 points with no
  deeper drawdown than buy-and-hold. At most one candidate is promoted: the one with the
  highest z-score among those that clear. The confirmation entry inherits this exact
  specification and computes the 2024–2026 holdout once, with the pass rule that the
  holdout clears the same threshold with its lower bound above zero.
- **No promotion** is a complete and useful outcome: it says that none of the five
  standard anomalies survives this universe's costs on recent data, and the queue moves to
  EH-002 and EH-004 without revisiting them.
- **Nothing is tuned.** Lookbacks, holding periods, quintile cut-offs and cost rates are
  as written. A candidate that looks promising at a different horizon is noted as an idea
  for a new register entry, never re-run here.

### Steps

1. Branch `research/eh-s01-screen` from `main` (after the EH-003 record is pushed) or
   from the research lead's branch. `research/screen/anomaly_screen.py` reusing
   `research/pead/common.py`, `universe.py` and the formation-filter code in
   `pead_test.py`; results to `research/screen/results/anomaly-screen-dev.json`; per
   stock-month rows stay private.
2. Assert at start that no bar dated 2024-01-01 or later is loaded.
3. Run once; append results under a dated heading here (one row per candidate: gross,
   net, doubled-cost net, interval, z, drawdowns for S1/S2, MDE) and the promotion
   outcome against the rule above; checklist section; draft scoreboard row.

### Implementer brief

```
Entry: EH-S01 held-data anomaly screen — docs/mcp-trading/EDGE-HYPOTHESIS-REGISTER.md#eh-s01-held-data-anomaly-screen
Branch: research/eh-s01-screen
Read first: AGENTS.md; QUANT-RESEARCH-PROGRAM.md; the EH-S01 entry; research/pead/common.py, universe.py, pead_test.py (reuse the benchmark-set and filter code; do not change EH-003's files)
Data: already downloaded under storage/app/private/research/pead/ (bars-split, bars-raw, SPY, sec-index, companyfacts shares facts). No new download. Assert no session from 2024-01-01 onward is read.
Build: research/screen/anomaly_screen.py, one run, five candidates exactly as specified; results JSON to research/screen/results/anomaly-screen-dev.json
Record: dated results heading in the register with the candidate table and the promotion outcome against the fixed rule; checklist section; draft scoreboard row. No interpretation.
Stop and record if: any candidate's specification is ambiguous on a point that changes a number; the benchmark-set code cannot be reused without modification; fewer than 30 formation months are available.
Do not: read 2024+ bars, tune any parameter, add a sixth candidate, place orders, touch gates/schedules/policy/application code, call any LLM, print credentials.
```

## EH-003 results (computed 2026-12-13, after the pre-registration)

Implementer record, mechanical only; the research lead adds what it means. Branch
`claude/research-eh-003-pead-4f1054`; pre-registration `ee2e50d`; implementer questions
and the research lead's answers are dated in the entry above and were recorded before any
holding-window return was computed. Scripts `research/pead/fetch.py`,
`research/pead/universe.py`, `research/pead/pead_test.py`; results in
`research/pead/results/` (`pead-coverage.json`, `pead-dev.json`, `pead-holdout.json`);
per-event rows in the git-ignored research storage. All figures are percentage points of
excess return per event after the size-bucket costs unless stated.

### Data and the step-2 addition

The downloads are listed in the implementer note above. **Step-2 addition, 2026-12-13,
before any outcome was joined:** SIP daily bars with `adjustment=raw` for the same 5,463
symbols (55 batch files, in `MANIFEST.json` under `bars-raw/` and `step2_additions`), used
only for the $5, market-cap and dollar-volume filters (answer 2); a 20-symbol inactive
sample for the coverage check.

### Sample, exclusions and coverage

- **Universe (known limit realized).** 16,154 listed `us_equity` assets; 4,496 operating
  CIKs, one primary symbol each (answer 3), 4,495 with bars. Inactive symbols: 2,896, of
  which 105 (3.6%) map to an operating CIK and 2,766 (95.5%) have no CIK; 103 of the 105
  are reused tickers held by an active asset. The universe is the survivors as of the
  download; early exits: 0 in development, 1 in the holdout.
- **Primary symbols named like non-common securities** (answer 3, descriptive): 36,
  mostly American depositary shares and partnership units, plus a few notes, a preferred,
  a SPAC unit and two trust/fund units; listed in `pead-coverage.json`. Not changed.
- **Inactive bar coverage:** 15 of 20 universe inactive symbols and 18 of 20 of all
  inactive listed symbols have bars.
- **Benchmark set** (answer 1): universe primary symbols passing all three formation
  filters at the window's first session; size per session median 1,211, maximum 1,467
  (empty for the first 59 sessions, which lack 60 bars of volume history). Benchmark
  stock-dates with a 60-session split-adjusted return above +300%: 403 in development
  starts (27 symbols, led by GME, FLNA, BLNK, MDGL, DDD) and 376 in holdout starts (30
  symbols, led by MXL, CELC, PRAX, HYMC, IONQ); kept, as answered.
- **Events.** 89,222 8-K Item 2.02 filings in the window; 2 with day 0 after the last
  session; 4,295 dropped by the 20-session rule; 84,925 events. Excluded at formation:
  market cap 24,124; price 15,246; no shares fact before day +1 7,328; dollar volume
  5,523; under 60 volume sessions 1,385; missing day −1/+1 bar 951; EAR unknown because the
  benchmark set at day −1 is empty 56; window edge 47. 30,265 pass; 3,398 are warm-up or
  have a pool under 300; 1,323 holdout-period events have day +61 beyond the data.
  Scored: development 11,669 (Q1 2,397, Q5 2,438; 32 months; day 0 2021-05-18 to
  2023-12-22); holdout 13,875 (Q1 2,847, Q5 2,780; 33 months; 2024-01-02 to 2026-09-15).
- **Power.** Development standard deviation of 60-session excess returns over the
  answer-1 benchmark stock-dates: 25.8% (1,011,625 stock-dates). MDE 2.91 points
  (development) and 2.70 (holdout), above 2.5: **underpowered**, run as the entry says.

### Development (computed 2026-12-13 17:25 UTC)

| Slice | Q5 / Q1 events | Months | Q5−Q1 mean (pts) | 95% interval | Q5 mean (pts) | 95% interval | Q5 hit rate | Q1 short hit rate |
|---|---|---|---|---|---|---|---|---|
| **Main (exit day +61)** | 2438 / 2397 | 32 | -0.55 | -2.85 to +1.69 | -0.06 | -1.69 to +1.54 | 46.6% | 52.0% |
| First half (day 0 before 2022-09-04) | 1261 / 1254 | 17 | -1.10 | -3.21 to +1.58 | -1.17 | -3.51 to +1.32 | 45.8% | 52.6% |
| Second half | 1177 / 1143 | 16 | +0.04 | -3.71 to +3.53 | +1.13 | -0.72 to +2.81 | 47.3% | 51.4% |
| 2021 | 495 / 483 | 8 | +0.77 | -2.63 to +4.80 | -1.33 | -5.77 to +4.14 | 46.9% | 55.5% |
| 2022 | 1028 / 1054 | 12 | -3.79 | -6.19 to -1.27 | -1.00 | -2.56 to +0.46 | 45.1% | 48.5% |
| 2023 | 915 / 860 | 12 | +2.57 | -0.86 to +5.33 | +1.67 | -0.47 to +3.62 | 48.0% | 54.4% |
| Bucket $1B-5B | 1523 / 1344 | 32 | -0.82 | -3.12 to +1.41 | +0.07 | -1.39 to +1.47 | 49.4% | 51.0% |
| Bucket $100M-1B | 915 / 1053 | 32 | -0.25 | -3.37 to +3.00 | -0.29 | -2.98 to +2.51 | 41.9% | 53.4% |
| Doubled costs | 2438 / 2397 | 32 | -1.39 | -3.70 to +0.85 | -0.48 | -2.10 to +1.13 | 45.9% | 51.1% |
| Exit day +21 | 2438 / 2397 | 32 | +0.10 | -0.67 to +0.87 | +0.36 | -0.36 to +1.03 | 50.2% | 49.6% |
| Exit day +41 | 2438 / 2397 | 32 | -0.48 | -2.11 to +1.09 | +0.06 | -1.29 to +1.36 | 48.0% | 49.9% |

Long-side mean excess after costs by quintile (pts): Q1 -0.38 (n 2397); Q2 -0.37 (n 2313); Q3 +0.54 (n 2220); Q4 +0.41 (n 2301); Q5 -0.06 (n 2438).
Q5 excess over SPY after costs: -2.61 points, interval -6.36 to +0.48 (n 2438). Q5 excess over the benchmark before costs: +0.35 points.
Counts: 11669 scored events (2021-05-18 to 2023-12-22, 32 months); intraday acceptances 531 (131 in Q1/Q5); early exits 0 (0 in Q1/Q5); events with a single-session move above +300% or below −80% between day −1 and exit: 4 (1 in Q1/Q5): KOD (2022-02-23, Q1), KYNB (2023-05-09, Q3), ACRS (2023-11-06, Q4), OKUR (2023-11-14, Q3).
Rules in this period: primary not met; tradability not met.

### Holdout (computed once, 2026-12-13 17:27 UTC)

| Slice | Q5 / Q1 events | Months | Q5−Q1 mean (pts) | 95% interval | Q5 mean (pts) | 95% interval | Q5 hit rate | Q1 short hit rate |
|---|---|---|---|---|---|---|---|---|
| **Main (exit day +61)** | 2780 / 2847 | 33 | +0.32 | -1.27 to +1.97 | +0.23 | -1.06 to +1.58 | 45.5% | 55.7% |
| First half (day 0 before 2025-05-09) | 1403 / 1452 | 17 | +1.79 | -0.29 to +3.54 | +0.12 | -1.44 to +1.70 | 45.7% | 56.8% |
| Second half | 1377 / 1395 | 17 | -1.21 | -3.31 to +1.01 | +0.34 | -1.46 to +2.72 | 45.4% | 54.6% |
| 2024 | 963 / 974 | 12 | +2.87 | +0.82 to +4.28 | +0.30 | -1.57 to +1.81 | 46.5% | 57.7% |
| 2025 | 1047 / 1047 | 12 | -0.16 | -2.18 to +2.21 | +0.37 | -2.19 to +3.55 | 44.3% | 55.6% |
| 2026 | 770 / 826 | 9 | -2.09 | -4.70 to +0.95 | -0.05 | -1.56 to +2.33 | 46.0% | 53.5% |
| Bucket $1B-5B | 1672 / 1547 | 33 | -0.06 | -2.02 to +2.14 | -0.12 | -1.10 to +0.91 | 45.8% | 55.6% |
| Bucket $100M-1B | 1108 / 1300 | 33 | +0.89 | -1.73 to +3.42 | +0.76 | -1.61 to +3.16 | 45.2% | 55.8% |
| Doubled costs | 2780 / 2847 | 33 | -0.53 | -2.12 to +1.12 | -0.19 | -1.47 to +1.16 | 44.9% | 54.7% |
| Exit day +21 | 2780 / 2847 | 33 | -0.33 | -1.37 to +0.74 | -0.28 | -0.92 to +0.37 | 45.4% | 53.5% |
| Exit day +41 | 2780 / 2847 | 33 | +0.15 | -1.28 to +1.66 | +0.39 | -0.71 to +1.53 | 46.1% | 54.7% |

Long-side mean excess after costs by quintile (pts): Q1 -0.97 (n 2847); Q2 -1.21 (n 2744); Q3 -1.20 (n 2778); Q4 -0.83 (n 2726); Q5 +0.23 (n 2780).
Q5 excess over SPY after costs: -1.02 points, interval -2.90 to +0.95 (n 2780). Q5 excess over the benchmark before costs: +0.65 points.
Counts: 13875 scored events (2024-01-02 to 2026-09-15, 33 months); intraday acceptances 456 (112 in Q1/Q5); early exits 1 (1 in Q1/Q5); events with a single-session move above +300% or below −80% between day −1 and exit: 16 (6 in Q1/Q5): AMLX (2024-02-22, Q5), JBIO (2024-03-26, Q4), JBIO (2024-05-14, Q5), SRRK (2024-08-08, Q3), FLNA (2024-11-07, Q3), NMRA (2024-11-12, Q1), TVRD (2025-08-15, Q4), RZLT (2025-09-18, Q3), RZLT (2025-11-07, Q4), CAPR (2025-11-11, Q4), ENGN (2026-03-09, Q1), SION (2026-05-12, Q2), TENX (2026-05-12, Q3), TENX (2026-07-31, Q2), EYPT (2026-08-05, Q5), SION (2026-08-06, Q5).
Rules in this period: primary not met; tradability not met.

A second `holdout` run was refused by the script, as designed.

### Verdict against the fixed rules

| Rule (both periods required) | Development | Holdout | Verdict |
|---|---|---|---|
| **Primary:** Q5−Q1 after costs, 95% lower bound above zero and mean ≥ +1.0 point | −0.55, interval −2.85 to +1.69: not met | +0.32, interval −1.27 to +1.97: not met | **Fail** |
| **Tradability:** Q5 after costs over the equal-weighted benchmark, lower bound above zero and mean ≥ +0.5 point | −0.06, interval −1.69 to +1.54: not met | +0.23, interval −1.06 to +1.58: not met | **Fail** |

Both periods are labelled underpowered (MDE 2.91 and 2.70 points against the 2.5-point
line). Under the entry's primary rule, a fail ends the EAR-drift line in small and mid
caps. The interpretation and the effect on the queue are left to the research lead.

## Owner inputs that cannot be inferred

- ~~Whether the Cleveland Fed nowcast is an acceptable third-party input for research
  reads (public, no account, no credential). Round 1 does not start without that.~~
  Resolved December 12, 2026: the owner's instruction to "continue evaluating the next
  strategy and testing it" was taken as acceptance of this public, credential-free
  input, and round 1 ran the same day (results below). No other third-party input is
  accepted by this; each new one is a separate owner decision.
- ~~Which of EH-002 to EH-005 to fill in next.~~ Resolved December 12, 2026 by
  [the quant research program](QUANT-RESEARCH-PROGRAM.md): the research lead ranks and
  chooses; the owner reads the scoreboard.
- Whether the live equity track should keep its current size as an execution proof,
  or pause new entries until a registered equity hypothesis passes. This register
  takes no position; it only records that EH-R01 is not expected to produce return.
