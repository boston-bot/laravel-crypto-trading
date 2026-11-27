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

Identifier: `REGIME-RS-001`; status **protocol only, not runnable or activated**.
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
