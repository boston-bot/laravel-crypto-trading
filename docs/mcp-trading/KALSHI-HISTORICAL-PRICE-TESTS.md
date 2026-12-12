# Kalshi historical price tests: CPI and BTC 15-minute markets

Offline research over **public** Kalshi market data and public Coinbase candles.
No credential, account read, order, paper ledger, policy, gate or runtime change.
Scripts live in `research/kalshi/`; raw downloads go to the git-ignored
`storage/app/private/research/kalshi/`. Research computation uses binary floats,
as in the October crypto robustness study; nothing here feeds a signal or order.

## Pre-registration (recorded 2026-12-08 03:39 UTC, before any price or outcome was scored)

Data sizes were checked first (508 settled KXCPI markets, July 2021 to September
2026; KXBTC15M settled markets with 1-minute bid/ask candles). No market price,
outcome rate, calibration or profit figure had been computed.

### Test 1: CPI market price versus the base rate

**Question.** Does the Kalshi price forecast monthly CPI strikes better than the
existing `cpi_current_vintage_frequency_v1`-style base rate? Expected: yes. If the
market wins, the base rate has no trading value and a stronger model is needed.

- **Markets.** Settled KXCPI markets with result `yes` or `no` and a parseable
  strike (`greater` with `floor_strike`, or other strike types reported and excluded).
- **Point-in-time base rate.** Monthly values are each event's settled
  `expiration_value` (the single-decimal figure Kalshi settled on, i.e. the
  initial release as published). For an event, use only earlier events that
  settled before this event's close, at most the trailing 24 reference months;
  require at least 12. `p = (wins + 1) / (n + 2)`, as in `CpiBaseline`.
- **Market probability.** YES mid = (bid + ask) / 2 from the last hourly candle
  ending at or before the horizon, at **24 hours** and **1 hour** before
  `close_time`. Exclude (and count) quotes with a missing side, bid <= 0, ask >= 1
  or ask <= bid.
- **Scores.** Brier and log loss (probabilities clipped to [0.001, 0.999], clip
  counts reported), on the common set of markets where both forecasts exist.
- **Uncertainty.** Strikes in one month are dependent: bootstrap whole months
  (2,000 resamples, seed 20261208) for a 95% interval on the mean
  log-loss difference (base rate minus market).
- **Secondary, descriptive.** Market reliability in 10 equal-width bins at each horizon.
- **No trading rule is tested on CPI** in this round.

### Test 2: BTC 15-minute "up or down" markets

**Contract.** `KXBTC15M`: YES if the 60-second average of CF Benchmarks BRTI before
close is at least the same average before open (`floor_strike`). 96 markets a day.

- **Window.** Settled markets closing 2026-09-08 00:00 UTC to 2026-12-07 00:00 UTC,
  or from the series' first settled market if later. **Development** closes before
  2026-11-07 00:00 UTC; **holdout** on or after it. Holdout is computed once,
  with the same code and settings.
- **Decision times.** 10, 5 and 1 minutes before close. Market mid from the 1-minute
  candle ending at that time, with the same quote exclusions as Test 1.
- **Fixed model (no fitting).** Coinbase BTC-USD 1-minute candles (public). `S` =
  close of the candle ending at the decision time; `K` = `floor_strike`;
  `sigma` = standard deviation of the prior 60 one-minute log returns;
  `tau` = minutes to close. Because settlement averages the last minute, variance
  = sigma^2 x (tau - 2/3). `p = Phi(ln(S/K) / sqrt(variance))`, no drift.
  Coinbase is a proxy for BRTI; that basis is a known limitation.
- **Scores.** Brier and log loss for market mid, model and 0.5 at each decision time;
  bootstrap by UTC day (2,000 resamples, same seed) for the model-minus-market
  log-loss difference.
- **Bias check.** Market reliability in 10 bins at each decision time, and realized
  frequency versus price for mids <= 0.15 and >= 0.85 (favorite/longshot).
- **One trading rule.** At 5 minutes before close: buy YES at the ask if
  `p - ask >= 0.05`; else buy NO at `1 - bid` if `(1 - p) - (1 - bid) >= 0.05`.
  One contract, held to settlement. Taker fee `0.07 x fee_multiplier x P x (1 - P)`
  per contract, no per-order cent rounding (large-order approximation, as the
  repo's carry model). Report trades, hit rate, mean net P&L per contract with a
  day-bootstrap 95% interval, separately for development and holdout.
- **Pass rule.** The rule counts as a candidate for further work only if its mean
  net P&L is positive with a 95% interval above zero in **both** development and
  holdout. Otherwise the verdict is "no edge found" and the threshold is not changed
  after seeing results.

**Known limits.** Candle closes are not guaranteed fillable: no displayed size,
queue position or latency. Coinbase is not BRTI. One threshold and one model only,
to limit multiple testing; any later variant is a new pre-registered round.

## Test 1 results: CPI (computed 2026-12-08, after the pre-registration)

`python3 -I research/kalshi/fetch.py cpi`, then `python3 -I research/kalshi/cpi_test.py`
(output `research/kalshi/results/cpi-test-1.json`). 534 settled markets in 65 monthly
events, June 2021 to October 2026, with no gaps. Every `greater` market's settled
value agreed with its result (0 mismatches).

| Horizon | Markets / months | Market log loss | Base-rate log loss | Coin flip | Base minus market (95% month bootstrap) |
|---|---|---|---|---|---|
| 24 h before close | 85 / 24 | **0.291** | 0.778 | 0.693 | +0.487 (+0.250 to +0.756) |
| 1 h before close | 196 / 47 | **0.318** | 0.694 | 0.693 | +0.376 (+0.255 to +0.518) |

Brier: market 0.085 / 0.096 against base rate 0.256 / 0.232 (coin flip 0.25).
No probability needed clipping.

**Verdict (pre-registered question).** The market is far better than the base rate
at both horizons, and the base rate is no better than a coin flip. The base rate
used by `CpiBaseline` and the first prospective record has no trading value.
Any CPI strategy would need a model that beats the market price itself.

Market reliability looks reasonable. At 1 hour, mids of 0.0 to 0.1 averaged 0.048
and settled YES 4.1% of the time (n = 49); mids of 0.9 to 1.0 averaged 0.951 and
settled YES 96.1% (n = 51). Middle bins have 6 to 14 markets each, too few to
judge a favorite/longshot pattern.

**Exclusions and caveats.**
- 121 markets from June 2021 to November 2022 have no `strike_type` and were
  excluded from scoring as pre-registered. Their settled values still count as
  base-rate history.
- Only a 26-hour candle window was downloaded, so 278 markets had no candle at or
  before 24 h; 160 at 1 h and 50 at 24 h had a one-sided book (mostly far strikes).
- Hourly candles appear only when something changes: the median quote age was
  29 minutes at 24 h and 6.4 hours at 1 h. Older quotes can only make the market
  look worse, so this does not weaken the verdict.

## Test 2 results: BTC 15-minute markets (computed 2026-12-08, after the pre-registration)

`python3 -I research/kalshi/fetch.py btc 2026-09-08 2026-12-07`,
`python3 -I research/kalshi/fetch.py coinbase 2026-09-07 2026-12-07`, then
`python3 -I research/kalshi/btc15m_test.py` (summary `research/kalshi/results/btc15m-test-2.json`;
per-market rows stay in the private folder). 8,536 settled markets, closes
2026-09-08 00:00 to 2026-12-06 23:45 UTC, YES rate 48.8%. Three candle files failed
with HTTP 429 and are excluded. Coinbase covered all 131,040 minutes; at each
market's open its close sat a median 0.16 bp from Kalshi's strike (90% within
about 3 bp), so it is a close BRTI proxy. At 1 minute before close, 3,212 books were
already one-sided (the outcome was all but settled) and are excluded at that time.

**Does the fixed volatility model beat the market price?** No, at every decision
time, in both periods. Log loss (lower is better; coin flip 0.693):

| Before close | Period | Markets | Market | Model | Model minus market (95% day bootstrap) |
|---|---|---|---|---|---|
| 10 min | Development | 5,687 | **0.562** | 0.569 | +0.006 (+0.002 to +0.011) |
| 10 min | Holdout | 2,846 | **0.564** | 0.569 | +0.005 (+0.001 to +0.010) |
| 5 min | Development | 5,687 | **0.402** | 0.416 | +0.014 (+0.008 to +0.019) |
| 5 min | Holdout | 2,846 | **0.388** | 0.395 | +0.006 (+0.002 to +0.010) |
| 1 min | Development | 3,730 | **0.182** | 0.226 | +0.044 (+0.030 to +0.058) |
| 1 min | Holdout | 1,591 | **0.195** | 0.215 | +0.020 (+0.008 to +0.032) |

The market already prices in the spot price, time left and volatility, and does
it slightly better than this model, probably through faster BRTI-like feeds and
order flow.

**The pre-registered rule (5 minutes before close, edge >= 0.05, taker fee):**

| Period | Trades | Hit rate | Mean price | Mean fee | Gross / contract | Net / contract (95% day bootstrap) |
|---|---|---|---|---|---|---|
| Development | 1,707 | 34.7% | 0.352 | 0.011 | -0.006 | **-0.017** (-0.036 to +0.002) |
| Holdout | 666 | 28.5% | 0.284 | 0.010 | +0.001 | **-0.009** (-0.038 to +0.019) |

**Verdict: no edge found.** Where the model disagreed with the market by 5 cents
or more, the market was right about as often as its price implied. Before fees
the rule broke even; fees made it lose. The threshold is not changed after the fact.

**Calibration and the favorite/longshot check (descriptive).** Market mids are well
calibrated at all three times; most bins are within a few points of the realized
rate. At 5 minutes, contracts priced at 0.15 or less averaged 0.061 and settled YES
6.4% (development) and 0.058 versus 6.0% (holdout): no longshot bias. At
10 minutes, long shots settled less often than priced in both periods (0.103 vs
8.1%, n = 420; 0.098 vs 5.8%, n = 243), and favorites at 0.85 or more slightly
more often in development (0.902 vs 92.6%) but not in holdout (0.904 vs 90.7%).
That 10-minute pattern was not a pre-registered rule, is a few cents before the
spread and fee, and comes from one of several comparisons. It is a lead for a new
pre-registered round, not a finding.

**Limits.** One-minute candle closes do not show size, queue position or
sub-minute timing, so any latency edge (reacting within seconds to spot moves)
cannot be tested with this data. Testing it would need order-book snapshots and
second-level spot prices captured going forward.

## Overall conclusion

Both tests say the same thing: Kalshi prices are good forecasts. The CPI base rate
is no better than a coin flip, and a standard volatility model does not beat the
BTC 15-minute market. Neither test found money left on the table after fees. A
strategy would need information or speed the market does not already have.

## Round 2 pre-registration: 10-minute long-shot rule (recorded 2026-12-08 04:34 UTC, before any round-2 price was downloaded)

The owner asked to test the round-1 lead. Only close times of the older markets had
been listed (25,261 settled KXBTC15M markets, 2025-12-10 to 2026-09-07); no price,
quote or outcome rate from that period had been read. Kalshi's series fee-change
history for KXBTC15M is empty, so the fee multiplier is 1 for the whole period.

- **Sample (out of sample for round 1).** All settled KXBTC15M markets closing
  before 2026-09-08 00:00 UTC. Nothing from round 1's window is used to decide.
- **Decision time.** 10 minutes before close, from the 1-minute candle ending
  exactly then, with round 1's quote exclusions.
- **Rule L10 (one rule, both tails).** If YES mid <= 0.15, buy NO at 1 - bid.
  If YES mid >= 0.85, buy YES at the ask. One contract, held to settlement.
  Taker fee 0.07 x 1 x P x (1 - P) per contract, no cent rounding.
- **Pass rule.** Mean net P&L per contract > 0 with a 95% UTC-day bootstrap interval
  (2,000 resamples, seed 20261208) above zero over the whole sample, **and** a
  positive mean net in each chronological half (split at the median close time).
  Otherwise "no edge found", and the 0.15 / 0.85 cut-offs are not changed afterwards.
- **Descriptive only.** Each tail separately; gross P&L; the same rule on round 1's
  window, labelled in-sample; and a maker-price sensitivity (fill at mid, no fee),
  which is not achievable for certain and cannot pass the rule.
- **Limits.** As in round 1: candle closes show no size or queue position.

## Round 3 pre-registration: two tests (recorded 2026-12-08 04:44 UTC, before any of their prices or forecasts were downloaded)

The owner asked for a more serious attempt: weather forecasts against temperature
markets, and BTC cross-market consistency. Only series listings, contract wording,
one sample settled event and API availability were checked. No KXBTCD price, no
weather-market price and no forecast-versus-outcome comparison had been read.

### Test 3A: BTC 15-minute versus the hourly KXBTCD ladder (model-free)

**Why it can work.** A 15-minute market closing at the top of hour T and every
KXBTCD market for hour T settle on the same number: the 60-second BRTI average
before T. KXBTCD pays YES if that average is **above** its strike; KXBTC15M pays YES
if it is **at least** the 15-minute strike K. For ladder strikes K_low <= K <= K_high:
P(above K_high) <= P(15-minute YES) <= P(above K_low).

- **Arbitrage A.** If KXBTCD(K_high) YES bid exceeds the 15-minute YES ask: buy
  15-minute YES at the ask and KXBTCD(K_high) NO at 1 - bid. The pair pays at least
   in every outcome ( if the average lands between K and K_high).
- **Arbitrage B.** If the 15-minute YES bid exceeds KXBTCD(K_low) YES ask: buy
  15-minute NO at 1 - bid and KXBTCD(K_low) YES at the ask. Same payoff.
- **Opportunity.** The guaranteed profit, 1 - total cost - both taker fees, is above
  zero at a 1-minute candle close. Ties exactly at a strike (rounded to the cent)
  are the only uncovered case and are reported if any occur.
- **Sample.** Every 15-minute market closing on the hour, 2026-11-07 00:00 to
  2026-12-07 00:00 UTC (720 hours), with the nearest KXBTCD strikes on each side
  of its K. Decision minutes: every candle close from 14 to 1 minutes before T.
- **Report.** Hours with at least one opportunity, the first opportunity per hour
  (to avoid counting one lasting gap 14 times), the guaranteed profit per pair,
  and realized P&L including the bonus outcome. Day-bootstrap 95% interval.
- **Pass rule.** Guaranteed profit is positive by construction, so the question is
  frequency and size: at least 5% of hours have an opportunity with guaranteed
  profit of at least 1 cent per pair after fees. Otherwise "no exploitable
  inconsistency". Fill limits (no displayed size, latency, quotes not simultaneous
  within the minute) mean a pass only justifies forward order-book capture.

### Test 3B: weather forecasts versus daily high-temperature markets

**Contract.** KXHIGHNY, KXHIGHCHI, KXHIGHMIA, KXHIGHAUS, KXHIGHDEN, KXHIGHPHIL and
KXHIGHLAX: integer °F maximum from the NWS daily climate report (stations Central
Park, Midway, Miami Intl, Austin-Bergstrom, Denver Intl, Philadelphia Intl, LAX).
Six markets a day: "X or below", four 2-degree "between" buckets (both ends
included), "Y or above". Each settled market's expiration value is the observed high.

- **Dates.** Target days 2025-01-06 to 2026-12-06. **Fit** on 2025; **development**
  2026-01-01 to 2026-06-30; **holdout** 2026-07-01 to 2026-12-06.
- **Forecast (point in time).** Open-Meteo previous-runs archive at each station's
  coordinates; hourly 2 m temperature from GFS (`gfs_seamless`) and ECMWF
  (`ecmwf_ifs025`). Forecast high F = mean of the two models' maximum hourly
  temperature over the local-standard-time calendar day; a day missing either model
  is excluded.
  - **Decision D1:** 16:00 local standard time the day before, using
    `previous_day2` values (every run predates the decision).
  - **Decision D2:** 10:00 local standard time on the day, using `previous_day1`.
- **Probability model.** Per city and decision, bias b and spread s are the mean and
  standard deviation of (observed high - F) over the 2025 fit days only. The high is
  treated as normal with mean F + b and standard deviation s, with continuity
  correction: P(T = t) = Phi((t + 0.5 - mu) / s) - Phi((t - 0.5 - mu) / s).
  Nothing is refitted on 2026 data.
- **Market price.** Mid from the last hourly candle ending at or before the decision,
  with the usual quote exclusions.
- **Scores.** Log loss and Brier, model versus market, per decision and period, on
  the same markets; bootstrap by target date (all cities together).
- **One rule.** For every bucket market: buy YES at the ask if p - ask >= 0.05,
  else buy NO at 1 - bid if bid - p >= 0.05. One contract, held to settlement,
  taker fee 0.07 x P x (1 - P) (fee multiplier 1 for every series).
- **Pass rule.** For a decision time, mean net P&L per contract > 0 with a 95%
  date-bootstrap interval above zero in **both** development and holdout. A pass
  makes the rule a paper-trading candidate, not a live strategy.
- **Limits.** Hourly candles are sparse and show no size. Open-Meteo's grid value is
  not the station thermometer; the 2025 bias term absorbs only the average gap.
  previous_dayN timing is approximate, chosen conservatively.

## Round 2 results: 10-minute long-shot rule (computed 2026-12-08, after its pre-registration)

Script: `research/kalshi/btc15m_round2.py`. Report: `research/kalshi/results/btc15m-round2-l10.json`.

**Sample.** 25,261 settled KXBTC15M markets, 2025-12-10 22:00 to 2026-09-07 23:45 UTC.
Excluded: 18 with candles that could not be downloaded, 141 with no candle ending
exactly 10 minutes before close, 67 with a one-sided or crossed quote.

**Verdict under the pre-registered rule: pass ("candidate for further work").**

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole out-of-sample period | 3,908 | 271 | 92.3% | 0.907 | 0.0058 | **+0.0108** | +0.0028 to +0.0192 |
| First half (to 2026-04-27 10:00) | 1,938 | 138 | 92.5% | 0.911 | 0.0056 | +0.0082 | -0.0037 to +0.0194 |
| Second half | 1,970 | 134 | 92.2% | 0.902 | 0.0061 | +0.0134 | +0.0025 to +0.0240 |
| Tail: YES long shot, buy NO | 1,878 | 268 | 92.9% | 0.907 | 0.0058 | +0.0159 | +0.0046 to +0.0274 |
| Tail: NO long shot, buy YES | 2,030 | 270 | 91.9% | 0.907 | 0.0058 | +0.0061 | -0.0052 to +0.0174 |
| Round 1 window (in-sample, descriptive) | 1,312 | 89 | 92.4% | 0.904 | 0.0060 | +0.0142 | -0.0005 to +0.0286 |

Maker sensitivity (fill at mid, no fee, not achievable for certain): +0.023 per contract.

**What it means.** Favourites priced at 85–99 cents ten minutes before close won a
little more often than their price implied, by enough to clear the taker fee. The
edge is small: about 1.1 cents on a 91-cent stake, roughly 1.2% per trade, about 14
trades a day. One contract per trade would have made about $42 over the 271 days.

**Cautions before treating it as real.**

- It is not steady. Net per contract by month: Dec (partial) -0.011, Jan +0.012,
  Feb +0.012, Mar +0.004, Apr +0.022, May -0.006, Jun -0.001, Jul +0.033,
  Aug +0.021, Sep (partial) +0.029. Three of ten months lost money.
- The first half's interval includes zero; the rule only required a positive mean.
- Most of the edge is in the buy-NO tail and at prices of 86–93 cents. At 94–97 cents
  the net is about zero.
- Candle quotes show no size. Whether a taker could fill at the quoted ask, in what
  size, and without moving it, is untested. A cent of slippage removes the edge.
- The 0.15 / 0.85 cut-offs came from looking at round 1. Round 2 was a fresh period,
  but this is still one of several ideas tried in these rounds (CPI base rate, BTC
  volatility model, 5-minute rule, L10, the two round-3 tests).

**Next step if pursued.** Forward paper capture only: record the order book (best
bid/ask and size) for every KXBTC15M market at 10 minutes before close, apply L10
with the same fee, and fill only against displayed size. No order is placed. The
pre-registered cut-offs stay fixed.

## Round 3 results, Test 3A: BTC 15-minute versus the hourly ladder (computed 2026-12-08)

Script: `research/kalshi/ladder_test.py`. Report: `research/kalshi/results/ladder-test-3a.json`.

**Sample.** 711 top-of-hour KXBTC15M markets closing 2026-11-07 to 2026-12-07
(129,872 KXBTCD ladder markets listed; 1,406 bracketing rungs downloaded, one
failed). 702 hours evaluated: 8 had no ladder strike on one side, 1 had a missing
candle file. Median gap between the bracketing strikes: $100. No settlement landed
exactly on a bracketing strike.

**Verdict under the pre-registered rule: no exploitable inconsistency.**

- A guaranteed profit after fees appeared in 3 of 702 hours (all side A). The
  largest was 0.40 cents per pair; none reached the 1-cent bar. Share of hours with
  an opportunity of at least 1 cent: **0%** (pass needed 5%).
- How far from arbitrage the pair usually sat (best margin over minutes 14 to 1, per
  hour, after fees): median -2.5 cents, 90th percentile -0.6 cents, 99th percentile
  -0.1 cents (descriptive, computed after the verdict).

**What it means.** The 15-minute market and the hourly ladder settle on the same
number, and Kalshi keeps them consistent to within the spread and fees. There is no
free money between the two series at minute resolution. Sub-minute gaps cannot be
seen in this data and would also be the ones fastest bots compete for.

## Round 3 results, Test 3B: weather forecasts versus daily high markets (computed 2026-12-08)

Script: `research/kalshi/weather_test.py`. Report: `research/kalshi/results/weather-test-3b.json`.

**Data.** 29,398 settled bucket markets across the seven cities (2025-01-06 to
2026-12-06); 25 candle files could not be downloaded. Archived GFS and ECMWF runs
from Open-Meteo for each settlement station.

**Fixes made before the full run, without changing any pre-registered setting.**
The downloader's date parser failed on one relisted 2024 Chicago event
(`HIGHCHI-2-24FEB28`, outside the window). Kalshi left the settlement value blank
for most markets from 2025-10-31 to 2026-01-12, and two days carry text instead of a
number (Los Angeles "70° to 71°", Miami "No"). Those days are still scored from each
market's yes/no result. They are left out of the 2025 fit, which therefore uses
299–308 days per city, mostly January to October. Where a value exists it matched
the yes/no result in every market (0 mismatches).

**Fit (2025, forecast error = observed − forecast, °F).** Day before: bias -3.8
(Los Angeles) to +1.7, standard deviation 1.9 (Miami) to 4.0. Same morning: bias
-3.0 to +2.5, standard deviation 2.0 to 3.5. The Los Angeles bias reflects the model
grid cell sitting inland of the coastal station.

**Verdict under the pre-registered rule: no edge found at either decision time.**

| Decision | Period | Markets / dates | Market log loss | Model log loss | Model minus market (95% interval) | Trades | Net per contract (95% interval) |
|---|---|---|---|---|---|---|---|
| D1, 16:00 the day before | Development | 7,231 / 181 | 0.369 | 0.478 | +0.109 (0.097 to 0.119) | 4,584 | -0.037 (-0.047 to -0.025) |
| D1 | Holdout | 5,888 / 159 | 0.349 | 0.475 | +0.126 (0.116 to 0.136) | 4,256 | -0.025 (-0.035 to -0.015) |
| D2, 10:00 the same day | Development | 5,241 / 181 | 0.394 | 0.550 | +0.156 (0.141 to 0.172) | 3,786 | -0.024 (-0.035 to -0.014) |
| D2 | Holdout | 4,307 / 159 | 0.402 | 0.567 | +0.165 (0.149 to 0.182) | 3,380 | -0.024 (-0.035 to -0.012) |

Excluded: one-sided or crossed quotes (1,146 at D1, 4,717 at D2, mostly far-out
buckets priced at zero) and 13 missing candle files per decision.

**What it means.** Free archived model runs are worse forecasts than the market by a
wide margin, and the gap is larger on the same morning: the market has seen the
morning's observations and the newer model runs, while the previous_day1 forecast
has not. Every period lost money after fees. A weather edge would need better
inputs than public model output, such as the latest runs, station observations
through the day, or a calibrated ensemble, and would still be competing with
traders who already use them.

## Overall conclusion after three rounds

Seven ideas tested: CPI base rate, BTC volatility model, BTC 5-minute rule, BTC
10-minute long-shot rule (L10), BTC 15-minute versus hourly ladder, and weather at
two decision times. Kalshi prices beat every model we built, and the two series that
settle on the same number stay consistent. The one exception is L10: favourites at
85–99 cents ten minutes before close won slightly more often than priced, enough to
clear the taker fee by about a cent, in a period it was not chosen on. That is small,
uneven month to month, and untested against real fill sizes. It justifies forward
paper capture with order-book depth, and nothing more.

## Forward paper pre-registration: L10 with live order books (recorded 2026-12-08 11:02 UTC, before any capture)

The owner approved forward paper capture of L10. No order is placed; the capture
reads public market data only and is off unless `KALSHI_BTC15M_PAPER_ENABLED=true`.

- **Rule version** `kalshi_btc15m_l10_v1`, unchanged from round 2: cut-offs 0.15 and
  0.85 on the YES mid, buy NO when YES mid <= 0.15, buy YES when YES mid >= 0.85.
- **Decision read.** For every KXBTC15M market, one public order-book read made 540
  to 600 seconds before close (the scheduler runs every five minutes, so the read is
  normally at 10:00 minus a few seconds). A market with no read in that window is
  recorded as missed and never back-filled. YES bid = best YES bid; YES ask =
  1 - best NO bid; mid = their average. A missing side or a crossed or locked book is
  recorded as no quote.
- **Primary fill.** One contract at the best displayed price for the chosen side,
  counted only if that level shows at least one contract. Fee 0.07 x multiplier x
  P x (1 - P), unrounded, with the multiplier read from the series at decision time
  (fee type must be quadratic). The single-fill fee with Kalshi's cent rounding is
  recorded alongside, descriptive only.
- **Depth check.** For each trade, also the average price and filled quantity for 10
  and 100 contracts, walking the displayed levels on that side.
- **Settlement.** The market's own yes/no result once it is finalized.
- **Evaluation date.** The later of 60 UTC days after the first capture and 1,000
  settled trades. Running counts may be viewed earlier, but no verdict is taken and
  nothing is changed before then.
- **Pass rule.** Mean net per contract of the primary fill > 0 with a 95% UTC-day
  bootstrap interval above zero (2,000 resamples, seed 20261208), **and** a positive
  mean net per contract at 10 contracts (trades where fewer than 10 fill count only
  what filled). A pass justifies taking a bounded live pilot to the owner as a
  separate decision; it authorizes nothing by itself. A fail ends the L10 line.

### Forward capture implementation (December 8, source only, not deployed)

- **Gate.** `KALSHI_BTC15M_PAPER_ENABLED` (default false; forced false in both PHPUnit
  configurations). When true, the scheduler runs `kalshi:btc15m-paper run` every five
  minutes, in the background and ahead of other jobs, so the read lands at about
  10:00 before close. No other gate, credential or account client is involved.
- **Reads.** Four fixed public GET routes in `PublicResearchHttp`: open KXBTC15M
  markets, the KXBTC15M series (fee type and multiplier), one market's order book, and
  one market's detail for settlement. Tickers must match `KXBTC15M-YYMONDDHHMM-MM`;
  no other query is accepted. No credentials, redirects or retries.
- **Rule.** `App\Services\PredictionMarkets\KalshiBtc15mPaper`, rule version
  `kalshi_btc15m_l10_v1`, exact decimals throughout. Each market gets at most one
  row (unique on rule version and ticker), with status `trade`, `no_trade`,
  `no_fill`, `no_quote`, `missed` or `unusable`, plus raw response hashes and the top
  10 book levels on each side. A failed read records nothing, so a later run in the
  window can still decide; after the window the market is recorded as missed.
- **Settlement.** Trades are settled from the market's finalized result, at least
  30 seconds after close, up to 12 per run.
- **Storage.** Migration `2026_12_08_000053` adds `pm_btc15m_paper_decisions` and
  `pm_btc15m_paper_settlements`. On PostgreSQL both are append-only (the existing
  `pm_history_immutable` trigger) and check constraints reject impossible statuses,
  sides and trade rows.
- **Reports.** `php artisan kalshi:btc15m-paper report` gives running counts and means
  and never a verdict. `php artisan kalshi:btc15m-paper export` writes
  `storage/app/private/research/kalshi/forward-l10-export.json`, which
  `python3 -I research/kalshi/forward_l10_eval.py` scores under the pass rule above;
  before the evaluation date it reports `not_due`.
- **Tests.** `tests/Feature/PredictionMarkets/KalshiBtc15mPaperTest.php` (fake HTTP,
  stray requests refused): both tails, inclusive cut-offs, the middle band, one-sided,
  crossed, thin, malformed and unreviewed-fee books, window timing, idempotency,
  settlement, provider failure and route validation.
  `tests/Integration/KalshiBtc15mPaperPostgresTest.php`: schema placement, exact
  decimals, microsecond times, append-only history and check constraints.
- **Live read-only check (2026-12-08 12:05:03 UTC, nothing stored).** The decision
  code ran on real public reads for `KXBTC15M-26DEC080715-15` (close 12:15 UTC):
  read 596.07 seconds before close, fee type quadratic with multiplier 1, YES bid
  0.088 and ask 0.089 (sub-cent ticks parsed), mid 0.0885, so buy NO at 0.912 with
  1,780.04 contracts displayed at that price. Fee per contract 0.00561792; 10 and 100
  contracts fill entirely at 0.912; the single fill with cent rounding costs 0.008.
  This shows the reads, parsing and arithmetic work. It is not a capture and not
  part of the evaluation sample.

### Deployment and first capture (December 8, 14:55 UTC)

Release `a69aeb7` is deployed with migration `000053` (batch 33) and
`KALSHI_BTC15M_PAPER_ENABLED=true` in the runtime only. The evaluation sample starts
with the 15:00 UTC market, recorded `missed` because the scheduler restarted 277 s
before its close. The first in-window read was the 15:15 market at 15:05:02.23 UTC
(597.765 s before close): YES 0.69 / 0.70, mid 0.695, `no_trade`. The rule, window
and evaluation date above are fixed for the whole capture; deployment and
verification evidence is in the development checklist.

## Cross-market pre-registration: L10 on other fast-settling series (recorded 2026-12-10 16:32 UTC, before any of their prices or outcome rates were read)

The open question after round 2 is whether the L10 long-shot result is a general
pattern in fast-settling Kalshi markets or a one-series fluke. This test applies the
round-2 rule, unchanged, to other series. Only the public `/series` listing and the
settled-market listings (ticker, open/close time, strike, result field unread) had been
downloaded when this section was written. No candle, quote or outcome rate from any
of these series had been read. Script: `research/kalshi/l10_cross_market.py`.

**Discovery (2026-12-10).** The `/series` endpoint lists 17,774 series; 150 have
frequency `fifteen_min` or `hourly` (test series excluded). Settled markets were
counted for all 150 (listings capped at 40 pages per endpoint, so counts of 40,000+
or 80,000+ are lower bounds). 77 series have at least 2,000 settled markets, every
one of them with `quadratic` fees at multiplier 1; 61 have none and 12 have fewer than
2,000. Of the 77, 22 are one binary market per event (all 15-minute up/down series,
314,763 settled markets together) and 55 are multi-strike ladders or multi-outcome
events (every hourly series, the 15-minute "Coin Race", the hourly temperature
series). Ladders are a different regime, with most strikes deep out of the money, so
only one-market-per-event series are candidates here. Fee-change history
(`/series/fee_changes`) is empty for every tested series, so the multiplier is 1
throughout. Daily series were not counted: up/down contracts settle once a day and
cannot reach 2,000 markets.

**Series tested (fixed before any price was read).** Seven series across three asset
classes, chosen for size and variety, with a download budget of about 63,000 candle
requests at the existing rate limit. Crypto series are capped at their 10,000 most
recent settled markets by close time (about 104 days); the others use every settled
market. Nothing else is added or dropped afterwards.

| Series | Title | Settled markets | Sample | Sample closes |
|---|---|---|---|---|
| KXETH15M | ETH 15 min | 34,129 | most recent 10,000 | 2026-08-27 04:15 to 2026-12-10 16:00 |
| KXSOL15M | SOL 15 min | 31,765 | most recent 10,000 | 2026-08-27 04:15 to 2026-12-10 16:00 |
| KXXRP15M | XRP 15 min | 28,546 | most recent 10,000 | 2026-08-27 04:15 to 2026-12-10 16:00 |
| KXDOGE15M | DOGE 15 min | 25,162 | most recent 10,000 | 2026-08-27 04:15 to 2026-12-10 16:00 |
| KXGOLD15M | Gold 15-minute | 8,933 | all | 2026-07-31 18:15 to 2026-12-10 16:00 |
| KXWTI15M | WTI 15-minute | 9,278 | all | 2026-07-31 18:15 to 2026-12-10 16:00 |
| KXEURUSD15M | 15-minute EURUSD | 5,240 | all | 2026-09-23 22:30 to 2026-12-10 16:00 |

Not tested, with the reason: KXBNB15M, KXHYPE15M, KXNEAR15M, KXZEC15M (more crypto
of the same kind; budget), the other commodity and FX 15-minute series (smaller;
budget), and every ladder or multi-outcome series (different regime). They remain
available for a later round under the same rule.

- **Decision time.** When two thirds of the market's life (open to close) has
  elapsed: 10 minutes before close for a 15-minute market, the same relative point
  as round 2. The quote is the 1-minute candle ending exactly then, with round 1's
  exclusions (missing side, bid <= 0, ask >= 1, crossed). One KXGOLD15M market whose
  decision time is not on a minute boundary is excluded.
- **Rule L10, unchanged.** If YES mid <= 0.15, buy NO at 1 - bid. If YES mid >= 0.85,
  buy YES at the ask. One contract, held to settlement. Taker fee
  0.07 x 1 x P x (1 - P) per contract, no cent rounding. Gross and net P&L as in round 2.
- **Development/holdout split.** Each series is split at the median close time of its
  sample into a first (development) and second (holdout) half.
- **Per-series pass rule.** Mean net P&L per contract > 0 **and** a 95% UTC-day block
  bootstrap interval (2,000 resamples, seed 20261208) above zero **in each half**.
  This is stricter than round 2, which required the interval above zero over the
  whole sample and only a positive mean in each half; under this rule round 2's
  KXBTC15M result would not have passed (its first-half interval included zero).
  KXBTC15M's round-2 sample is re-scored under this rule as a reference row,
  descriptive only.
- **Aggregate question.** Does L10 pass in at least half (4 or more) of the 7 series?
  Yes means the long-shot overpricing is a general pattern worth a wider forward
  capture; no means it is series-specific or too small to detect here, and the BTC
  forward capture stands alone.
- **Descriptive only.** Each tail separately; whole-sample statistics; net by month
  and by 2-cent price bin; a maker-price sensitivity (fill at mid, no fee); and a
  pooled result over all seven series' trades with the same day bootstrap. None of
  these decides the pass.
- **Power.** With about 15% of markets producing a trade (round 2's rate), a 10,000
  market sample gives about 1,500 trades, 750 per half; the round-2 effect of about
  +1 cent had an interval half-width of about 0.8 cents on 3,900 trades, so a true
  +1 cent edge would often fail a per-half interval test here. A fail therefore means
  "not shown", not "shown absent"; the pooled result is reported for that reason.
- **Limits.** As in rounds 1 and 2: candle closes show no size or queue position; a
  cent of slippage removes an edge of this size.

**Method amendment (2026-12-10 16:52 UTC, before any scoring).** The deployed L10
paper capture shares this machine's public API address, and its 16:50:05 UTC read
failed with `PROVIDER_RATE_LIMITED` during the bulk download. From 16:52 UTC the
download is throttled to at most 2 requests per second, with no request during
seconds 0–20 of any minute divisible by 5 (when the capture makes its three reads).
Markets settled after the historical cutoff (2026-10-11) are fetched 20–25 at a
time through `/markets/candlesticks`; older markets one at a time through
`/historical/markets/{ticker}/candlesticks`. The sample, rule and pass criteria are
unchanged.

## Cross-market results: L10 on seven other 15-minute series (computed 2026-12-10, after the pre-registration)

Script: `research/kalshi/l10_cross_market.py` (`score`, then `render` for these tables).
Report: `research/kalshi/results/l10-cross-market.json`.

**Download.** 1-minute candles around the decision time for all 63,450 markets in
the seven samples: 25,933 single historical requests and about 1,400 batch requests,
16:33 to 20:41 UTC, zero errors, 386 MB cached under
`storage/app/private/research/kalshi/xm-candles/`. Every sampled market has a candle
file. Exclusions at the decision minute: none for ETH, SOL and XRP; 1 crossed quote
for DOGE; 239 for Gold (231 with no candle ending at that minute, 7 crossed, 1 not on a
minute boundary); 90 for WTI (79 no candle, 11 crossed); 188 for EURUSD (11 no candle,
177 one-sided or crossed, 3.4% of its markets).

**Verdict under the pre-registered rule: 0 of 7 series pass. The aggregate question
("at least half") is answered no.** The reference row shows KXBTC15M's round-2 sample
under the same stricter rule; it fails too, as the pre-registration anticipated.

### Per-series verdicts

| Series | Markets | Excluded | Trades | Net per contract | First half net (95% interval) | Second half net (95% interval) | Verdict |
|---|---|---|---|---|---|---|---|
| KXETH15M | 10,000 | 0 | 5,381 | +0.0015 | -0.0002 (-0.0083 to +0.0085) | +0.0031 (-0.0059 to +0.0118) | fail |
| KXSOL15M | 10,000 | 0 | 5,463 | -0.0029 | -0.0009 (-0.0080 to +0.0061) | -0.0050 (-0.0138 to +0.0034) | fail |
| KXXRP15M | 10,000 | 0 | 5,472 | +0.0017 | +0.0064 (-0.0026 to +0.0147) | -0.0030 (-0.0132 to +0.0063) | fail |
| KXDOGE15M | 10,000 | 1 | 5,401 | +0.0027 | +0.0074 (+0.0009 to +0.0142) | -0.0023 (-0.0125 to +0.0067) | fail |
| KXGOLD15M | 8,933 | 239 | 4,291 | +0.0058 | +0.0078 (-0.0005 to +0.0159) | +0.0040 (-0.0038 to +0.0115) | fail |
| KXWTI15M | 9,278 | 90 | 4,192 | +0.0008 | -0.0011 (-0.0107 to +0.0079) | +0.0027 (-0.0049 to +0.0105) | fail |
| KXEURUSD15M | 5,240 | 188 | 2,461 | -0.0151 | -0.0093 (-0.0191 to -0.0003) | -0.0209 (-0.0338 to -0.0086) | fail |
| KXBTC15M (round 2 sample, reference) | 25,261 | 226 | 3,908 | +0.0108 | +0.0082 (-0.0037 to +0.0194) | +0.0134 (+0.0025 to +0.0240) | fail |

Interval = 95% UTC-day block bootstrap, 2,000 resamples, seed 20261208. A pass needs
both halves' intervals above zero.

### Trade rate and tails by series

| Series | Trades / markets | Hit rate | Mean price | Buy-NO tail net (95%) | Buy-YES tail net (95%) |
|---|---|---|---|---|---|
| KXETH15M | 5,381 / 10,000 = 54% | 95.1% | 0.946 | +0.0018 (-0.0060 to +0.0096) | +0.0011 (-0.0076 to +0.0092) |
| KXSOL15M | 5,463 / 10,000 = 55% | 94.7% | 0.947 | -0.0066 (-0.0150 to +0.0015) | +0.0009 (-0.0070 to +0.0085) |
| KXXRP15M | 5,472 / 10,000 = 55% | 95.0% | 0.945 | +0.0006 (-0.0084 to +0.0087) | +0.0029 (-0.0057 to +0.0102) |
| KXDOGE15M | 5,401 / 10,000 = 54% | 95.4% | 0.948 | +0.0015 (-0.0072 to +0.0097) | +0.0038 (-0.0041 to +0.0114) |
| KXGOLD15M | 4,291 / 8,933 = 48% | 95.1% | 0.941 | +0.0067 (-0.0012 to +0.0145) | +0.0048 (-0.0023 to +0.0123) |
| KXWTI15M | 4,192 / 9,278 = 45% | 94.3% | 0.939 | +0.0023 (-0.0066 to +0.0112) | -0.0005 (-0.0090 to +0.0075) |
| KXEURUSD15M | 2,461 / 5,240 = 47% | 93.7% | 0.948 | -0.0249 (-0.0386 to -0.0124) | -0.0045 (-0.0158 to +0.0060) |
| KXBTC15M | 3,908 / 25,261 = 15% | 92.3% | 0.907 | +0.0159 (+0.0046 to +0.0274) | +0.0061 (-0.0052 to +0.0174) |

### Pooled over the seven series (descriptive)

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| All seven series | 32,661 | 130 | 94.9% | 0.945 | 0.0035 | +0.0002 | -0.0028 to +0.0031 |
| Tail: YES long shot, buy NO | 16,330 | 130 | 94.7% | 0.944 | 0.0036 | -0.0012 | -0.0053 to +0.0031 |
| Tail: NO long shot, buy YES | 16,331 | 129 | 95.1% | 0.946 | 0.0035 | +0.0017 | -0.0023 to +0.0054 |


**What the numbers say.**

- **No general long-shot overpricing.** Pooled over 32,661 trades in seven series the
  rule nets +0.0002 per contract, with an interval of -0.0028 to +0.0031: zero, and
  tight enough to exclude an edge the size of BTC's round-2 result (+0.0108).
  Both tails are zero as well (buy NO -0.0012, buy YES +0.0017).
- **These markets sit at the extremes far more often than BTC.** 45–55% of markets
  trigger the rule, against 15% for KXBTC15M, with a mean price of 0.94–0.95 against
  0.907 and a hit rate near 95%. Ten minutes before close these 15-minute markets are
  usually already decided; the typical trade is at 96–99 cents, where the fee is
  about 0.2 cents and any mispricing is a fraction of a cent.
- **Gold is the nearest thing to a positive.** Its whole-sample interval just clears
  zero (+0.0058, +0.0001 to +0.0112) and every month but December is positive, but
  neither half's interval excludes zero (first +0.0078, -0.0005 to +0.0159; second
  +0.0040, -0.0038 to +0.0115), so it fails the pre-registered rule. It is also the
  series with the most missing decision candles (231), which are thin-book minutes.
- **EURUSD goes the other way.** Favourites were overpriced: -0.0151 per contract,
  interval -0.0233 to -0.0071, both halves negative, with the loss concentrated in
  the buy-NO tail (-0.0249) and at 88–91 cents (-0.0844 and -0.0610 per contract).
  Its book is also the thinnest here (177 one-sided or crossed quotes).
- **Half-to-half reversals.** DOGE's first half clears zero (+0.0074, +0.0009 to
  +0.0142) and its second half is negative (-0.0023). XRP's first half is +0.0064 and
  its second -0.0030. No series is positive with an interval above zero in both halves.
- **Where BTC's edge lives, the others do not have it.** BTC's round-2 net was positive
  in every bin from 86 to 93 cents (+0.0067 to +0.0202). In the same bins the other
  series are mixed to negative: SOL -0.0228 and -0.0263 at 88–91 cents, XRP -0.0230
  at 86–87, WTI -0.0179 at 86–87, EURUSD negative throughout.

### Net per contract by 2-cent price bin (trades in brackets)

| Price | KXETH15M | KXSOL15M | KXXRP15M | KXDOGE15M | KXGOLD15M | KXWTI15M | KXEURUSD15M | KXBTC15M |
|---|---|---|---|---|---|---|---|---|
| 0.86–0.87 | +0.0104 (396) | +0.0117 (375) | -0.0230 (381) | +0.0054 (323) | +0.0285 (327) | -0.0179 (359) | -0.0095 (119) | +0.0202 (779) |
| 0.88–0.89 | -0.0157 (445) | -0.0228 (414) | +0.0056 (431) | +0.0068 (396) | +0.0039 (346) | -0.0083 (406) | -0.0844 (203) | +0.0067 (810) |
| 0.90–0.91 | +0.0061 (668) | -0.0263 (678) | -0.0135 (728) | -0.0125 (668) | -0.0004 (630) | -0.0035 (578) | -0.0610 (246) | +0.0116 (933) |
| 0.92–0.93 | +0.0074 (583) | -0.0052 (635) | -0.0005 (636) | -0.0121 (603) | +0.0040 (547) | +0.0026 (548) | -0.0164 (252) | +0.0150 (621) |
| 0.94–0.95 | +0.0046 (758) | +0.0034 (714) | +0.0121 (752) | +0.0142 (736) | +0.0080 (662) | +0.0001 (632) | -0.0020 (321) | +0.0022 (426) |
| 0.96–0.97 | -0.0035 (1,028) | +0.0036 (1,034) | +0.0105 (1,108) | +0.0062 (1,029) | +0.0004 (851) | +0.0135 (873) | +0.0061 (463) | -0.0007 (247) |
| 0.98–0.99 | +0.0017 (1,503) | +0.0026 (1,613) | +0.0037 (1,436) | +0.0054 (1,646) | +0.0070 (928) | +0.0024 (796) | -0.0022 (857) | +0.0037 (92) |

### Per-series detail

#### KXETH15M

Sample closes 2026-08-27T04:15:00Z to 2026-12-10T16:00:00Z; split at 2026-10-18T22:15:00Z. Exclusions: {}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 5,381 | 106 | 95.1% | 0.946 | 0.0035 | +0.0015 | -0.0046 to +0.0071 |
| First half (development) | 2,733 | 53 | 94.8% | 0.944 | 0.0036 | -0.0002 | -0.0083 to +0.0085 |
| Second half (holdout) | 2,648 | 54 | 95.4% | 0.947 | 0.0034 | +0.0031 | -0.0059 to +0.0118 |
| Tail: YES long shot, buy NO | 2,706 | 106 | 95.0% | 0.945 | 0.0035 | +0.0018 | -0.0060 to +0.0096 |
| Tail: NO long shot, buy YES | 2,675 | 106 | 95.1% | 0.946 | 0.0035 | +0.0011 | -0.0076 to +0.0092 |

Maker sensitivity (fill at mid, no fee): +0.0068. Net by month: 2026-08 -0.0114, 2026-09 -0.0017, 2026-10 +0.0017, 2026-11 +0.0002, 2026-12 +0.0213.

#### KXSOL15M

Sample closes 2026-08-27T04:15:00Z to 2026-12-10T16:00:00Z; split at 2026-10-18T22:15:00Z. Exclusions: {}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 5,463 | 106 | 94.7% | 0.947 | 0.0034 | -0.0029 | -0.0085 to +0.0026 |
| First half (development) | 2,784 | 53 | 94.9% | 0.946 | 0.0035 | -0.0009 | -0.0080 to +0.0061 |
| Second half (holdout) | 2,679 | 54 | 94.6% | 0.948 | 0.0033 | -0.0050 | -0.0138 to +0.0034 |
| Tail: YES long shot, buy NO | 2,746 | 106 | 94.3% | 0.946 | 0.0035 | -0.0066 | -0.0150 to +0.0015 |
| Tail: NO long shot, buy YES | 2,717 | 106 | 95.2% | 0.948 | 0.0033 | +0.0009 | -0.0070 to +0.0085 |

Maker sensitivity (fill at mid, no fee): +0.0029. Net by month: 2026-08 -0.0038, 2026-09 +0.0003, 2026-10 -0.0021, 2026-11 -0.0043, 2026-12 -0.0116.

#### KXXRP15M

Sample closes 2026-08-27T04:15:00Z to 2026-12-10T16:00:00Z; split at 2026-10-18T22:15:00Z. Exclusions: {}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 5,472 | 106 | 95.0% | 0.945 | 0.0035 | +0.0017 | -0.0047 to +0.0078 |
| First half (development) | 2,746 | 53 | 95.3% | 0.943 | 0.0037 | +0.0064 | -0.0026 to +0.0147 |
| Second half (holdout) | 2,726 | 54 | 94.8% | 0.948 | 0.0033 | -0.0030 | -0.0132 to +0.0063 |
| Tail: YES long shot, buy NO | 2,710 | 106 | 94.9% | 0.945 | 0.0036 | +0.0006 | -0.0084 to +0.0087 |
| Tail: NO long shot, buy YES | 2,762 | 106 | 95.2% | 0.946 | 0.0035 | +0.0029 | -0.0057 to +0.0102 |

Maker sensitivity (fill at mid, no fee): +0.0076. Net by month: 2026-08 +0.0075, 2026-09 +0.0079, 2026-10 +0.0036, 2026-11 -0.0063, 2026-12 -0.0008.

#### KXDOGE15M

Sample closes 2026-08-27T04:15:00Z to 2026-12-10T16:00:00Z; split at 2026-10-18T22:15:00Z. Exclusions: {'one_sided_or_crossed': 1}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 5,401 | 106 | 95.4% | 0.948 | 0.0033 | +0.0027 | -0.0028 to +0.0082 |
| First half (development) | 2,777 | 53 | 95.9% | 0.948 | 0.0034 | +0.0074 | +0.0009 to +0.0142 |
| Second half (holdout) | 2,624 | 54 | 95.0% | 0.949 | 0.0033 | -0.0023 | -0.0125 to +0.0067 |
| Tail: YES long shot, buy NO | 2,686 | 106 | 95.3% | 0.948 | 0.0033 | +0.0015 | -0.0072 to +0.0097 |
| Tail: NO long shot, buy YES | 2,715 | 106 | 95.5% | 0.948 | 0.0033 | +0.0038 | -0.0041 to +0.0114 |

Maker sensitivity (fill at mid, no fee): +0.0090. Net by month: 2026-08 +0.0022, 2026-09 +0.0108, 2026-10 +0.0034, 2026-11 -0.0007, 2026-12 -0.0167.

#### KXGOLD15M

Sample closes 2026-07-31T18:15:00Z to 2026-12-10T16:00:00Z; split at 2026-10-01T11:15:00Z. Exclusions: {'no_candle_at_minute': 231, 'one_sided_or_crossed': 7, 'decision_not_on_minute': 1}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 4,291 | 117 | 95.1% | 0.941 | 0.0038 | +0.0058 | +0.0001 to +0.0112 |
| First half (development) | 2,032 | 59 | 95.0% | 0.938 | 0.0040 | +0.0078 | -0.0005 to +0.0159 |
| Second half (holdout) | 2,259 | 59 | 95.2% | 0.944 | 0.0036 | +0.0040 | -0.0038 to +0.0115 |
| Tail: YES long shot, buy NO | 2,191 | 115 | 95.0% | 0.939 | 0.0039 | +0.0067 | -0.0012 to +0.0145 |
| Tail: NO long shot, buy YES | 2,100 | 116 | 95.2% | 0.944 | 0.0036 | +0.0048 | -0.0023 to +0.0123 |

Maker sensitivity (fill at mid, no fee): +0.0127. Net by month: 2026-07 +0.0654, 2026-08 +0.0109, 2026-09 +0.0055, 2026-10 +0.0095, 2026-11 +0.0043, 2026-12 -0.0134.

#### KXWTI15M

Sample closes 2026-07-31T18:15:00Z to 2026-12-10T16:00:00Z; split at 2026-10-06T16:15:00Z. Exclusions: {'no_candle_at_minute': 79, 'one_sided_or_crossed': 11}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 4,192 | 129 | 94.3% | 0.939 | 0.0039 | +0.0008 | -0.0052 to +0.0069 |
| First half (development) | 2,104 | 64 | 94.3% | 0.941 | 0.0038 | -0.0011 | -0.0107 to +0.0079 |
| Second half (holdout) | 2,088 | 66 | 94.3% | 0.937 | 0.0040 | +0.0027 | -0.0049 to +0.0105 |
| Tail: YES long shot, buy NO | 2,017 | 128 | 94.4% | 0.938 | 0.0040 | +0.0023 | -0.0066 to +0.0112 |
| Tail: NO long shot, buy YES | 2,175 | 124 | 94.3% | 0.940 | 0.0039 | -0.0005 | -0.0090 to +0.0075 |

Maker sensitivity (fill at mid, no fee): +0.0088. Net by month: 2026-08 -0.0010, 2026-09 +0.0011, 2026-10 -0.0062, 2026-11 +0.0031, 2026-12 +0.0188.

#### KXEURUSD15M

Sample closes 2026-09-23T22:30:00Z to 2026-12-10T16:00:00Z; split at 2026-11-02T20:00:00Z. Exclusions: {'no_candle_at_minute': 11, 'one_sided_or_crossed': 177}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 2,461 | 66 | 93.7% | 0.948 | 0.0033 | -0.0151 | -0.0233 to -0.0071 |
| First half (development) | 1,240 | 33 | 94.4% | 0.950 | 0.0032 | -0.0093 | -0.0191 to -0.0003 |
| Second half (holdout) | 1,221 | 34 | 92.9% | 0.946 | 0.0035 | -0.0209 | -0.0338 to -0.0086 |
| Tail: YES long shot, buy NO | 1,274 | 64 | 92.9% | 0.950 | 0.0032 | -0.0249 | -0.0386 to -0.0124 |
| Tail: NO long shot, buy YES | 1,187 | 65 | 94.5% | 0.946 | 0.0034 | -0.0045 | -0.0158 to +0.0060 |

Maker sensitivity (fill at mid, no fee): -0.0007. Net by month: 2026-09 -0.0105, 2026-10 -0.0070, 2026-11 -0.0244, 2026-12 -0.0155.

#### KXBTC15M (round 2 sample, reference)

Sample closes 2025-12-10T22:00:00Z to 2026-09-07T23:45:00Z; split at 2026-04-27T10:00:00Z. Exclusions: {'candles_missing': 18, 'no_candle_at_minute': 141, 'one_sided_or_crossed': 67}.

| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |
|---|---|---|---|---|---|---|---|
| Whole sample | 3,908 | 271 | 92.3% | 0.907 | 0.0058 | +0.0108 | +0.0028 to +0.0192 |
| First half (development) | 1,938 | 138 | 92.5% | 0.911 | 0.0056 | +0.0082 | -0.0037 to +0.0194 |
| Second half (holdout) | 1,970 | 134 | 92.2% | 0.902 | 0.0061 | +0.0134 | +0.0025 to +0.0240 |
| Tail: YES long shot, buy NO | 1,878 | 268 | 92.9% | 0.907 | 0.0058 | +0.0159 | +0.0046 to +0.0274 |
| Tail: NO long shot, buy YES | 2,030 | 270 | 91.9% | 0.907 | 0.0058 | +0.0061 | -0.0052 to +0.0174 |

Maker sensitivity (fill at mid, no fee): +0.0232. Net by month: 2025-12 -0.0110, 2026-01 +0.0116, 2026-02 +0.0123, 2026-03 +0.0036, 2026-04 +0.0220, 2026-05 -0.0057, 2026-06 -0.0010, 2026-07 +0.0325, 2026-08 +0.0208, 2026-09 +0.0286.

**Cautions.**

- Power was limited by design: a true +1 cent edge would often fail the per-half
  interval test on 2,000–2,700 trades. But the pooled interval has the power, and it
  is centred on zero, so this is a null result, not an inconclusive one. Gold is the
  only series where a smaller real edge remains plausible.
- The samples cover August–December 2026 (EURUSD from late September); BTC's round-2
  sample covered December 2025 to early September 2026. A regime change over time
  cannot be fully separated from a difference between series. In the overlapping
  weeks (late August to early September) BTC's months were strongly positive
  (+0.0208, +0.0286) while ETH's were negative (-0.0114, -0.0017) and the others were
  near zero, which points to a series difference rather than a calendar one, but the
  overlap is short.
- Candle quotes still show no size. The exclusion counts for Gold, WTI and EURUSD
  show these books are thinner than BTC's; a taker fill at the quoted price is less
  certain, which would make every number above worse.
- The price-bin and month breakdowns are descriptive and were not pre-registered as
  decisions. Nothing in them is a licence to pick a sub-range of prices.

**What this implies for the BTC forward capture.**

- The long-shot overpricing behind L10 is **not a general behavioural pattern** in
  fast-settling Kalshi markets. It appears in KXBTC15M alone among the eight series
  now tested, and KXBTC15M is also the only one where favourites at 86–93 cents are
  common ten minutes before close (its mean trade price is 0.907 against 0.94–0.95
  elsewhere). The BTC result is therefore either a feature of that one deeper,
  slower-to-decide book or a chance finding among the ideas tried in these rounds.
- The forward paper capture on KXBTC15M continues **unchanged**, with its
  pre-registered rule, window and evaluation date (February 6, 2027): that capture is
  the only test that can settle whether the BTC edge survives real order-book depth.
  Its prior has moved down. It should **not** be widened to other series, and a null
  forward result should close this line of work rather than prompt a search for the
  next series or cut-off.
- No application code changed in this round. No order was placed and no credential
  was used; every read was a public GET under the throttle recorded above.

## Consistency pre-registration: arithmetic identities inside Kalshi events (recorded 2026-12-12 18:16 UTC, before any of these prices were read)

After eight tests the only open question the owner wants answered is whether any
mechanical, model-free mispricing exists **inside** a Kalshi event: legs of one event
that settle on the same number and must therefore satisfy an arithmetic identity.
Round 3 test 3A checked one such identity across two series (KXBTC15M against the
KXBTCD ladder) and found nothing. This test checks three identities on three event
types, at minute resolution, with the same public candle data. Only the cached series
listing and the cached settled-market listings (ticker, event, open/close time, strike
type and strikes, result) were used to choose the sample; no candle of any of these
series had been read when this section was written. Script:
`research/kalshi/consistency_arb.py` (`fetch`, `score`, `render`).

**Series and identities.** All five series charge the quadratic taker fee at
multiplier 1 (`fee_multiplier` in the cached series listing; `/series/fee_changes` was
empty for every series counted on 2026-12-10).

| Event type | Series | Legs per event | Identity |
|---|---|---|---|
| One-of-N "Coin Race 15 minutes" | KXCRYPTOLEAD15M | 5 (BTC, ETH, SOL, XRP, HYPE) | Exactly one leg settles YES |
| Hourly above/below ladder | KXBTCD ($100 apart), KXETHD ($5 apart) | 188 / 300 strikes | P(above K_j) >= P(above K_j+1) |
| Hourly range against its ladder | KXBTC with KXBTCD, KXETH with KXETHD | 186 / 298 "between" markets | P(K_j < price <= K_j+1) = P(above K_j) - P(above K_j+1) |

The range market "B" with floor F and cap C matches the ladder strikes K_j = F - 0.01
and K_j+1 = C (both quoted to the cent; `greater` pays YES strictly above its strike,
`between` pays YES from F to C inclusive, so B + A_j+1 = A_j in every outcome with no
tie gap). Every `between` market in the sample matched two listed ladder strikes
(186 of 186 per BTC hour, 298 of 298 per ETH hour). The range series' two tail
markets (`less`, `greater`) are reported descriptively against the ladder end strikes
and do not enter the verdict.

**Riskless sets and their profit** (all legs bought as a taker at the candle-close
quotes of the same minute; `ask` and `bid` are YES prices; NO is bought at 1 - bid;
`f(P) = 0.07 x 1 x P x (1 - P)` per contract, no cent rounding, as in every earlier
round):

1. One-of-N, buy every YES: payoff exactly 1; profit = 1 - sum(ask_i) - sum f(ask_i).
2. One-of-N, buy every NO: payoff exactly N - 1; profit = sum(bid_i) - 1 - sum f(1 - bid_i).
3. Ladder, adjacent strikes K_j < K_j+1: buy YES at K_j, buy NO at K_j+1; payoff >= 1;
   profit = bid_j+1 - ask_j - f(ask_j) - f(1 - bid_j+1).
4. Range, set 1: buy B YES, buy A_j+1 YES, buy A_j NO; payoff exactly 1;
   profit = bid_j - ask_j+1 - ask_B - f(ask_B) - f(ask_j+1) - f(1 - bid_j).
5. Range, set 2: buy B NO, buy A_j YES, buy A_j+1 NO; payoff exactly 2;
   profit = bid_B + bid_j+1 - ask_j - f(1 - bid_B) - f(ask_j) - f(1 - bid_j+1).

A **qualifying violation** is a set whose profit is **at least 0.01 per set** after all
leg fees. Smaller positive values are counted separately and do not qualify.

- **Quotes.** For each leg, the 1-minute candle ending exactly at the decision second;
  `yes_bid.close` and `yes_ask.close` (or their `_dollars` forms). A leg is usable
  when both sides are present and bid <= ask; bid = 0 or ask = 1 is usable (a dead side
  can only make an identity harder to violate). A set with any unusable leg, or any
  leg with no candle at that minute, is unevaluable at that minute and counted as such.
- **Decision minutes (primary).** The same minute for every leg of the event, at one
  third and two thirds of the event's life measured from close: 10 and 5 minutes
  before close for the 15-minute events, 40 and 20 minutes before close for the
  hourly events (ladder strikes listed a day early share the same close, so minutes
  before close is the common clock). Every evaluable set is checked at both minutes.
- **All minutes (descriptive).** Every candle close of the last 14 minutes (15-minute
  events) or last 59 minutes (hourly events), to count violation-minutes and measure
  how long a qualifying violation of one set persists (consecutive minutes).
- **Sample (fixed now, from the cached listings).** Settled after the historical
  cutoff (2026-10-11), so every market is reachable through the batch candle endpoint.
  - KXCRYPTOLEAD15M: all 5,735 events closing 2026-10-11 00:00 to 2026-12-10 16:00
    UTC that have five settled legs and exactly one YES (18 post-cutoff events with
    three legs and no YES are excluded).
  - KXBTCD + KXBTC: all 166 hours closing 2026-12-01 12:00 to 2026-12-10 16:00 UTC
    for which the cached listings hold a complete 188-market event in both series
    (gaps on December 3 and 10 are listing gaps, not a choice).
  - KXETHD + KXETH: all 132 hours closing 2026-12-04 19:00 to 2026-12-10 16:00 UTC
    with complete 300-market events in both series.
  - Not tested: the October 1–10 hours in the listings (settled before the cutoff;
    one historical request per strike would cost 188–300 requests an hour), KXSOLD
    and KXSOLE (not needed for a verdict), daily series.
- **Download.** About 2,000 batch requests (`/markets/candlesticks`, at most 100
  tickers and 10,000 candles per call: consecutive Coin Race events share one call;
  each hourly event takes 2 calls per BTC series and 3 per ETH series for its last
  62 minutes), under the cross-market throttle: at most 2 requests per second and no
  request during seconds 0–20 of any minute divisible by 5, generic client name.
- **Report, per identity and series.** Events evaluated and unevaluable (with
  reasons) at each primary minute; sets checked; qualifying violations (count, share
  of events with at least one, share of sets); their size in cents (median, 90th
  percentile, maximum); positive-but-sub-cent counts; from the all-minutes scan, the
  duration of qualifying violations in consecutive minutes (median, maximum) and
  violation-minutes per event; the realized payoff of each qualifying set (it must
  equal the guaranteed payoff; any difference is a data or contract-reading error and
  is reported). Thin-book clustering: for every set at a primary minute, the smallest
  `open_interest` and the smallest candle `volume` across its legs; the share of
  qualifying violations whose smallest open interest is below the 25th percentile of
  all evaluated sets of that identity, against the 25% expected if violations were
  spread evenly.
- **Verdict rule (same bar as test 3A).** For each identity and series: "exploitable
  inconsistency" if at least 5% of evaluated events have a qualifying violation at a
  primary decision minute; otherwise "no exploitable inconsistency". The research
  question is answered "yes" if any identity on any series passes. The owner's
  stopping rule applies to a "no" on all of them: the Kalshi research track closes
  and the BTC forward capture runs out its clock.
- **Limits, stated in advance.** Candles show no size: a 1-cent set might exist for one
  contract only. Legs are not filled simultaneously; a 2- or 3-leg set needs every
  leg at its quoted price within the same minute, and the candle close is one instant
  of that minute. Kalshi rounds fees up to the cent per order, so true fees are higher
  than f(P) and true profits lower. Minute closes miss sub-minute gaps, which are
  also the ones automated traders compete for. A pass therefore justifies only
  forward order-book capture; a fail at minute resolution is the stronger result
  because it says the books are kept consistent even without the size dimension.

## Consistency results: arithmetic identities inside Kalshi events (computed 2026-12-12, after the pre-registration)

Script: `research/kalshi/consistency_arb.py` (`fetch`, `score`, `render`).
Report: `research/kalshi/results/consistency-arb.json`.

**Download.** 1,981 batch requests (`/markets/candlesticks`, at most 100 tickers per
call) between 18:19 and 18:36 UTC under the 2-requests-per-second throttle with the
20-second quiet window at every fifth minute; every one of the 170,291 legs came back
(0 missing or failed); 842 MB cached under
`storage/app/private/research/kalshi/arb-candles/`. The sample is exactly the
pre-registered one: 5,735 Coin Race events, 166 BTC hours, 132 ETH hours.

**Verdict under the pre-registered rule: no exploitable inconsistency, on every
identity and every series. The research question ("does any mechanical, model-free
mispricing exist inside Kalshi events?") is answered no.**

### Primary decision minutes (the verdict)

Sets are checked at the same candle-close minute for every leg; a set is unevaluable
when any leg has no candle ending at that minute. A qualifying violation is a
riskless profit of at least 1 cent per set after every leg's taker fee.

| Identity | Series | Events | Minute | Evaluable events | Sets checked | Qualifying sets | Events with a qualifying set | Positive but under 1 cent | Qualifying size, cents (median / max) | Verdict (5% of events needed) |
|---|---|---|---|---|---|---|---|---|---|---|
| One-of-N (buy all YES, buy all NO) | KXCRYPTOLEAD15M | 5,735 | T-10 | 5,480 | 10,960 | 2 | 2 (0.04%) | 2 | 7.11 / 7.11 | none |
| One-of-N | KXCRYPTOLEAD15M | 5,735 | T-5 | 4,432 | 8,864 | 2 | 2 (0.05%) | 1 | 10.72 / 10.72 | none |
| Ladder, adjacent strikes | KXBTCD | 166 | T-40 | 166 | 8,260 | 0 | 0 | 0 | – | none |
| Ladder, adjacent strikes | KXBTCD | 166 | T-20 | 166 | 9,695 | 0 | 0 | 0 | – | none |
| Ladder, adjacent strikes | KXETHD | 132 | T-40 | 132 | 5,532 | 0 | 0 | 0 | – | none |
| Ladder, adjacent strikes | KXETHD | 132 | T-20 | 132 | 5,011 | 0 | 0 | 0 | – | none |
| Range = ladder difference (sets 1 and 2) | KXBTC / KXBTCD | 166 | T-40 | 166 | 8,526 | 0 | 0 | 3 | – | none |
| Range = ladder difference | KXBTC / KXBTCD | 166 | T-20 | 166 | 7,434 | 0 | 0 | 2 | – | none |
| Range = ladder difference | KXETH / KXETHD | 132 | T-40 | 132 | 5,812 | 0 | 0 | 0 | – | none |
| Range = ladder difference | KXETH / KXETHD | 132 | T-20 | 132 | 5,380 | 0 | 0 | 0 | – | none |

All four qualifying Coin Race sets are "buy every NO" sets (sum of the five YES bids
above 1 by 2–12 cents, at the quoted bids, before fees of about 1 cent); the realized
payoff of every one matched its guaranteed payoff (0 mismatches in every identity),
so the contract reading is right. No "buy every YES" set qualified at a primary
minute: the five asks never summed below 1 after fees.

### Every minute of the event (descriptive)

| Identity | Series | Events with a qualifying minute | Qualifying set-minutes (of event-minutes) | Size, cents (median / max) | Run length, minutes (median / max) | Best margin per event, cents (median / 90th / 99th / max) |
|---|---|---|---|---|---|---|
| One-of-N | KXCRYPTOLEAD15M | 26 of 5,735 | 28 (of 80,290) | 2.34 / 10.91 | 1 / 2 | -7.46 / -2.80 / -0.13 / +10.91 |
| Ladder, adjacent strikes | KXBTCD | 0 of 166 | 0 (of 9,794) | – | – | -0.27 / -0.14 / -0.14 / -0.09 |
| Ladder, adjacent strikes | KXETHD | 0 of 132 | 0 (of 7,788) | – | – | -1.07 / -0.14 / -0.14 / -0.14 |
| Range = ladder difference | KXBTC / KXBTCD | 5 of 166 | 6 (of 9,794) | 1.33 / 1.50 | 1 / 1 | -0.12 / +0.79 / +1.33 / +1.50 |
| Range = ladder difference | KXETH / KXETHD | 6 of 132 | 6 (of 7,788) | 1.64 / 1.89 | 1 / 1 | -0.14 / +0.79 / +1.66 / +1.89 |

"Best margin per event" is the largest after-fee profit of any set at any minute of
the event: how close the books ever came to an arbitrage. The hourly ladders never
came within a tenth of a cent of one in 298 hours.

**Sensitivity scans (descriptive, not part of the verdict).**

- *Carry-forward quotes.* The strict same-minute rule leaves 71% (BTC) and 87% (ETH) of adjacent
  ladder pairs and 87% (BTC) and 93% (ETH) of range triples unevaluable at the primary minutes, because deep
  strikes have no candle in a quiet minute. Re-running every identity with each leg's
  last candle at or before the minute (the way round 1 read hourly candles) makes
  every set evaluable (31,042 BTC and 39,468 ETH ladder pairs, 61,568 BTC and 78,664
  ETH range triples per minute) and finds **0** ladder violations, **0** range
  violations at a primary minute (8 and 10 set-minutes over all minutes, same sizes),
  and 2–3 Coin Race violations per primary minute. Carry-forward quotes can be stale,
  so this scan overcounts if anything; it still finds nothing new.
- *Any pair of strikes* (each strike against the best bid at any higher strike, not
  only the adjacent one): 0 violations in both ladders.
- *Range tails* (`less` against the lowest ladder strike, `greater` against the
  highest): 0 violations in the 2–4 hours where the tails had same-minute quotes.

**Thin books.** The pre-registered clustering test (share of violations whose
smallest leg open interest is below the 25th percentile of all evaluated sets) is
degenerate for the Coin Race: the 25th percentile is 0 contracts and the median
smallest open interest across an evaluated set's five legs is 0.11 contracts, so
most sets have at least one leg with essentially no open interest. The four
qualifying sets had a smallest open interest of 8–23 contracts, higher than typical,
and sat in minutes where the leader changed (one leg's bid fell by 10 cents or more and
another's rose by as much within the minute). That is the opposite of a thin-book
cluster: these are moments of fast movement in which the five legs' candle closes are
almost certainly not simultaneous. For the hourly identities there were no
qualifying violations at a primary minute, so no clustering can be measured; the
median smallest open interest of an evaluated range triple was 23 contracts (BTC)
and 0 (ETH).

**What it means.**

- Kalshi keeps the legs of an event arithmetically consistent at minute resolution.
  Across 5,735 Coin Race events and 298 hourly ladder events, one-of-N sums, ladder
  monotonicity and the range-equals-difference identity were violated by at least a
  cent after fees in 0.04–0.05% of Coin Race event-minutes checked at the decision
  times and in no ladder or range set at any decision time. The few all-minute hits
  last one minute, are worth 1–2 cents (range) or 2–11 cents (Coin Race), occur in
  books whose smallest leg often has under a contract of open interest, and
  coincide with the moments when a fast-moving event's legs are least likely to be
  quoted at the same instant.
- Together with test 3A (0 of 702 hours between the 15-minute market and the hourly
  ladder) this closes the model-free question: there is no mechanical mispricing
  inside Kalshi events that public minute data can see, and anything faster than a
  minute is the province of co-located automated traders, not this application.
- **Owner's stopping rule.** This is the ninth pre-registered test and the third
  null in a row on model-free structure. Under the owner's stated rule the Kalshi
  research track **closes**: no further historical tests are planned, and the
  KXBTC15M L10 forward paper capture simply runs out its clock to its pre-registered
  evaluation date (February 6, 2027). A null there ends the line of work; a pass
  there is the only remaining event that would reopen it.

**Cautions.** Candles show no size, so even the handful of hits may have been one
contract deep. Legs are not filled simultaneously; a 3- or 5-leg set needs every leg
at its quoted price within the same minute, and the candle close is one instant of
each leg's minute. Kalshi rounds fees up to the cent per order, so true costs are
higher than the 0.07 x P x (1 - P) used here. The hourly sample is ten December days
(listing gaps on December 3 and 10 are the cached listings' 40-page cap, not a
choice); the Coin Race sample is two months. No application code changed; no order
was placed and no credential was used; every read was a public GET under the
throttle recorded above.
