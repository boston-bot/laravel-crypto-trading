# Quant research program

Adopted December 12, 2026 at the owner's instruction. The owner is not a quant and does
not want to be asked "what is next". From this date the research lead owns the idea
queue, the sequencing, the design of each test and the interpretation of each result;
the owner reads [the scoreboard](RESEARCH-SCOREBOARD.md) and decides only at the gates
listed below. This document is the operating plan. [The edge hypothesis register](EDGE-HYPOTHESIS-REGISTER.md)
holds the standards and the entries; [the Kalshi tests](KALSHI-HISTORICAL-PRICE-TESTS.md)
and [the strategy experiments](STRATEGY-EXPERIMENTS.md) hold the earlier records.

Nothing here changes `AGENTS.md`: research reads public data, places no order, touches
no gate, credential, schedule or policy, and model text never sizes or triggers a trade.

## Roles

| Role | Who | Owns |
|---|---|---|
| Owner | Joe | The gates below, the capital, and the final word on any live step. Reads the scoreboard; is not asked to pick the next idea. |
| Research lead | Claude Fable 5.1 sessions | The idea queue and its ranking, each register entry (mechanism, data, power, thresholds, pass rule), the verdict's interpretation, the scoreboard, and this plan. |
| Implementer | Claude Opus sessions | Scripts, downloads with manifests, runs, the mechanical verdict against the fixed rule, result files, checklist evidence, commits and the push to `main`. |
| Application | This Laravel app | Scheduled captures (such as the L10 forward paper capture), persistence and, in a later authorized milestone, execution. Research scripts never write to it. |

The split follows where judgment lives. Designing a test and reading its result is quant
work and stays with the research lead. Building and running a test against a fixed
protocol is engineering and goes to the cheaper model. If an implementer session finds
the protocol ambiguous or the data different from what the design assumed, it stops and
records the question in the register entry; it does not resolve it by choosing.

## Standing authorization and gates

**Proceeds without asking** (the owner has authorized this class of work):

- Choosing, ranking and pre-registering the next hypothesis.
- Reading and downloading public data that needs no account, credential, cookie or
  payment, under a recorded throttle, into the git-ignored research storage with a
  manifest. Third-party public inputs already accepted: Kalshi public market data,
  Coinbase public candles, Open-Meteo archived forecasts, the Cleveland Fed nowcast file,
  BLS public releases. Alpaca market data through the app's existing integration.
- Writing and running research scripts under `research/`, writing results under
  `research/<topic>/results/`, appending dated results to the register and checklist.
- Committing each entry on its own branch and, once its record is complete (entry,
  results, verdict, scoreboard), merging to `main` and pushing. No force pushes.

**Waits for the owner** (a dated decision, recorded in the register or decision history):

- Any new data source that needs an account, key, cookie, payment or a declared contact
  (SEC EDGAR's User-Agent contact, for example).
- Deploying anything to the runtime: a new scheduled capture, a migration, a gate flip.
  Forward paper capture is application code and goes through the normal deployment
  evidence, as L10 did.
- Any live pilot, however small. A research pass is a reason to bring the owner a bounded
  proposal, never an authorization.
- Changing a pre-registered rule, split or evaluation date after capture has begun.
- Spending beyond the free tier of any service.

## The research cycle

Each hypothesis moves through the same six steps. One entry is in design or testing at
a time; the queue below says what follows it.

1. **Design** (research lead). Fill every field of the register entry, including the
   power estimate and the economic threshold required by the standards. Commit the
   entry on a branch named `research/eh-<nnn>-<slug>` before any download.
2. **Hand off** (research lead to implementer). A brief in the form below, in the
   session that will build it. The brief points at the register entry; it does not
   restate the rule in its own words.
3. **Build and run** (implementer). Download with manifest; script with `dev` and
   `holdout` modes where the holdout refuses to run twice; run development, write it
   down, run the holdout once; record exclusions, sample sizes and every number the
   pass rule needs.
4. **Verdict** (implementer records, research lead interprets). The implementer appends
   the mechanical result against the fixed rule. The research lead adds the "what it
   means" paragraph, the descriptive checks, and what the result does to the queue.
5. **Scoreboard** (research lead). One row per entry in plain language, the ledger
   counts updated, the queue reordered if the result changes a ranking.
6. **Merge and push** (implementer). Checklist evidence, `git diff --check`, merge to
   `main`, push. Then open the next design.

**Handoff brief template**

```
Entry: EH-<nnn> <title> — docs/mcp-trading/EDGE-HYPOTHESIS-REGISTER.md#<anchor>
Branch: research/eh-<nnn>-<slug> (pre-registration commit <sha>)
Data: <sources, URL patterns, throttle, storage directory>
Build: research/<topic>/<script>.py with dev|holdout modes; results to research/<topic>/results/
Run order: dev → write down → holdout once
Record: append results under a dated heading; checklist section; scoreboard row (draft)
Stop and record if: <the entry's named stop conditions, e.g. vintages absent>
Do not: place orders, touch gates/schedules/policy, call any LLM, change any threshold
```

**Definition of done for an entry.** Dated pre-registration commit precedes the first
download; manifest with URL, bytes and SHA-256; development and holdout result files;
the verdict stated against the pre-registered rule with no threshold changed; the
scoreboard row written; branch merged to `main` and pushed.

## How ideas are sourced and ranked

Ideas come from four places, in order of expected yield for an account this size:

1. **Data the owner already holds that others do not.** The five-minute Kalshi order-book
   capture (depth since December 8), the earnings pipeline and SEC mapping, Alpaca bars,
   the Kalshi settled-market history. An edge visible only in data most people lack is
   the kind that persists.
2. **Structural constraints on others.** Mandated flows (index changes, month-end
   rebalancing), attention limits (small-cap earnings), inventory risk others are paid
   to carry (liquidity provision in thin books).
3. **Information processed before a thin market processes it.** The CPI nowcast was this
   class and lost; the bar is high because the people in the market read the same
   releases. Future entries here need a reason the specific market is slow.
4. **Published anomalies with a persistence story.** Overnight versus intraday returns,
   turn of the month, post-earnings drift. Widely known, so capacity must be the reason
   they survive, and costs decide everything.

Each candidate is scored 1 to 3 on five dimensions and ranked by the sum, with any 1 on
mechanism or data a veto:

| Dimension | 3 | 1 |
|---|---|---|
| Mechanism | A named constraint or counterparty who must lose | "It worked before" |
| Point-in-time data | All inputs reconstructable as of decision time, already held or free | Revised-only or paid history |
| Capacity fit | Edge survives at the account's size and dies at a fund's | Needs scale we lack, or crowded at any size |
| Cost realism | Costs known and small relative to the expected edge | Edge within one spread of zero |
| Time to verdict | Historical test in days, or forward sample within a quarter | Years of forward data |

## The queue (December 13, 2026)

| Rank | Entry | Score | Why here | Blocker |
|---|---|---|---|---|
| 1 | EH-S01 held-data anomaly screen (overnight premium, turn of month, one-month reversal, 12-1 momentum, 52-week high) | 13 | Zero data cost on the EH-003 bars; each candidate has a mechanism; answers in days which, if any, standard anomalies clear the measured cost floor | None. Pre-registered December 13; implementer brief in the register. |
| 2 | Confirmation entry for the promoted EH-S01 candidate, if any | — | Inherits the screen's specification; the only thing that reads 2024–2026 | Depends on the screen |
| 3 | EH-002 liquidity provision in thin Kalshi books | 10 now, likely 13 later | The capture is the only depth history of these books anyone holds; the mechanism is paid inventory risk | Needs roughly eight more weeks of depth and a design for adverse selection; design opens in February 2027 |
| 4 | EH-004 index addition and deletion flows | 9 | Strong mechanism; forced counterparty | No free point-in-time announcement history reviewed; data review first |
| 5 | EH-006 Kalshi macro-release markets versus futures-implied probabilities (Fed decisions) | 8 | Cross-market consistency with a deep reference market | Reference data (CME) is not free historically; may be prospective only |

EH-003 (post-earnings drift) was rejected December 13: the effect is a few tenths of a
point gross after a two-day delay, below the 30–60 bp round-trip cost. EH-005 is folded
into the screen as candidates S1 and S2.

Rejected lines are not re-queued without a new mechanism: trend rules on large caps
(DAILY-002 to 004), the fixed-volatility BTC model, weather forecasts, 15-minute versus
ladder arbitrage, intra-event consistency, L10 on non-BTC series, the single-input CPI
nowcast, and post-earnings announcement-return drift in small and mid caps.

## A power check on the one open item

The L10 forward paper capture was pre-registered before power was a standard, so this is
recorded as a lesson, not a change. Round 2 found a net edge of about 1.1 cents per
contract with a per-contract standard deviation near 0.27 (favourites at 91 cents win
92% of the time). At the pre-registered 1,000 settled trades, the standard error is
roughly 0.8 to 1.2 cents after day-blocking, so the pass rule (interval above zero)
needs an observed mean of about 1.7 to 2.3 cents. If the true edge is 1.1 cents, the
chance of passing is roughly 15 to 25 percent. The live capture is also trading in about
9% of slots rather than round 2's 15%, so 1,000 trades arrive around April 2027, not
February 6. The rule stands as written: a fail ends the line, and that fail will more
likely mean "too small to see" than "absent". The owner may, before any verdict is taken
and as a dated decision, pre-register an extension of the sample; the research lead
recommends recording that choice now rather than at the evaluation date, and notes that
a 1-cent edge at a few contracts a day is not worth a live pilot even if real.

## Reporting to the owner

- **The scoreboard** is the one page to read. Each entry: what we tested, in one
  sentence; the verdict; the number that decided it; what it means for the account; what
  would reopen it. Below the table, the ledger: tests run, survivors, and how many
  survivors chance alone would produce.
- **Cadence.** The scoreboard is updated at every verdict. A short dated note at its top
  summarizes the month: what was tested, what survived, what is next and why.
- **Decisions needed** appear in their own list on the scoreboard, each with a
  recommendation and the cost of deciding late. Nothing else is put to the owner.

## Model usage

- Research lead sessions (design, verdicts, scoreboard, this plan): Claude Fable 5.1.
- Implementer sessions (scripts, runs, records, merges): Claude Opus, briefed with the
  template above. Opus does not change thresholds, add inputs, or choose between
  readings of a protocol; it records the question and stops.
- Neither model is called from any scheduled or runtime code path. This is unchanged.

## Git

One branch per entry, `research/eh-<nnn>-<slug>`, cut from `main`. The pre-registration
is its first commit. The branch merges to `main` with a merge commit when the entry's
record is complete and `git diff --check` is clean, and `main` is pushed to `origin`.
Merges of other research branches happen the same way. No history is rewritten.
