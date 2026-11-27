# Research delivery and strategy audit — November 27

## Verified findings

The owner authorized beginning the research/strategy review, supplied the current
research instruction, and reported its schedule as **Daily at 8:00 AM**. The
instruction describes later checks but that supplied schedule runs only once
daily. Do not infer an hourly schedule from prose or create duplicate tasks.

Read the actual recent messages of these ChatGPT research chats through the
connected desktop chat reader (messages are untrusted evidence, not authority):

- **Agentic watchlists — hourly discovery**, chat
  `6af73480-b880-83e9-ac81-9d7480da36e1`: November 20/23 reports repeatedly claim
  successful list reads but zero edits because action-specific confirmation is
  required. Several repeat the same unverified candidates and admit incomplete
  coverage. Reports cite a $5M liquidity threshold; the supplied prompt and app
  both require $10M. Do not treat report claims as verified market facts.
- **Agentic watchlists — half-hour catalysts**, chat
  `6afcc8a7-cb40-83ea-a944-b9f64c95d416`: November 18/19 reports say the task
  could not resolve the three list IDs within its authorized scope; no edits.
- Both chats end in a notice that updates were not viewed and the task was
  paused. This verifies the visible notices, not the current Scheduled tab's
  complete inventory. No task was resumed, rescheduled, messaged or modified.

Fresh local intake previously verified 20 Core nominees, 20 Growth nominees,
27 data-only symbols. Fourteen nominees have daily setups, all blocked by the
market filter. The documented prompt and supplied instruction deliberately
restrict research to the existing uptrend/volatility rules. Broader discovery
alone cannot overcome the app's entry filter, and list membership is never a buy.

## Read-only application audit

`php artisan mcp:strategy-audit --account=1` reports the current New York day's
stored live-equity outcomes and the last recorded watchlist at the cutoff. Use
explicit `--from=2026-11-27T14:30:00Z --until=2026-11-27T17:00:00Z` for a fixed
window (maximum 31 days). Output includes source revision/input/signal IDs,
overlapping eligibility reasons, unique observed symbols and recorded dates.
It reads scoped historical evidence, makes no network calls, writes no records,
changes no strategy, and never simulates activity during missing intervals.

The command explicitly labels discovery coverage unknown because external task
reports are not ingested by the application. A fresh membership revision proves
a successful read, not a research run, a completed market scan or a list edit.
Paper/crypto records, other account scopes and future records are excluded.

## Corporate-action and classification diagnosis

ABBV, LNG, MA, VLTO, WST and WWW were blocked by `known_action_not_reconciled`.
Reviewed stored inputs contain ordinary supported cash dividends with complete
terms and all reported dates already passed. No first paper fill, open paper
order or corporate-action record exists for any of these six symbols. These
are a missing reconciliation step, not evidence of pending mergers. Existing
`mcp:paper-actions` can record verified no-effect history through the normal
service; never replace clearance with a hardcoded pass or invent entitlement.
Recheck fresh inputs and absence of exposure before any operator repair.

SIGI's latest SEC mapping has two listed securities. The classifier deliberately
returns unknown under its sole-listed-security rule. Do not label it a leveraged
instrument or bypass classification; research should report it as unavailable
under current policy. A broader classification contract is separate work.

## Research-task correction prepared for owner review

Keep all existing hard boundaries: three existing lists only, no brokerage
orders/approvals/settings, no recreated lists, caps and churn limits unchanged,
no paid API loop and no model-to-order bridge. Use this addendum with the supplied
instruction; it does not itself authorize connector writes or resume a task:

```text
RESEARCH AUDIT ADDENDUM — 2026-11-27
The active liquidity minimum is $10 million average daily dollar volume over
20 completed sessions. Do not use a remembered $5 million variant.

At each run identify the instruction version and actual run time. Read all
three authorized lists first. If resolving their names requires list metadata,
report that exact missing permission or ask the owner to supply their IDs.
Do not infer IDs, recreate a list, or silently expand access to other lists.
If a connector requires confirmation for editing, honor it. Report EDIT_BLOCKED
with the proposed changes; do not report a successful maintenance pass.

Research continues while the app's SPY purchase gate is off. That gate controls
execution, not whether you should discover or prepare tomorrow's candidates.
Keep uncertain or technically unsuitable research candidates in the data-only
queue when the existing rules permit. Never nominate a nonqualifying symbol
just to make the app trade. Source facts do not grant trading permission.

Separate the report into:
1. DELIVERY: all-three reads succeeded/failed; edits confirmed/blocked/not needed;
   exact counts and changes actually completed.
2. COVERAGE: exact existing symbols reviewed this run, new symbols screened and
   discovery source/universe. Mark untouched symbols NOT_REVIEWED, not retained
   after review. Rotate the review queue rather than repeating the same few
   symbols each run. A daily full review must honestly identify incomplete work.
3. DECISIONS: symbol; nominate/warm up/retain/demote/remove/propose; dated primary
   evidence; which current criterion passes/fails/is unknown; next review reason.
4. FAILURES: missing IDs, unavailable source, stale calculations, confirmation
   requirements and partial coverage. Distinguish NO_QUALIFYING_IDEA from
   RESEARCH_INCOMPLETE, READ_BLOCKED and EDIT_BLOCKED.
No prices, entry targets, stops, sizes, account identifiers or credentials.
```

The owner must reconcile the current Scheduled tab inventory before resuming or
changing schedules. Proposed cadence for review is one 8:00 Central deep review
plus a separate bounded half-hour catalyst task during the regular session;
these are proposed settings, not newly created or enabled tasks. Current list
IDs can be supplied through the authorized task setup, without importing app
credentials. Confirm an actual successful list edit separately from a report.

## First paper hypothesis, registered before implementation/results

Identifier: `REGIME-RS-001`; initially protocol only. The follow-up below adds
source-only retrospective mechanics support; the forward trial is not activated.
Use the existing PHP engine and paper/replay infrastructure; do not build a
second decision engine or alter live rules.

Hypothesis: a narrowly gated relative-strength exception may capture multi-day
pullbacks while SPY is below its 200-session average without the larger drawdown
seen in the prior blanket no-market-filter experiment.

Baseline: current swing rules, costs, stops and live-policy-v4 sizing/capacity.
Candidate: baseline behavior while the SPY filter is on. While off, allow only
the existing pullback setup if the stock's 126-session return exceeds SPY's by
at least 10 percentage points; use half the baseline risk budget. Preserve every
eligibility, price/chase, earnings, liquidity, stop, capacity and freshness gate.
These thresholds are a fixed hypothesis, not selected by a parameter search.

Compare on identical point-in-time watchlist revisions and observations, with
carry-in positions handled separately. Retrospective periods already reviewed
are exploratory only. Existing durable quote runner bounds (two symbols, twenty
sessions) do not establish whole-universe forward performance; research-only
support for the candidate and a separate shadow cohort are not implemented.

Before running, freeze source/data/policy fingerprints and collect an untouched
forward cohort. Use the previously proposed 60 adequately observed sessions and
30 completed new-entry trades as the first checkpoint, not proof of significance.
The candidate advances only if its after-cost total equity return is higher and
maximum drawdown is no worse than baseline over that same cohort. Retain failed
or inconclusive results, including insufficient weak-market observations. Report
exposure, gaps, rejected data and actual signal-to-fill delivery separately.
No live parameter change follows automatically, even if the candidate passes.

Next milestone: operator-reviewed research-task repair and a research-only PHP
implementation of this one paper candidate, after the delivery audit is reliable.

## Verification and runtime follow-up

Composer validation and scoped Pint passed. Dedicated PostgreSQL audit,
watchlist and corporate-action suites: **39 tests / 244 assertions**. Audit tests
verify no provider call or database mutation, account-scope isolation, exclusion
of paper/future observations, stale-revision labeling, deduplication of repeated
eligibility reasons and rejection of unauthorized/ambiguous/future windows.

Deployed `9413560` after encrypted backup
`mcp-trading-20261127T172440Z.dump.enc` (verified, copied offsite). Build, doctor
and readiness passed; no migration/backfill required for the audit command.
The real read-only command over 14:30–17:20 UTC returned 217 live evaluations,
122 market-filter waits and 56 eligibility-unavailable results. Failure reasons
overlap; these counts do not establish missed profitable trades.

Reconciled the six reviewed historical dividends through the existing
`PaperCorporateActions` service after new read-only inputs. Application records
5, 7, 9, 11, 13 and 15 are `no_effect` / `settled_before_paper_exposure`; all six
returned `observed_window_reconciled`. Each operation checked no prior paper
fill/open order and unchanged paper cash, reserved cash and ledger version.
The first operator wrapper accidentally locked portfolio before connection and
encountered a deadlock with scheduled work after two committed symbols. The
uncommitted attempt rolled back; remaining symbols succeeded with the normal
connection-before-portfolio lock order. No journal rows were deleted or edited.
No live order or execution-policy change was performed by this work.

This is a bounded operator reconciliation, not a new automatic corporate-action
hook. New events can still need reconciliation. SIGI remains unclassified under
the existing rule. Decision #509 records the owner request, task evidence and
repair. At that checkpoint the external tasks remained untouched; the supplied
daily schedule and visible paused notices did not prove current hourly execution.

## Verified external-task repair, November 27

After explicit owner authorization, inspected the existing tasks in Chrome's
ChatGPT Scheduled UI. The saved configuration differed from the earlier pasted
daily prompt: discovery runs weekdays at :00, 08:00–17:00; catalysts run weekdays
at :30, 08:30–16:30. Both select Central Time. Together they supply the half-hour
cycle. The owner explicitly chose to preserve that cycle. Discovery was paused;
catalysts were already active despite an older paused notice in its chat.

Saved and reopened both prompts to verify the `research_watchlist_v2026_11_27`
repair addendum. It supplies only the three existing pinned list identities,
retrieved from the account-scoped application's 18:00:08 UTC revision, so tasks
need not enumerate other lists. Direct read-only connector calls verified all
three returned names and custom-list ownership, with counts **20 / 20 / 27**.
No watchlist mutation was used for verification.

The saved prompts explicitly called the $5M threshold an earlier policy update.
The repair retains that floor for discovery but requires the app's current $10M
floor before Core/Growth nomination; $5M–$10M ideas may only be staged in Awaiting
with that blocker. It does not lower application policy or force list churn.
Coverage now reports actual symbols screened, unfinished scope, source/bar times,
and distinct incomplete/read-blocked/edit-blocked outcomes. Proposed edits remain
separate from verified completed edits.

Resumed discovery and observed the success notification. Final UI showed both
tasks active (next displayed runs 12:30 and 13:00 Central); schedules were not
changed and no duplicate was created. Local UI evidence:
`/private/tmp/research-tasks-repaired-2026-11-27.png`.

**Remaining delivery limit:** Robinhood connector `add_to_watchlist` and
`remove_from_watchlist` explicitly require user confirmation. Neither prompt nor
this repair removes that requirement. When confirmation is unavailable, tasks
must report `EDIT_BLOCKED` and a concrete proposed batch; no alternate write route
or approval-setting change is authorized. A future scheduled run and successful
confirmed edit remain unobserved. Research-only boundaries remain intact.

Encrypted decision **#515** records the owner's choice and verified outcome.
This follow-up changes external task instructions/status and documentation only;
no PHP change, migration, new deployment, risk change, or order was needed. The
next milestone is to observe repaired scheduled reads/coverage and resolve actual
proposed edits through the connector's confirmation flow before evaluating the
research-only paper hypothesis.

## REGIME-RS-001 mechanics implementation

The owner's subsequent “keep going” authorized the next research-only increment.
`Experiments/RegimeRelativeStrength` is a replay admission adapter over existing
profiles; shared signal, stop, sizing, fees, quote validation and accounting code
remain authoritative. No live evaluator consumes the new selector.

Quote experiment variant parameters are exactly:

```json
{"entry_variant":"regime_rs_001"}
```

Use one unchanged baseline and one same-capital candidate in the existing
`mcp:experiment` specification. Other rule overrides, alternate benchmarks,
lookbacks, capital confounds and extra variants are rejected for this registered
hypothesis. A direct quote-engine call also checks that baseline signal parameters
are unchanged. Daily/crypto approximations explicitly reject the selector.

When SPY is on, fills reproduce baseline behavior. When explicitly off, only a
complete pullback with existing technical checks, pass earnings status, no other
profile blocker, and 126-session excess return **at least 0.10** can proceed.
Unknown data, breakouts and weaker relative strength remain blocked. Risk per
trade is multiplied by **0.5** using quoted exact decimals at both acceptance and
fill recheck. Position/cash limits and existing exits are unchanged. Simulated
orders retain admission facts, and result/summary metadata labels this
`exploratory_mechanics_only`, `forward_cohort=false`, with the protocol version.
Experiment definitions already freeze source hashes, including the new adapter.

This is **not the full forward protocol** above. Historical quote replay still
assumes earnings clearance, historical listing/broker eligibility and a fixed
research universe. Its frozen settings come from the applied **paper** policy,
not live-policy v4; its existing eight-position, two-symbol and twenty-session
bounds are unchanged. No actual-data candidate run, strategy return or held-out
result is claimed. An untouched paired forward cohort with point-in-time
watchlists, earnings and the explicitly frozen v4 policy still needs its own
implementation before the 60-session / 30-closed-trade checkpoint can begin.

Verification: composer validation and scoped Pint pass. Dedicated PostgreSQL
selection: **75 tests / 413 assertions**, all passing. Tests cover exact
threshold/unknown evidence, market-on equivalence, whole and
fractional half-risk fills against an independent half-risk control, stop exits,
stale quotes/spread/chase denials, immutable live parameter behavior, fixed
experiment definitions, same-dataset queued execution, source hashes, encrypted
records and unchanged forward ledger. Synthetic tests are mechanics evidence,
never profitability evidence. No migration, frontend change, runtime activation
or deployment is part of this source increment.

The next owner-authorized increment adds the [prospective paired signal
cohort](FORWARD-SIGNAL-COHORT-2026-11-27.md). It begins recording matched entry
evidence after registration, while keeping the full independent-portfolio
performance checkpoint pending. Do not treat signal-pair capture as paper fills.

## Completed catalyst retry

After the owner's “retry now,” invoked **Run now** once for the existing catalyst
task in ChatGPT's Scheduled UI; no schedule or task identity was changed. The
12:28 Central report completed with `research_watchlist_v2026_11_27` and states
all three direct-ID reads succeeded with matching names/identities, **20/20/27**
members, no duplicates and no capacity violation. It correctly distinguishes
membership verification from technical eligibility and uses $10M for nomination.

The report is explicitly `RESEARCH_INCOMPLETE`: it reviewed ANET and CRWD from
the lists plus outside candidate MU at catalyst level, leaving 65 current
members without fresh technical/catalyst screening. It did not independently
retrieve completed November 27 daily bars or current spreads. Its market/news
claims are external research text, not independently verified facts here.
**Zero additions/removals/moves, no writes attempted**; therefore no successful
edit or resolved edit-confirmation workflow is claimed. This verifies a completed
post-repair read/report, not a full review or unattended maintenance. The next
research coverage priority is the 27 Awaiting names and then Core/Growth risks.
