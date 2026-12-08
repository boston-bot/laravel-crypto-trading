# Provisional prospective CPI research

## Owner decision and scope

On December 7 Central / December 8 UTC, 2026, the owner chose: “no, let’s
continue with the information we have. if i get it later, we can do a retrospective.”
This amends the earlier requirement to wait for external qualification **for
observational research**. Unverified fee applicability, governing settlement terms
and historical release availability remain unknown. They do not prevent registering
this study, retaining a forward forecast or abstention, or appending a later review.

The actual choice is encrypted in connection 1's decision history: decision **4**,
request `76a219d4-d572-4d75-9837-2915fc98fced`, recorded **02:42:08 UTC** December 8.
The supplied message has no source timestamp; none was invented. Recommendation
and owner choice are separate. The note grants no execution permission.

This path uses the existing PHP current-vintage CPI baseline, exact-decimal fee
calculator and binary economics. It does not add a strategy engine or change
qualified replay, paper admission, account policy, order submission or schedules.
Phase D log loss/calibration remain available for the fixture vintage replay;
this prospective cohort has no known outcome yet and receives no invented score,
calibration fit, settlement label or realized P&L.

## Frozen records and later information

`prediction:prospective register` freezes the baseline/version, loaded-method and
lockfile fingerprint, public fee-model assumptions, balance precision assumption,
and receipt-age limits. Public fees are hypotheses, not account entitlements.
An owned bound production connection, owned encrypted decision trace, operator
role and explicit `--accept-provisional` are required. The note's prose is never
interpreted as executable policy. Current fee settings changing after registration
do not modify a study. Changed implementation requires a new registration.

`capture` references an owned immutable public CPI snapshot and optionally an owned
current-vintage BLS evidence row, checking their integrity and freezing their full
normalized source packets and source hashes. The timestamp is actual capture time;
there is no caller-supplied historical as-of option. Source receipt times may
precede registration, are retained unchanged, and never become initial-release
availability. Evidence retrieved over 300 seconds ago abstains; a quote receipt
over 60 seconds old produces no unit cost or conditional economics. A fresh receipt
still does not establish the quote's source clock or executable freshness. Missing
evidence or a closed market records an abstention. Only an open market with adequate
evidence can receive a provisional empirical probability.

Costs, when computable, are labeled hypothetical one-contract taker buys, with
separate yes/no asks and explicit assumptions. No fill, position, signal or paper
order is created. `qualification_verified`, `eligible_for_paper` and
`execution_authorized` remain false; `pnl` and `order_intent` remain null.

`retrospective` appends an encrypted review referencing the original capture UUID
and result fingerprint. It retains actual new-information recording time and an
optional nonfuture owner-supplied source time, explicitly distinguished from original
availability. It never edits the original forecast, assumptions, evidence or as-of.
A later qualified recomputation needs a separately versioned comparison; appending
a review alone does not recalculate or qualify anything.

Registration, capture and reviews reuse existing `pm_data_requests` /
`pm_data_results` and their PostgreSQL immutability triggers. UUID inputs are
immutable, scoped to the operator; repeated identical requests return the saved
record. Concurrent callers may initially see `pending_or_interrupted`; they must
review that UUID, never blindly replay an interrupted computation. A new explicit
UUID records a new actual-time observation. Dry runs create no records. Offline
`show` remains authorized after research gates close or a connection disconnects.
CLI summaries omit private review prose and full source packets.

## Manual operation

The new `PREDICTION_MARKETS_PROSPECTIVE_RESEARCH_ENABLED` defaults false. Manual
writes also require the existing main and observation gates. No scheduler was
added. Example placeholders below must be replaced with owned record IDs and fresh
UUIDs; do not enable paper or execution flags.

```sh
php artisan prediction:prospective register --actor=ACTOR --request=STUDY_UUID --connection=CONNECTION --decision=DECISION --accept-provisional --dry-run
php artisan prediction:prospective register --actor=ACTOR --request=STUDY_UUID --connection=CONNECTION --decision=DECISION --accept-provisional
php artisan prediction:prospective capture --actor=ACTOR --request=CAPTURE_UUID --study=STUDY_UUID --snapshot=SNAPSHOT --evidence=EVIDENCE
php artisan prediction:prospective show --actor=ACTOR --request=CAPTURE_UUID
php artisan prediction:prospective retrospective --actor=ACTOR --request=REVIEW_UUID --original=CAPTURE_UUID --note='New clarification and implications'
```

Omit `--evidence` to retain a missing-evidence abstention. `--source-at`, if used on
a retrospective, accepts a whole-second UTC timestamp, e.g. `2026-12-07T18:00:00Z`.
Provide sensitive review text through a private operator session; shell command
history may retain CLI arguments. Inapplicable options are refused.

## First native observation

A bounded one-shot process loaded the two new research helpers into the existing
runtime, enabling research gates **in that process only**. It used the existing
production account binding solely for ownership and the existing public GET
adapters; it made no authenticated broker request. No deployment, migration,
scheduler, environment file, persistent flag or account-policy change occurred.
The earlier additive replay migration `000052` remains undeployed; this path needs
no new migration.

| Record | Actual retained result |
|---|---|
| Registration | `079fe808-448d-4ddb-9c89-2ad38e16b7a9`, **2026-12-08 02:57:36.804998 UTC** |
| Registration SHA-256 | `d13dc3ec584d4a26dc5aa55dc1f32e65c96d2fd1250da5c1394e7e5f46fbdeca` |
| Capture | `89d20181-0c81-41c9-90af-521bce00c4ab`, **02:57:37.957373 UTC** |
| Capture SHA-256 | `4977e22a29ea9a074b0f76a6ea7a0b7272bf245fbb3716261d8fc09ef047fd76` |
| Prespecified selection | Earliest closing owned open CPI market, then ticker alphabetically: `KXCPI-26NOV-T-0.1`, snapshot **19** |
| Market refresh | Adapter rejected the read; no partial market revision was published. Existing snapshot retained at **December 7, 14:19:23.741229 UTC** |
| Market source SHA-256 | `54546ee44bb702eb6065c372a328206da9f08a02a42cd5b1a57fbaa5db2de9cb` |
| BLS current series | Completed, evidence **1**, retrieved **December 8, 02:57:37.919666 UTC** |
| BLS source SHA-256 | `c5277f2bff3adfcddd32ede819cbaff50c2daa93f69fd0a8ccf77d85ba10e0d9` |
| Baseline | Training cutoff **2026-10**, **22** monthly-change samples; uncalibrated empirical `p_yes = 0.916666666666666667` under the stored public rule interpretation |
| Economics | Both sides' assumed fee and conditional economics **null** because the quote receipt is stale |
| Qualification/outcomes | Qualification, paper admission and execution false; no outcomes or P&L asserted |

Read-only readback verified the capture fingerprint and all four persistent gates
(main, observations, paper, prospective) false. The probability is an observational
baseline under unresolved rules, not a trading recommendation. The market-refresh
failure's underlying provider cause was not established; no success is claimed.

## Verification and next work

Fourteen focused feature tests pass on SQLite (**59 assertions**): unqualified
capture, frozen fee policy, source retention, stale/missing evidence, stale quotes,
closed markets, no-order invariants, UUID identity, encrypted append-only reviews,
dry runs, scope, closed gates, interrupted claims and invalid CLI options.
A separate dedicated PostgreSQL test passes (**31 assertions**): three concurrent
callers for each registration/capture/review, one durable result per stage,
PostgreSQL update/delete refusal. Test clients reject unexpected network requests.
Full guarded PostgreSQL suite passes: **1,377 tests / 9,059 assertions, two skips,
no failures**, 2m55s, 131 MiB memory with a 256 MiB limit. Composer validation,
focused Pint and diff checks pass. The earlier console failure is clear. No
frontend changes or build needed. No new migration for this path.

Next work is further actual-time cohort observations and, once new evidence or
outcomes arrive, explicitly appended reviews and separately versioned scoring or
comparison. Keep external qualification open without making it a prerequisite for
this observational cohort. Do not backdate new evidence or overwrite these results.
