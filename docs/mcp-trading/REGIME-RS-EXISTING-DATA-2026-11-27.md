# Existing-data test for Monday — November 27, 2026

The owner requested testing the strategy change on available data now, with the
goal of starting it Monday, November 30. We ran the fixed REGIME-RS-001 candidate
without searching thresholds. **The test demonstrates additional entry signals,
but does not establish an after-cost performance improvement in weak markets.**
No production rule or account policy was changed by this work.

## Current-policy portfolio replay

Reused all 17 original, hashed QUOTE-004C CRM/MSFT sessions, October 1–23,
without fetching or replacing prices. Each book started flat with virtual $500.
The deployed `ForwardPaperBook` engine supplied independent cash, holdings,
exits, partial-fill handling, exact accounting and current **live-v4** constraints:
0.25% risk, $25 maximum buy order, 10% maximum position, 12 positions, four claims
per session, 2% daily-loss pause and 10 bp adverse market slippage. These differ
from the original October paper experiment; its earlier return is not a baseline
for this comparison.

| Measurement | Baseline | Candidate |
|---|---:|---:|
| Final simulated bid-marked equity | $500.47358521983 | $500.47358521983 |
| After-modeled-cost total return | +0.09471704% | +0.09471704% |
| Observed maximum drawdown | 0.32162414% | 0.32162414% |
| Orders / executions | 2 / 2 | 2 / 2 |
| Closed trades / weak-market closed trades | 0 / 0 | 0 / 0 |
| Remaining open positions | CRM, MSFT | CRM, MSFT |
| Terminal cash | $457.75600803983 | $457.75600803983 |
| Realized net / explicit fees | $0 / $0 | $0 / $0 |
| Quote samples admitted / expected | 2,682 / 2,720 | 2,682 / 2,720 |
| Sessions meeting archival coverage checks | 14 / 17 | 14 / 17 |

SPY's market filter was **on for every session**. Consequently the candidate's
exception was never exercised; matching results verify its normal-market
behavior, not its weak-market profitability. Both positions remain open; no
terminal sale is invented. Twenty book observations had missing held marks,
which remain unknown. These 14 archival sessions do not count toward the new
prospective study's adequately observed session target.

Archive selection is a previously researched fixed two-stock universe, with
historical earnings clearance, listing/classification and fractional permission
assumed. Only previous completed daily bars enter profiles. Quote timestamps
and displayed sizes are historical SIP observations, not reconstructed original
arrival latency, full depth or queue priority. Closing control timestamps are
derived from the archived verified calendars and reuse the actual final quote
sources; they cannot create a new historical price. Current policy v4 is a
counterfactual for October, not a claim it was applied then.

## Stored live-signal counterfactual

The scoped October 26–November 27 inventory has **33,458** live evaluations.
The only 356 whose recorded reason was `market_filter_off` are from November 27.
All 356 passed source verification: immutable original evidence fingerprints,
scoped profile/input/list references, original cutoffs including microseconds,
current shared versions, original fresh quotes, membership and original
eligibility/earnings/flat-position checks. The audit uses those recorded checks;
it does not borrow today's mutable external-order gate to approve past signals.

| Candidate result on those 356 observations | Count |
|---|---:|
| Exception still blocked | 221 |
| Exception admitted, price had not crossed trigger | 79 |
| Exception admitted, price exceeded chase bound | 12 |
| Exception admitted, pullback trigger crossed | 44 |

The **44 entry observations represent five symbol-dates**, all November 27:
**ECL, MAR, SONO, STGW and LNG**. They are repeated evaluations of five potential
setups, not 44 independent trades or five guaranteed orders. Session order caps,
one claim per five-minute slot, existing positions, buying power, current
submission checks and observed liquidity would still decide which could fill.
This audit does not simulate their fills, profits or overnight outcomes. No
price lookup after a signal is used to choose the names.

## Monday recommendation and verified operating state

**Keep the candidate in the independent paper comparison on Monday.** Available
data cannot validate the intended weak-market behavior by then: the complete
quote window never exercised it, and today's relevant observations have no
closed counterfactual trades. This result supports increased possible activity,
not increased expected profit. Backtested outcomes are hypothetical; the SEC's
[performance-claims guidance](https://www.investor.gov/introduction-investing/general-resources/news-alerts/alerts-bulletins/investor-bulletins-47)
also distinguishes them from actual results.

Normal live trading need not wait for this research. Read-only runtime checks
confirmed account automation **ON v9**, controls **v10** (buy pause false,
emergency disabled false), connected broker state, current configuration and
authorization reasons null. The health summary labels automation disabled
outside regular hours; this is not the account's saved OFF state. The existing
live strategy and policy v4 remain applied, including their SPY filter.

The forward-paper worker and monitoring/reconciliation queues are healthy,
recent failed jobs zero, and trial 1 has no version/accounting block. Its two
books remain unchanged at version 2, $500 cash each, zero orders/fills. Read-only
journal replay still passes one step. The stored calendar's next regular session
is **Monday, November 30, 8:30 a.m.–3 p.m. Central**; source refreshes and Mac
uptime remain necessary. No future trading or uninterrupted availability is
claimed.

Switching the candidate into real-money execution Monday would therefore be a
separately chosen **experimental live pilot**, rather than a performance-validated
promotion. No live selector, policy amendment or activation for the candidate
has been applied. The proposed forward performance checkpoint remains unchanged;
no previously viewed interval is relabeled an untouched holdout.

## Reproduction and checks

[Machine-readable report](REGIME-RS-EXISTING-DATA-2026-11-27.json) includes the
frozen policy/parameters, source hashes, 17 input-file hashes, original signal
IDs and summary. Private artifacts retain all book events, coverage and source
rows under `storage/app/private/regime-rs-existing-2026-11-27-final/`.

```sh
php research/regime-rs-existing-data.php /path/to/runtime \
  /path/to/quote-004c-2026-10-25 /new/private/output-directory
```

The harness freezes its protocol before either comparison, refuses input/source
hash mismatches or overwriting an output directory, uses a PostgreSQL
repeatable-read **read-only** transaction, and rejects any attempted HTTP use.
Every frame invokes the shared independent accounting verifier. Repeating both
book replays produced identical states/events/coverage; no production PHP file
was changed. The existing forward cohort was neither backfilled nor reset.

Final archive dataset SHA-256:
`d5a04016b8143baadfeddf00e47e87c6211b6c5901c5b2f823c2f9c97f15c6e8`.
Harness SHA-256:
`2a62fdb74bf5b6eaf7250a038d9ea35839c7dea3c084f87db9ae47d191953e1b`.
Private detailed book replay SHA-256:
`b5f75529a17b34988337c5649953a1d7a6c66a604371b241424ca1ee7e7fcceb`.
Private live-entry audit SHA-256:
`5594ada2f0a81b8806c3745c6d5577ee1d32e873bfac43812d46b337b7082963`.

Two preliminary harness attempts remain retained: attempt 1 truncated SQL query
cutoff microseconds and consequently rejected same-second evidence; attempt 2
corrected that but failed its final no-network assertion because production has
no PHPUnit dependency. Neither is the published result. The final run preserves
microseconds and uses the HTTP recorder without PHPUnit; all 356 relevant rows
verify. No threshold, market data or strategy rule changed between attempts.

Composer validation, Pint, PHP syntax and diff checks passed. Dedicated
PostgreSQL book/coverage/REGIME-RS/trial tests: **30 tests / 155 assertions**.
No migration, frontend change, runtime deployment, brokerage request or policy
application was needed for this research-only increment.

Account-scoped encrypted Decision **#520** preserves the owner's Monday goal,
the recommendation separately from any future owner choice, exact findings,
source times and unchanged execution state. It grants no new trading permission.
