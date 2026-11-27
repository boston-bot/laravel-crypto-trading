# Bounded live market-entry pilot — November 27, 2026

The owner explicitly accepted the bounded revision for Monday, November 30,
after reviewing the inconclusive existing-data test. This is an experimental
operating choice, not a demonstrated investment edge.

## Policy and enforcement

The versioned, account-scoped live policy gains `market_entry_mode`:

- `strict_spy_200`: existing behavior and default for older policies/forms.
  Historical payloads/fingerprints remain unchanged.
- `strong_pullback_half_risk_v1`: normal behavior while SPY's filter is on.
  When off, permit only an otherwise eligible existing pullback, in its own
  established uptrend, whose 126-session return exceeds SPY's by at least ten
  percentage points. Use half the saved planned risk. Unknown regimes and
  weak-market breakouts remain blocked.

`MarketEntryPolicy` reuses the fixed paper hypothesis's pure admission math.
Live signals record the mode/version, policy ID/fingerprint, multiplier and
base/effective risk in immutable evidence. Submission independently rechecks
fresh quotes, earnings, profile/history lineage, the original live-signal
provenance and identical admission facts, then recomputes the permitted size.
An old paper signal cannot become a pilot entry. Oversized staged orders fail.

Requested normal risk remains **0.25%**, with **0.125%** for the exception.
Preserve $500 sleeve, $25 maximum buy, 10% position cap, 12 holdings, four session
claims, 2% daily-loss pause, fractional market orders, 10 bp modeled slippage,
20-second quotes and existing broker approval expectation. Every eligibility,
liquidity/spread, classification, membership, earnings, corporate-action,
trigger/chase, buying-power, reconciliation and account check remains.
Held positions retain their entry-pinned exits/stops and CRWD's selling hold.
Planned risk does not guarantee a loss cap through gaps.

Applying a new policy invalidates automatic activation's old fingerprint;
explicitly enable the new version again through the authenticated Control
Center. No manual broker preview/place request is used as a test. Rollback
selects `strict_spy_200` in a new policy and rearms that version; prior staged
intents stay fenced by their old fingerprint.

## Preserving the paper study

Additive migration `000042` creates encrypted immutable
`mcp_forward_paper_reviews`, with trial/actor foreign keys, unique revision and
request UUID, and the existing PostgreSQL append-only trigger. No backfill or
existing ledger/definition mutation. The trial keeps its frozen v4 risk/costs,
strict baseline and fixed candidate; live selection does not change its books.

An explicit local operator continuation review requires identical risk/cost
terms (only live entry-mode selection may differ), original authorization,
eligibility and watchlists. Source differences may only be the reviewed live
policy/signal integration, continuation coordinator and new review model. No
original file may disappear. Book/input adapters, admission math, parameters,
accounting, actions, costs and dependencies must remain unchanged. Full exact
replay verifies prior steps/checkpoints before appending a review. Account
serialization and UUID idempotency protect concurrent reviews.

Reviews retain the original definition/book-policy ID, accepted live policy and
source hashes, prior replay count and reason. Later steps reference the review.
They never reset balances, positions, dates, coverage or sample history, and
cannot grant execution permission. Unknown changes and December 31 fee expiry
still stop processing.

```sh
php artisan mcp:forward-paper review --account=1 --request=<uuid>
php artisan mcp:forward-paper verify --account=1
```

Review again after a live selector change/rollback if it changes the accepted
policy ID with identical frozen risk/cost terms. Broader changes need another
explicitly designed protocol amendment.

## Verification and rollout

PostgreSQL suite: **156 tests / 1,099 assertions passed**, covering actual live
signal and submission-time half-risk sizing ($0.625 budget on the synthetic
$500 sleeve), oversized proposals, earnings refresh, strict fallback/rollback,
authenticated forms, unchanged book history and immutable continuation reviews.
Real subprocess races verify review idempotency, paired updates, durable queue
delivery and execution serialization. External clients are faked.

Composer validation, Pint, diff checks and frontend build passed. Dependencies
remain locked. One earlier suite correctly refused changed source pins after a
pinned file was edited during its run; the final suite ran on unchanged files.

Owner migration pretend reviewed only the new table/constraints/immutable
trigger. Verified encrypted/offsite backup:
`mcp-trading-20261127T204548Z.dump.enc`, 1,274,260,487 bytes, SHA-256
`3aae92d458ece73b0e3ca475dda86be436397831b5b71f38f1bb683f7a0c1e0c`.
Runtime/operator activation is recorded separately after observation; these
synthetic checks do not claim a successful broker order or strategy return.

## Observed deployment; operator action pending

Deployed **`02ffe69`**, owner migration `000042` **batch 26**. Build, schema
doctor and `/ready` passed. Research continuation **review 1 / revision 1**
accepted this reviewed source integration under current live policy v4. The
original trial 1 definition and sole step were not rewritten; exact replay
passed and both books remain version 2, $500 cash, zero orders/fills. Paper,
monitoring and reconciliation workers are healthy; recent failed jobs zero.

At the final read, current live policy is still **v4 / strict**, account automatic
activation **v9 ON**, controls **v10** (buy pause false, emergency disable false)
and activation reason null. The pilot selector is deployed but **not applied**.
Refreshing the previously signed-in Chrome tab showed the localhost operator
sign-in page, so authenticated final application is pending. The owner was
asked to sign in to `/mcp/dashboard/control`; no session/credentials were copied
or bypassed. Browser financial-action rules require the owner to perform final
live activation. Decision **#523** records explicit owner approval, deployment,
unchanged live controls and the precise pending step.

After sign-in, prepare the existing live-policy form with all saved fields
unchanged and select **Experimental: strong-stock pullbacks at half risk in
weak markets**. The owner applies the policy and enables automatic trading
under that new fingerprint. Verify that only `market_entry_mode` changed; then
append another paper continuation review for the actual new policy ID and
verify original books/journal again. Do not claim Monday pilot readiness until
these policy, activation and research checks are observed.
