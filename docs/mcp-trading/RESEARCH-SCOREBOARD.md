# Research scoreboard

The one page for the owner. Updated at every verdict by the research lead under
[the quant research program](QUANT-RESEARCH-PROGRAM.md). Plain language; the numbers
behind each row are linked.

## December 13, 2026

Eleven pre-registered tests are complete. One survived (L10), and it is small, uneven
and now in forward paper capture. Everything else lost to the market price, found no
mispricing, or (EH-003, December 13) showed a real but tiny effect that costs more to
trade than it pays. The first equity cycle under the program ran end to end in a day:
design, a stop on bad data, dated answers, development, one holdout, verdict. Next: a
five-candidate screen of published anomalies on the equity bars already downloaded, at no
data cost, to find anything that clears the cost floor EH-003 measured. Two decisions wait for the owner (below).

## What we have tested

| # | Test | What we asked | Verdict | The number that decided it | What it means for the account | Would reopen if |
|---|---|---|---|---|---|---|
| 1 | CPI price vs base rate | Does a trailing base rate forecast monthly CPI strikes better than Kalshi's price? | Market wins | Market log loss far below base rate; base rate no better than a coin flip (47 months) | The CPI book is not naive | Never; superseded by #10 |
| 2 | BTC 15-min fixed-volatility model | Does a simple volatility model price BTC up/down markets better than Kalshi? | Market wins; rule lost money | Pre-registered rule negative after fees (8,536 markets) | Public spot data is already in the price | A model with inputs the market lacks |
| 3 | L10 long-shot rule (BTC) | Do 85–99 cent favourites ten minutes before close win more often than priced? | Narrow pass, candidate only | +1.1 cents net per contract, interval +0.3 to +1.9, three of ten months negative (3,908 trades) | Worth cents per contract in thin books; fill size unknown | Forward paper verdict (see open items) |
| 4 | BTC 15-min vs hourly ladder | Can the two series that settle on the same number be traded against each other? | No mispricing | 0 of 702 hours with a 1-cent arbitrage | Kalshi keeps them consistent | Sub-minute data, which we cannot act on |
| 5 | Weather forecasts vs daily high markets, 24 h | Do archived GFS/ECMWF forecasts beat the temperature markets? | Market wins | Model log loss above market across seven cities (29,398 markets) | Casual-looking books are still informed | A forecast source the market demonstrably ignores |
| 6 | Weather forecasts, second decision time | Same, closer to settlement | Market wins | Same direction at the later horizon | Same | Same |
| 7 | L10 on seven other 15-min series | Does the long-shot effect generalize beyond BTC? | 0 of 7 pass | Pooled net +0.02 cents, interval −0.28 to +0.31 (32,661 trades) | The BTC result is BTC-specific or noise | Nothing; this bounds L10's scope |
| 8 | Intra-event consistency (Coin Race, ladders, ranges) | Do the legs of one event ever violate arithmetic by more than fees? | No mispricing | 0 ladder or range violations at decision minutes; 4 of 19,824 Coin Race sets, one minute each | No model-free money inside events at minute resolution | Sub-minute data |
| 9 | Model-free structure overall | Closing question for #4 and #8 | Track closed | Nine tests, three nulls in a row on structure | Stop looking for free money; look for information or inventory edges | A new structural mechanism |
| 10 | EH-001 CPI nowcast vs Kalshi CPI price | Does the Cleveland Fed's daily nowcast know something the price does not, one hour before release? | Market wins, both periods | 1 h holdout log loss: market 0.282, model 0.394, blend 0.325; intervals on the market's side | The CPI price already contains the public nowcast and more | A nowcast input with a reason this market ignores it |
| 11 | EH-003 post-earnings drift, small and mid caps | After a smaller company's earnings 8-K, does buying the biggest positive reactions (and shorting the biggest negative ones) for 60 trading days beat the average investable stock after costs? | Fail on both rules, both periods | Long minus short −0.55 points per event in development and +0.32 in the holdout against a +1.0 bar; long leg alone −0.06 and +0.23 against +0.5. Gross drift +0.35 and +0.65: real but smaller than the 30–60 bp round trip | The drift exists faintly and the account cannot harvest it; 2022 reversed, 2024 drifted, so it is a regime variable, not a premium. Cost floor for single-stock ideas here: about a point of gross edge per holding period | A long-only design with monthly rather than per-event turnover showing ≥ 1 point gross; or a universe where the round trip is under 10 bp |

Equities, separately: the deterministic breakout/pullback rules (DAILY-002 to 004)
earned a small fraction of SPY buy-and-hold over three years. The live equity track
continues as proof that execution works, not as a source of return.
[Details](STRATEGY-EXPERIMENTS.md).

## The ledger

| | |
|---|---|
| Pre-registered tests (10 prediction markets, 1 equities) | 11 |
| Survivors | 1 (L10, forward paper) |
| Survivors chance alone would produce at a 5% false-positive rate | about 0.55 |
| Tests whose sample could detect the edge they looked for | Not assessed before December 12; EH-003 assessed and labelled underpowered (detectable 2.7–2.9 points against a 1.0 bar), though its point estimates failed the bar outright |
| Screens (exploratory, no verdict) | EH-S01 registered December 13 |

Reading this honestly: one survivor from ten tries is what luck produces. L10 is treated
as unproven until the forward capture speaks, and the forward capture is itself
underpowered for a 1-cent edge (see open items).

## Open items

| Item | Status | Verdict date |
|---|---|---|
| L10 forward paper capture (KXBTC15M) | Capturing since December 8; about 9% of slots trade | Later of 60 days and 1,000 settled trades; at the current rate, around April 2027 |
| EH-S01 held-data anomaly screen | Pre-registered December 13; five candidates (overnight premium, turn of month, one-month reversal, 12-1 momentum, 52-week high) on development bars only | Days; promotes at most one candidate to a confirmation entry, which alone touches 2024–2026 |

## Decisions for the owner

1. **L10 sample size.** The pre-registered 1,000-trade sample has roughly a one-in-five
   chance of passing if the edge is real at 1 cent. Recommendation: record now, as a
   dated decision before any verdict, whether to extend the sample to about 4,000 trades
   (roughly a year) or let the rule stand and accept that a fail will mean "too small to
   see". The research lead's view: let it stand. A 1-cent edge at a few contracts a day
   would not justify a live pilot even if confirmed, so the extension buys knowledge, not
   money. Deciding late costs nothing but looks like moving the goalposts.
2. ~~SEC EDGAR contact.~~ Resolved: the owner set `SEC_EDGAR_USER_AGENT` on December 13
   and EH-003 ran. No open decision here.

## What would change our minds

- A pass in the L10 forward capture at 10-contract depth: reopens the BTC line for a
  bounded pilot proposal.
- Evidence from the order-book capture that resting orders in thin Kalshi books fill
  without adverse selection: opens EH-002.
- A candidate in EH-S01 clearing both the cost floor and the best-of-five bar on
  development data, then its confirmation entry passing on 2024–2026: the first equity
  edge with a mechanism, and the first candidate for the live equity track to carry
  something other than an execution proof.
