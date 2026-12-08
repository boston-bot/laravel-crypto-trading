# Prospective paired entry evidence — November 27

The owner requested continuing REGIME-RS-001 after the quote-replay mechanics
increment. This delivery registers a prospective **paired signal cohort**. It is
an acquisition/comparison stage, not the two independent paper portfolios needed
for the full strategy-performance experiment. No simulated or live fill is
created, and the 60-session / 30-closed-trade checkpoint has **not** started.

## Behavior

`mcp:forward-signals start --account=<connection> --request=<uuid>` freezes the
current owner live policy (including version, costs, capital, 12-position and
session-order bounds), eligibility policy, watchlist setting, authorization
generation, signal parameters and relevant PHP/lockfile hashes. It does not apply
or increase any policy. Registration requires an enabled research gate and an
operator-owned connected agentic account. A repeat request returns the same
cohort; another request cannot reset an existing cohort's forward sample.

`mcp:forward-signals record --account=<connection>` captures only equity live
evaluations actually recorded **at/after registration**, in the registered
account scope and authorization generation. It does not reconstruct signals
from old market data or fill offline intervals. Capture can run later than the
source evaluation; source cutoff and capture time remain separate. It evaluates
the candidate against what was available at the **original** source cutoff.

For the source's `market_filter_off` entry rejection, the candidate can use the
registered exception only when immutable evidence verifies the same parameters,
input fingerprint, profile and fresh scoped quote, current nomination revision,
eligibility pass, earnings pass, regular session and flat source position.
The original evaluator already applied its earlier entry gates; frozen source
hashes prevent silently treating a changed evaluator as the same experiment.
Unknown/mismatched evidence yields `paired_evidence_unverified`. Current earnings
evidence supersedes the earlier daily profile's earnings state. Data-only list
members and removed nominees cannot be promoted by this comparison.

The candidate calls the existing admission adapter and shared entry rules; it
does not create another strategy engine. Half-risk is recorded as admission
metadata, **not a filled size**. Baseline decisions, candidate results, source
signal/cycle/input/profile/watchlist IDs, original source times and fingerprints
remain linked in encrypted append-only observations. Repeated checks are
observations, not distinct opportunities or trades.

Source, policy, watchlist-setting or authorization changes stop capture and are
reported explicitly. Disabling `MCP_FORWARD_SIGNAL_COHORT_ENABLED` stops capture;
read-only reports remain available. New list membership revisions are expected
and use the pinned setting. Only the existing list identities remain authorized.

## Operations

The default-off gate is separate from historical experiments and brokerage
writes. When explicitly enabled, the scheduler independently runs
`mcp:forward-signals record --scheduled` each minute, without provider requests
or a hook inside live submission. Each account is serialized by its existing
connection lock, captures at most 1,000 pending source records per invocation and
deduplicates by cohort/source-signal ID. No external call holds that lock.

`mcp:forward-signals report --account=<connection>` streams encrypted observations
in bounded chunks and reports actual dates/cycles, first/last cutoff, baseline
and candidate reasons, verification failures and additional entry observations.
It explicitly withholds portfolio/performance claims. A day with no source
evaluations remains unobserved; market data or a live scheduler outage is never
counted as a valid session with zero opportunities.

Additive migration `2026_11_27_000040` creates two schema-owned tables:
`mcp_forward_signal_cohorts` and `mcp_forward_signal_observations`. Both use
database immutability triggers and encrypted payloads. No existing table or
history is backfilled, reset or updated. Standard owner migration, grants,
encrypted backup and deployment checks apply.

## Limits and next milestone

The source stream is the app's actual live entry evaluations. Existing live
holdings, external-order pauses, operational gates and missing evaluations can
limit which symbols get observed. This is **not independent portfolio sampling**.
It makes no new collection requests and cannot prove a research task scanned or
edited a list. Cohort counts can answer which additional recorded setups the
exception would admit; they cannot measure attainable trade frequency or profit.

The complete forward trial still requires separate simulated positions, cash,
order/session capacity, realistic fills and costs, overnight/action handling,
outage/missing-mark coverage and paired performance under the frozen live-v4
policy. Those portfolios must start prospectively when implemented; current
observations must not be relabeled as already executed paper trades. No live
parameter follows automatically from either stage.

## Verification

PostgreSQL tests cover prospective cutoff boundaries, account and mode isolation,
exact shared-source pairing, breakout rejection, stale/invalid evidence,
idempotence, policy-change stop, operator/gate enforcement, encrypted storage,
database immutability and parallel registration/capture. Fakes reject external
requests; order/policy/watchlist counts remain unchanged. Existing experiment,
registered-variant and audit regressions are included. Frontend assets are
unchanged; deployment still rebuilds the existing application assets.

Pre-deployment verification: composer validation and scoped Pint passed;
dedicated PostgreSQL selection **38 tests / 201 assertions**, including the
three-process registration/capture race. Owner-connection migration pretend SQL
reviewed: two new tables, indexes, foreign keys and immutability triggers only.
Runtime doctor confirmed database `postgres`, schema `mcp_trading`, restricted
role `mcp_trading_runtime`, owner `admin`. Encrypted backup
`mcp-trading-20261127T182448Z.dump.enc` passed verification and offsite copy before
deployment (SHA-256 `6e49de826c6fdd25a9379bf949079703f273423782ddcea27dfb698e9616906c`).

## Runtime activation

Deployed **`2e03cd5`** with the reviewed owner migration. Migration `000040`
applied successfully; both tables are owned by `admin`, and the restricted
runtime role has SELECT/INSERT. Build and `/ready` passed. No existing table or
policy was backfilled or changed.

Enabled only the new `MCP_FORWARD_SIGNAL_COHORT_ENABLED` flag, recached config
and refreshed services. Registered **cohort 1** at
**2026-11-27 18:27:11.933024 UTC** (12:27 Central), freezing live policy **v4**
with its existing 12-position cap. Definition fingerprint:
`15eb577686fcde966e0199688c2c7767f9fb534ccdf5203c23c2d53cf3441295`.
Initial capture and report passed: **zero observations, no incompatibility**.
The native scheduler log subsequently verified
`mcp:forward-signals record --scheduled` completed at **18:28:05 UTC** (272.50 ms).
Report remained empty; a scheduler invocation is not a captured market signal.

The app's stored XNYS calendar reports November 27's early close at **18:00 UTC**
(noon Central), before registration, and the next regular open November 30 at
14:30 UTC. No after-close observations or weekend activity were fabricated.
The prospective entry dataset has not yet received a real source evaluation.
The paired-portfolio performance checkpoint remains unstarted.

Encrypted decision **#517** records authorization, deployment, registration and
limits. Live trading rules, policy v4, brokerage approvals, watchlists and the
owner's CRWD selling suspension remain unchanged.
