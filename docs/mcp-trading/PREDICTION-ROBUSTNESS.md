# Phase D: grouped uncertainty and prespecified stresses

December 7, 2026. **Source only, default off, not deployed.** Replay v3 freezes an
uncertainty/stress specification at registration and adds an explicit immutable
`robustness` result after development and holdout. It reuses the [saved calibration
and scores](PREDICTION-FORECAST-CALIBRATION.md), without refitting, model selection,
historical P&L or paper/live entry authorization.

## Delivered behavior

- `EventBlockUncertainty`: paired Brier/log-loss differences grouped by CPI month,
  with one- and three-month calendar-block resampling.
- `ReplayStressPlan`: four fixed forecast counterfactuals and four unavailable
  execution scenarios; no custom scenario or parameter endpoint.
- `ReplayRobustness`: baseline uncertainty, stress event/provenance records,
  coverage and same-event score deltas against frozen baseline results.
- `CpiVintageReplay::stress`: post-fit feature availability and probability biases;
  labels and calibration stay fixed.
- `PredictionReplay::robustness` / CLI: authorized, atomic, idempotent publication
  into the existing immutable experiment/result tables.

No new migration, backfill, dependency, gate, schedule, worker, frontend asset,
provider/model call, account policy, runtime setting or deployment in this increment.
The earlier pending `000052` stays separate and was applied only to the guarded
test database. All output remains synthetic research, with execution disabled.

## Uncertainty contract

Validation and holdout are analyzed separately. Related contracts are grouped by
reference month: their paired loss differences are averaged within each month,
then eligible months receive equal weight. The archive currently permits one
event per month; the helper also supports distinct related contracts. Duplicate
event IDs/repeated snapshots reject the analysis. More contracts do not establish
more release groups or independent observations.

Comparisons are raw minus 0.5 benchmark, calibrated minus raw, and calibrated minus
0.5 benchmark. Calibrated comparisons require both forecasts and a label on each
contract; raw comparisons require a raw forecast and label. Excluded groups and
within-group contract IDs are retained. Effective sample size remains unknown.

Each comparison uses 256 deterministic resamples at each of two fixed block sizes:
one month and nonoverlapping three-month calendar blocks anchored at January,
April, July and October. All eligible months within a selected block move together.
Missing months stay missing: partial-block counts are reported, and gaps are never
compressed or filled with zeros. Each draw samples the original number of eligible
blocks with replacement, then takes an equal-month mean over the drawn months.
No block crosses a validation/holdout boundary.

SHA-256 counter-based draws use the fixed seed, partition, block size and ordered
calendar block IDs. Outcomes do not seed the draws. Brier/log scores and comparisons
with the same block population use the same draws. Rejection sampling of 28-bit
integers avoids modulo bias, floats and global RNG state. Group arithmetic uses
36 decimal places and half-even rounding to 18 for output. Group scores and
resample-plan hashes support reproduction.

Bounds use nearest-rank 2.5th/97.5th percentiles: ordered values 7 and 250 of 256.
At least 12 eligible release groups and four calendar blocks are required; otherwise
bounds stay null and any descriptive point remains visible. These are fixture
mechanics safeguards, not validated statistical adequacy criteria.

The intervals are **conditional descriptive resampling intervals**. Independence,
stationarity, block length and coverage are unverified; no multiple-testing
adjustment or calibration-training uncertainty is included. Narrow or degenerate
intervals do not establish certainty. `coverage_guarantee`, `independence_verified`
and `calibration_accepted` remain false. [SciPy's primary documentation](https://docs.scipy.org/doc/scipy/reference/generated/scipy.stats.bootstrap.html)
describes general paired-index and percentile resampling. This code uses its own
prespecified calendar grouping; it does not use SciPy or assume its guarantees
apply to these fixtures.

## Fixed forecast stresses

| Scenario | Assumption |
|---|---|
| Post-fit delay | Delay feature availability by 35 days for rows originally available after the saved fit cutoff |
| Post-fit outage | Withhold those post-fit rows from forecasting |
| Positive bias | Add 0.10 to raw probability, bounded to [0,1] |
| Negative bias | Subtract 0.10 from raw probability, bounded to [0,1] |

Only validation/holdout forecasts are stressed. Pre-fit rows, saved calibration,
target labels, label evidence IDs and label availability retain their original
values. Feature-delay assumptions do not change source history. Bias is a labeled
probability counterfactual, not an accepted model. Unsupported calibrated bins
abstain; calibration is never refitted to stress or later labels.

Every scenario retains all events and all-event coverage. Baseline deltas use only
events with both scoreable baseline and stressed forecasts. Losing every forecast
therefore produces null deltas, not zero loss or improvement. No winning scenario
is selected. Uncertainty covers baseline frozen forecasts only; stress point
comparisons are not independent holdouts or significance tests.

Higher fees, wider spreads, lower depth and execution latency are explicitly
**unavailable**, with missing executable-history/fee evidence recorded separately.
No guessed fees, spreads, fills, P&L or execution timing are introduced.

## Fixture findings

Existing invented dataset:
`f50bdd84f2b51d08ee445e27e92834be4106a65c59e6cef555dee2ceeb9b079a`.
Saved calibration:
`102e5aa79b144c4f6e91fb686051ca449951dc923506ad0d2256989bbf275b74`.
The pure report, before manifest/database references are attached, hashes to
`842ebf210337ed51346cde010ba4b7153de27ded5e16f18068fa2ff0a389d7c2`.
These are mechanics results on invented values, not real forecast skill.

| Calibrated minus raw log loss | Groups | Point | One-month bounds | Three-month bounds |
|---|---:|---:|---|---|
| Validation | 16 | 0.001849977658641210 | [-0.045774275115791498, 0.050641213925404335] | [-0.008438575328189400, 0.015226502976404333] |
| Holdout | 18 | 0.002298230717981026 | [-0.033504369344664474, 0.033729540852868653] | [0.002284797807254408, 0.002311663628707645] |

Lower differences are better. Periodic fixture values make the holdout three-month
interval exceptionally narrow, whereas one-month bounds cross zero. That
sensitivity is retained without choosing a preferred block length, claiming
validated coverage/significance or changing model acceptance.

Delay/outage scenarios score only 1/18 validation and 0/18 holdout events; the
others abstain. Positive bias retains 18 raw holdout forecasts but moves all
outside calibrated-bin support, so calibrated coverage is 0/18. Negative bias
retains 18/18 calibrated forecasts. Both biases worsen raw holdout scores on their
matched cohorts: Brier deltas +0.009948717948717949 and +0.010051282051282051;
log-loss deltas +0.020730904658025946 and +0.026097558170753817 respectively.
No model promotion or trading conclusion follows.

## Journal and operation

New v3 registrations freeze the method, seed, replicates, block sizes, minimums
and complete scenario plan before either evaluation phase. Source/method/PHP/
lockfile hashes remain pinned. The report requires both saved development and
holdout results bound to the same manifest/request/dataset and calibration.
Dry-run phases do not satisfy those persistence requirements.

```sh
php artisan prediction:replay register --fixture --calibration-fixture --actor=<id> --request=<uuid>
php artisan prediction:replay development --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay holdout --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay robustness --fixture --actor=<id> --request=<uuid> --dry-run
php artisan prediction:replay robustness --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay show --actor=<id> --request=<uuid>
```

The report is a third append-only `pm_replay_results` row, `phase=robustness`, with
source-result IDs/fingerprints and actual publication time. User-row serialization,
fresh authorization, final gates and a unique experiment/phase prevent duplicate
publication. Computation/writes are local and transactional; interruption rolls
back safely. Same UUID repeats return the original report. Closed gates deny
analysis, while authorized owner-scoped offline review retains all three phases.
Older completed v1/v2 results stay readable; their unregistered methodology cannot
gain a v3 phase. Register a fresh UUID. Rollback closes the replay gate and retains
all records. No automatic scheduling or execution is added.

## Verification and next gate

Tests cover exact constant paired intervals, independent Python hashlib/Fraction
percentile references, related-contract weights, missing/partial blocks,
duplicates, sparse cohorts, partition separation, fixed biases/clipping, unchanged
labels/artifact, common-cohort deltas, source/method binding, phase order,
authorization/gate closure, dry runs, restart and three-process convergence on one
immutable report. External HTTP is prohibited in these tests.

Focused PostgreSQL **418 tests / 2,118 assertions**, one SQLite-only fixture skip;
SQLite prediction/unit **412 / 2,009 pass**. Composer validation/platform, targeted
Pint and whitespace pass. Full PostgreSQL **1,362 tests / 8,969 assertions, two
skips, zero failures/errors**, with a test-process-only 256 MiB limit. A sandboxed
socket denial was resolved by the approved dedicated-database rerun.
No frontend source changed, so no frontend build is required.

Phase D fixture uncertainty/stress mechanics are implemented. Real historical
qualification, calibrated uncertainty/independence and executable economic stress
acceptance remain open. Next gate: a permitted exact-byte original-release source
with historical-availability/correction review, followed by qualified evaluation
and actual fee/settlement evidence. The last native BLS attempt returned 403; no
new native access is claimed here. Phase E and real-market paper admission remain
unaccepted, and execution authorization stays false.

The subsequent [December 8 UTC qualification review](PHASE-D-QUALIFICATION-2026-12-08.md)
rechecks these gates with actual source responses and stored account observations.
Missing provider/source/fill evidence remains a blocker; no further fixture result
or research acceptance is substituted for it.
