# Phase D: log loss and frozen calibration evaluation

December 7, 2026. **Source only, default off, not deployed.** Replay version
`cpi_fixture_vintage_replay_v2` adds deterministic decimal log-loss reporting and
a fitted, frozen synthetic histogram calibrator. Real-data calibration acceptance,
historical market economics and paper admission remain open. This extends the
[Phase D foundation](PREDICTION-MARKETS-PHASE-D.md) without changing its raw baseline
or the [unqualified official archive candidates](PREDICTION-CPI-RELEASE-ARCHIVE.md).

The subsequent [v3 robustness report](PREDICTION-ROBUSTNESS.md) freezes grouped
uncertainty and forecast stresses at registration. The v2 findings below remain
historical evidence; raw scores and the saved calibration method are unchanged.

## Delivered behavior

- `DecimalLogLoss`: natural-log binary loss in nats with versioned numerical clipping.
- `ForecastScores`: Brier/log loss, reliability bins, coverage, clipping counts and
  0.5 benchmark scores on the same cohort. Raw and calibrated comparisons retain
  the common event IDs and report calibrated coverage over the full partition.
- `HistogramCalibration`: fixed-bin fitting from the calibration split only,
  source/label provenance, explicit minimum support, frozen hash and abstention.
- `CpiVintageReplay` v2: chronological fitting before validation; raw and calibrated
  forecasts remain separate. Holdout requires the previously saved development fit.
- `PredictionReplay` / CLI: manifests freeze scoring and calibration parameters;
  a registration-only option selects a larger invented mechanics fixture.

All arithmetic uses the installed Brick Math 0.14.8 / exact-decimal facilities in
PHP. No dependency, legacy strategy/calibration code, forecast-signal bridge,
provider call, LLM, schedule, worker or frontend asset is added or changed.
Calibration output is research data and cannot enter existing paper/live ledgers.

## Log-loss definition and numerical contract

For a quoted probability `p` and quoted binary outcome `y`, the score is
`-ln(p)` for `y="1"`, or `-ln(1-p)` for `y="0"`. Invalid/nonfinite/out-of-range
probabilities, floats and unquoted/nonbinary outcomes are rejected. Null forecasts
or labels remain abstentions/unresolved observations and are not scored.

Only the numerical log-loss calculation clamps `p` to
`[0.000000000001, 0.999999999999]`. This epsilon, method version and clipping count
are reported. Raw probabilities, Brier scores, reliability bins, calibration
fitting and all decision/risk inputs are unchanged by clipping. For example, a
raw `p="0"`, `y="1"` still has Brier loss 1; its finite numerical log loss is
27.631021115928548208, explicitly counted as clipped.

The implementation uses decimal range reduction into [1/2,1], then the atanh
series with 64 terms and 48 decimal places. The series argument is at most 1/3;
the truncation remainder is below 1e-60 before decimal rounding. Per-event losses
are retained internally to 36 places, averaged with decimal arithmetic and
reported to 18 places using half-even rounding. No binary logarithm or float
accumulator is used. Independent Python `decimal.ln` reference calculations at
80-place precision verify fixed vectors, including near-boundary values.

The 0.5 benchmark has Brier 0.25 and log loss 0.693147180559945309 on each scored
event. Empty scoring cohorts have null scores and null cohort coverage. Reliability
bins with no observations retain null means/frequencies. A partition with events
but no scoreable outcomes has zero observed coverage and unknown scores.

## Chronological calibration contract

The method is deliberately fixed before evaluation:

| Setting | Frozen value |
|---|---|
| Fit partition | Calibration only |
| Fit cutoff | One second before the first validation decision |
| Probability bins | [0,.2), [.2,.4), [.4,.6), [.6,.8), [.8,1] |
| Minimum usable calibration events | 12 |
| Minimum events in an applied bin | 5 |
| Bin estimate | `(YES outcomes + 1) / (bin events + 2)` |
| Apply partitions | Validation and explicit holdout only |
| Missing/unsupported bin | Abstain; no interpolation/extrapolation |

These are versioned fixture-research choices, not validated production thresholds.
Calibration examples require an available raw forecast and a resolved target label
available at or before the fit cutoff. Their decisions must precede those labels.
Late, missing and raw-abstained examples remain excluded with their event IDs;
development retains all original forecasts, labels and source availability times.
Changing a late label, validation outcome or holdout outcome cannot change the fit.

Each artifact records its method, cutoff, source-scope fingerprint, training rows
(event IDs, decision times, raw probabilities, forecast fingerprints, label IDs and
availability), exclusion IDs, bin counts/wins/estimates and a complete payload hash.
The source scope includes only calibration-event definitions and initial releases
available by that cutoff; future releases and their values cannot leak into it.
The cutoff is a **synthetic historical scenario time**, not an assertion that the
application fitted a model then. Database creation times remain actual times.

Train/calibration partitions do not receive out-of-sample calibrated forecasts.
Validation uses the frozen fit without selecting, tuning or accepting a model.
Holdout reads that same immutable artifact from the persisted development result;
it does not fit again or learn from validation/holdout outcomes. Source/cutoff,
artifact, dataset, manifest and method mismatches reject the action. Raw baseline
features still roll forward as earlier releases become available, including earlier
holdout months when predicting later holdout months. The calibrator stays fixed.

Raw/calibrated comparisons score only events with both forecasts and a label,
and the 0.5 benchmark uses those same events. Full calibrated-partition coverage
and exclusions remain visible, preventing unsupported bins or missing labels from
being hidden by a favorable comparison cohort. Effective/independent sample size
is unknown. Fitting bins does not establish valid uncertainty intervals, adequate
independence, forecast quality or calibration acceptance; acceptance stays false.

## Fixture demonstration and actual findings

The original 24-event fixture remains unchanged. Its calibration partition has
only five usable examples, so the new calibrator is **unavailable** and calibrated
scores are null. Its raw forecasts/Brier scores remain reproducible.

`cpi-calibration-vintages.json` is an additional, entirely invented fixture: 24
warm-up months (2018–2019) and four 18-event partitions: train January 2020–June
2021, calibration July 2021–December 2022, validation January 2023–June 2024, and
holdout July 2024–December 2025. It includes delayed/missing releases and an ignored
revision. Dates, values and availability are fabricated for mechanics testing.
They are not BLS history or actual trading observations.

Dataset hash: `f50bdd84f2b51d08ee445e27e92834be4106a65c59e6cef555dee2ceeb9b079a`.
Frozen artifact hash: `102e5aa79b144c4f6e91fb686051ca449951dc923506ad0d2256989bbf275b74`.
Fit cutoff: **2023-02-09 13:29:59 UTC**. Seventeen usable calibration examples,
one abstention; the supported [.2,.4) bin has six YES outcomes and estimate
`7/19 = 0.368421052631578947`. Other bins remain unsupported.

| Partition / same cohort | Scored / total | Raw Brier | Calibrated Brier | Raw log loss | Calibrated log loss |
|---|---:|---:|---:|---:|---:|
| Validation | 16 / 18 | 0.217077810650887574 | 0.217970914127423823 | 0.626118758198763629 | 0.627968735857404839 |
| Holdout | 18 / 18 | 0.222393293885601578 | 0.223453370267774700 | 0.636899598904688125 | 0.639197829622669151 |

The calibrated variant scores slightly worse than raw on both held-out partitions.
That outcome was retained without retuning or model promotion. All values above
describe invented data, so neither apparent benchmark improvement nor degradation
establishes real forecast accuracy. There are no P&L, market-price, fee or trading
readiness conclusions. Real-world calibration acceptance and entry eligibility
remain false regardless of these scores.

## Manifests, operation and compatibility

No new gate, migration or backfill in this increment. The existing default-off
historical-replay/research gates and immutable experiment/result tables are reused.
The earlier pending `000052` remains source-only and was applied only to the guarded
test database. No operator migration, deployment or private configuration change.

New registrations record v2, log epsilon/scales/series, calibrator parameters,
fixture choice and source/method/PHP/lockfile hashes. Changing the fixture choice
under an existing UUID is rejected. Exact archive bytes remain in the manifest.
Old completed v1 results and offline review remain readable with their original
payloads; an old experiment cannot acquire a new phase with the changed method.
Register a new UUID to evaluate v2. No historical record is rewritten or rescored.

After separately reviewed deployment and deliberate fixture-only configuration:

```sh
php artisan prediction:replay register --fixture --calibration-fixture --actor=<id> --request=<uuid> --dry-run
php artisan prediction:replay register --fixture --calibration-fixture --actor=<id> --request=<uuid>
php artisan prediction:replay development --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay holdout --fixture --actor=<id> --request=<uuid>
php artisan prediction:replay show --actor=<id> --request=<uuid>
```

`--calibration-fixture` is registration-only; omitting it selects the original
small fixture. No arbitrary source, calibrator, bin count, minimum or epsilon can
be supplied. A development dry run can compute a fit but cannot open holdout until
development is persisted. Repeats preserve the original result. Closing gates
stops scoring; offline owner-scoped review remains available. Transaction restart,
fresh authorization, final gate checks, concurrency and immutable history remain
enforced. Rollback closes the replay gate and retains all records.

## Verification and remaining work

Tests cover independent logarithm vectors, boundary clipping without forecast
mutation, exact Brier/benchmark/reliability and common-cohort arithmetic, sparse
samples/bins, chronological cutoff equality, late-label exclusion, future-label
leakage, frozen-artifact/source mismatch, explicit phase/fixture selection, v1
history compatibility, cross-manifest rejection, offline review and three-worker
convergence on the same fitted artifact. HTTP is prohibited in these replay tests.
Focused PostgreSQL **399 tests / 1,900 assertions**, one SQLite-only fixture skip;
SQLite prediction/unit **393 / 1,793 pass**. Full PostgreSQL **1,343 tests / 8,751
assertions, two skips, zero failures/errors**, with the test-process-only 256 MiB
limit. No deprecations remain. Composer validation/platform, changed-file Pint and
whitespace pass. Frontend source is unchanged, so no frontend build was required.

Phase D remains partial: qualified original-release history/availability is still
missing, original contract/settlement and actual-fee evidence remain open, and
real-data calibration/independence has not been accepted. Grouped uncertainty and
prespecified stresses now have a [fixture-only v3 path](PREDICTION-ROBUSTNESS.md).
Qualified source history and actual execution economics remain the next gates. Do not
optimize on the fixture holdout or promote its calibrated probabilities into a
strategy or paper-entry signal.
