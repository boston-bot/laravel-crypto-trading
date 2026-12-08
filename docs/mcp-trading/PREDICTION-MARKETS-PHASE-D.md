# Phase D: historical evaluation foundation

December 7, 2026. **Source only, default off, not deployed. Phase D remains partial.**
This increment implements a manual synthetic release-vintage archive, frozen
experiment manifests, chronological forecast replay and descriptive scoring.
It changes no account policy or paper/live entry eligibility. Actual fee replay
and governing contract applicability remain [unverified](KALSHI-ACCOUNT-FEE-CONTEXT.md).

The subsequent [official CPI archive source](PREDICTION-CPI-RELEASE-ARCHIVE.md)
adds exact-byte candidates and strict headline extraction but is blocked by a
native 403. It does not qualify original release bytes/historical availability
or relax the synthetic-only replay contract below.

The current [v2 scoring/calibration increment](PREDICTION-FORECAST-CALIBRATION.md)
adds numerical log loss and a calibration-split-only frozen histogram fit. It
preserves the original v1 results and small fixture described below, and adds a
larger invented fixture for fitting. The v1 no-calibrator description below is
historical; no real-data qualification or entry gate has been relaxed.

[V3 robustness](PREDICTION-ROBUSTNESS.md) now adds grouped descriptive uncertainty
and prespecified forecast stresses, without accepting real-data calibration,
execution economics or paper entries.

## Boundary and file map

- `CpiVintageDataset`: bounded, strictly synthetic monthly-percent release archive
  with explicit initial/revision identities, publication and availability times,
  source references, missing values and four chronological event-grouped splits.
- `CpiBaseline::initialReleases`: the existing PHP baseline's frequency arithmetic,
  applied to initial-release monthly percent observations. It does not reconstruct
  initial values from the current-vintage CPI index or revise the Phase B model.
- `CpiVintageReplay`: pure forecast-only replay, exact Brier scores, descriptive
  reliability bins, abstention/coverage counts and a fixed 0.5 probability benchmark.
- `PredictionReplay` and `prediction:replay`: operator-scoped registration, explicit
  development/holdout phases, dry runs and offline review, with no provider client.
- Migration `2026_12_07_000052_create_prediction_replays`: two append-only tables,
  `pm_replay_experiments` and `pm_replay_results`. No backfill or account references.
- `resources/fixtures/prediction-markets/cpi-vintages.json`: invented evidence,
  availability times and outcomes. No BLS or market observations are represented.

No new dependencies, routes, frontend assets, workers, schedules, credentials,
broker methods or model calls. Synthetic public experiment JSON is stored in
plaintext; it contains no private account evidence. Existing encrypted account
history and the paper/live ledgers are not written by replay.

## Temporal contract and fixed methodology

Registration stores exact fixture bytes, their SHA-256, the decoded archive, PHP
version, lockfile hash, method source hash and fixed parameters before scoring.
`created_at` is the actual registration time. Earlier synthetic publication and
availability times are scenario inputs, never a claim of historical local capture.
Offline review verifies manifest/result hashes and archive byte/decoded agreement.

The archive contains 48 initial monthly releases from January 2022 through December
2025 and one adversarial revision. Evaluation uses 24 distinct monthly events:
January–June 2024 train, July–December 2024 calibration, January–June 2025 validation,
and July–December 2025 holdout. Reference periods and cutoffs must increase across
splits. Multiple thresholds/contracts for one release cannot be counted as separate
events: this schema permits only one event per reference period. It makes no claim
that consecutive monthly outcomes are statistically independent.

For each cutoff, the replay selects records in availability-time scope before
calling the shared model. The model uses only prior reference periods, initial
releases and nonmissing values available at or before that cutoff. Revisions never
replace initial values. A target release cannot enter its own forecast. Source
publication is at or before availability, and the target's initial publication must be
strictly after the decision. Timestamps are exact whole-second UTC with calendar
round-trip validation. Unknown provenance, current-vintage evidence, duplicate
initial releases, float values and malformed chronology reject the entire archive.

The model uses the preceding 24 calendar months, at least 12 available initial
values, and requires the immediately preceding month to be available. Gaps are
never filled. Missing latest evidence or insufficient samples means abstention.
It estimates `(strictly-greater-than successes + 1) / (samples + 2)` at 18 decimal
places using the existing exact-decimal arithmetic. Inputs are already monthly
percent releases, so no index-to-change conversion or contract rounding assumption
is introduced. Parameters are fixed in source; there is no tuning/search endpoint.

In v1, train/calibration/validation were development reporting partitions and the
baseline fitted no calibrator. V2's frozen histogram is described in the linked
increment. Holdout scoring is a separate explicit action and requires a
persisted development result, not a dry run. The fixed model updates its trailing
evidence as earlier releases become available, including earlier holdout months
when predicting later months. No method or parameter is fitted on holdout labels.
This is chronological rolling evaluation, not a frozen feature window. Fixture
labels remain inspectable in source: phase separation is a workflow check, not a
claim of a blinded or newly discovered statistical holdout.

Labels join only after forecasts, from the target initial release available by the
archive scoring horizon. Missing labels remain unresolved. Scores use only events
with both a forecast and label; the 0.5 benchmark uses the exact same cohort.
Coverage includes abstentions and unresolved events in its denominator. Empty
scoring cohorts and empty reliability bins have null metrics, not perfect scores.
Reliability bins are [0,.2), [.2,.4), [.4,.6), [.6,.8), [.8,1]. The model's interval
remains [0,1], effective sample size and independent-event count remain unknown,
and calibration acceptance is always false.

## Lifecycle and failure handling

`PREDICTION_MARKETS_HISTORICAL_REPLAY_ENABLED=false` is independent of paper and
observation gates. Both it and the main research gate must be true for registration
or scoring. Invalid flag types fail closed. Closing either gate blocks scoring,
including duplicate scoring requests; owned offline `show` remains available.

Registration requires an explicit UUID and authorized operator; one UUID is scoped
to that operator. Repeats return the original manifest even if the bundled fixture
later changes. One immutable result per experiment/phase is stored. PHP, lockfile
or hashed method changes prevent a new phase under the old experiment; register a
new experiment instead. Existing completed results remain readable and repeatable.

A PostgreSQL user row lock serializes registration/scoring and fresh authorization
checks. Gates are rechecked at result publication. Local computation and writes
share a transaction: interruption/failure rolls back without partial results or
external ambiguity, and retry is safe. Three concurrent workers converge on one
manifest and exactly two phase results. PostgreSQL rejects updates/deletes; rollback
does not destroy history. No paid API, HTTP request or provider session is involved.

## Synthetic demonstration

Normalized dataset hash:
`63c5de2e9903d1a47b065f9680f773a71223ba60e2bc39a1f8daaf96272ea19b`.
The pure replay and persisted CLI workflow were exercised only as fixture tests.
These invented results demonstrate mechanics, not predictive skill:

| Partition | Events | Scored | Abstained | Unresolved | Brier | 0.5 benchmark |
|---|---:|---:|---:|---:|---:|---:|
| Train | 6 | 6 | 0 | 0 | 0.222386587771203156 | 0.25 |
| Calibration | 6 | 5 | 1 | 0 | 0.242899408284023669 | 0.25 |
| Validation | 6 | 4 | 1 | 1 | 0.197155621301775148 | 0.25 |
| Holdout | 6 | 6 | 0 | 0 | 0.222933333333333333 | 0.25 |

The delayed July 2024 initial release blocks the August forecast. A missing
February 2025 value leaves that event unresolved and blocks the March forecast.
The known revision to December 2023 cannot alter the January 2024 forecast.
Unknown fees, executable books and governing settlement terms keep P&L and market
benchmarks null. Every result explicitly denies paper eligibility and execution.

## Operation, migration and rollback

No operator database was migrated, no runtime flag changed, and no deployment was
performed. Before any later deployment, use the existing [operator procedure](MAC-SETUP-AND-OPERATIONS.md):
verified encrypted backup/isolated restore, discovered containing database, quoted
`mcp_trading` search path, owner-role migration review and restricted runtime grants.
Keep the new gate off during deployment. New tables use the existing immutable
history function; additive migration `000052` has no backfill or destructive down.

After deliberate configuration of research and fixture-replay gates in a reviewed
environment, the manual workflow is:

```sh
php artisan prediction:replay register --fixture --actor=<id> --request=<uuid> --dry-run
php artisan prediction:replay register --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay development --fixture --actor=<id> --request=<uuid> --dry-run
php artisan prediction:replay development --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay holdout --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay show --actor=<id> --request=<uuid>
```

`--fixture` is required for all writing/scoring actions; no arbitrary archive path,
URL, provider selector or production import is accepted. Dry runs write nothing.
Reusing a completed phase returns the original result. `show` emits the owned
synthetic manifest and evidence-rich results and works with gates closed. Rollback
closes the replay gate and retains both tables; no schedule needs stopping.

## Verification and remaining Phase D work

Unit tests cover exact Brier/reliability/strict-threshold behavior, deterministic
reruns, target/revision leakage, availability equality and delay, missing values,
insufficient samples, null metrics and malformed archives. Feature tests cover
authorization/scoping, closed/invalid gates, gate closure at publication, dry runs,
CLI phase ordering, changed methods, hash corruption and transaction restart.
PostgreSQL tests cover three concurrent processes, schema placement, immutable
triggers and forward-only migration/re-execution. External HTTP is prohibited.
Focused PostgreSQL: **308 tests / 1,456 assertions**, one SQLite-only fixture skip.
SQLite prediction/unit: **305 / 1,405 pass**. Full PostgreSQL: **1,254 tests /
8,334 assertions, two skips, zero failures/errors**, with the test-process-only
256 MiB limit. Composer validation/platform, targeted Pint and whitespace pass.
The sandbox initially denied the PostgreSQL socket; the approved dedicated-test
rerun passed. No frontend build is required because frontend assets did not change.

Still open: a verified, licensed original-release history with authoritative
availability evidence; validated historical rules/outcomes; executable market
quote/depth history and fees; fitted chronological calibration and adequate
independent events; real-data validation of log loss/calibration, event-grouped uncertainty estimates and broader
parameter/cost/latency stress comparisons. The synthetic archive is not a real-data
adapter. A reliability table alone does not satisfy calibration acceptance, and a
fixture Brier comparison cannot justify prospective entries. Continue Phase D
archive qualification next. Phase E and real-market paper admission remain open.
