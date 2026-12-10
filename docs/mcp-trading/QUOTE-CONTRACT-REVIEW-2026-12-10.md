# December 10 quote contract review

The owner reported “Trading blocked: Broker api contract changed. Review the
policy and authorization before enabling again.” The Robinhood agentic connection
is `schema_changed`; this is separate from Kalshi research/paper capture.
Stored catalog check time is December 10 at 02:05:44 UTC. Automation version 10
remains ON, policy version 5 matches its activation, authorization generation 1
is unchanged, and controls version 11 has no emergency disable or buy pause.
The schema block prevents the normal cycle from using the connection. The start
of the outage is not established by that last check time.

A fresh **catalog-only read at 15:56:25 UTC (09:56 Central)** confirmed that the
only configured read contract differing from reviewed pins is `get_equity_quotes`.
The input schema, existing quote rows, prices and times are unchanged. Its output
adds optional `data.not_found`, a nullable array of strings. Structural pin changes
from `15dbc30bf161ed361a3db4dda797e2e0ac08226e15ca8217b3faaf4eb24faf5d`
to `f2b41e5fa40e74dd9bf59ce409b29a30542a33a82ec9ff77049cbd2bf9c8282f`.
The session only listed tools; it did not invoke discovery's connection-status
update, an order preview or placement. The status stayed blocked.

The proposed source pins the exact reviewed schema and retains the December 4
fixture unchanged. The new sanitized fixture replaces only the quote tool in that
baseline. A requested symbol reported `not_found` fails the read with no usable
records, including contradictory result rows and missing members of a batch.
Absent/null/empty missing lists preserve normal quote behavior. Malformed lists,
old/unreviewed schemas, conflicting identities and stale quotes still fail closed.
The banner now names the compatibility review instead of implying this schema
block requires a policy change. No strategy, risk policy, approval, credential,
migration, backfill or JavaScript/CSS change is proposed. No missed quote, signal, decision or fill is reconstructed.

Decision **1002** records the owner's error report, diagnosis and recommendation
separately from owner choice. It records that no new resume instruction was given,
with no signal IDs or order submission. Its insertion time is actual and unknown
occurrence time remains null. The journal does not change execution.

## Verification and release boundary

Composer validation, PHP syntax, scoped Pint, diff check and Blade compilation
pass. Dedicated PostgreSQL captured-contract/automatic checks: **25 tests / 176
assertions pass**. Broader MCP, automatic and live-dispatch checks: **108 tests /
730 assertions pass**. All test broker clients are fake and use the dedicated
PostgreSQL test database; no test uses the operator database. Local dependency
file reads delayed the first runner startup; the subsequent broader run completed
in 33 seconds. No dependency version or lockfile changed. Vite production build passed (60 modules); no generated build output is committed.
The full application suite was not run for this bounded repair.

**At initial source preparation**, runtime revision was `a69aeb7`; connection
and execution controls were unchanged. Deployment and owner instructions are
recorded below. A deployment that clears discovery could resume scheduled
real orders because activation remains ON. Obtain an explicit owner instruction
before such a release/resume, as required by the repository working agreement.
Review fresh read-only account/reconciliation/readiness evidence and the recovery
fence before release; do not test by submitting an order. Use the normal verified
backup/deployment runbook. An independent forward-paper trial pins the broker
configuration source and may require its own continuation review; this change
does not approve a new source transition or rewrite paper history.

## Owner-authorized deployment and additional execution contracts

The owner explicitly answered **yes** to deploying and resuming under the existing
policy after readiness checks. Decision **1003** records that instruction separately
from the recommendation. Automatic OFF **v11** / emergency control **v12** were
recorded before maintenance, preserving policy **v5**, authorization generation 1,
buy-pause state, original position holds and the independent recovery checkpoint.

Encrypted backup `mcp-trading-20261210T163809Z.dump.enc` (**2,021,792,486 bytes**)
was copied to the configured offsite folder. Its isolated restore verified **143
tables / 1,198,457 rows**, readable encrypted columns, and scratch database removal.
Release **`ac75f58`** deployed successfully; no migration, 62 prior enabled flags
and the environment hash unchanged, config cache **0600**, no owner connection in
cache, readiness **200**, environment path **403**, unauthenticated Kalshi MCP **302**.
Fresh discovery recovered the read connection, but an additional execution-schema
check stopped recovery **before account activation or any order-tool call**.
The original failed recovery IDs remain retained; the follow-up uses new IDs.
Monitoring agents and scheduler were restored while automatic trading stayed OFF.

Read-only tool-list review at **16:45:29 UTC** found:

- `review_equity_order`: upstream `account_number` is now optional; all other
  inputs and the preview response are unchanged. Reviewed pin:
  `55687d319f6fef27b276fdcb0a3726d11597d69f023c4668aa4d1429c71dc7c6`.
- `place_equity_order`: same account optionality; direct order response unchanged.
  Approval metadata was redesigned into nested asset-specific objects and no
  longer supplies `is_edited`. Reviewed pin:
  `5a3e177c26255e746325cf478561c72618afc1bc761126543c398d72ab06d3f4`.

The follow-up pins those exact reviewed schemas and current description hashes,
preserving the old fixture. The app always sends its bound account, explicit
shares, UUID reference and regular-hours GFD terms. It retains preview checks,
submission checks, exact direct-response identity/terms matching, receipt binding,
ambiguous-outcome blocking and no retry. No account selection defaults, options,
crypto, approval decisions or new order types are enabled. Remote workflow prose
is untrusted and does not grant permissions.

**The current saved policy requires broker approval OFF.** Fresh actual approval
reads must still match it before activation and at submission. This follow-up does
not qualify the redesigned approval flow: a response without edit state remains
unknown, blocks subsequent claims and is never retried; no false edit state or
fill is inferred. No nullable-column migration or new approval interpretation is
introduced. Approval-enabled operation requires a separate compatibility change.
Fake-client tests cover the redesigned incomplete approval response, old-schema
refusal before any tool call, explicit bound-account arguments, unchanged preview/
direct-order structures and normal receipt/restart reconciliation.

Final follow-up PostgreSQL MCP/gateway/automatic/dispatch checks: **124 tests /
799 assertions pass**. Composer validation, scoped Pint and diff checks pass.
No dependency, frontend-source or migration change in this follow-up. The verified
pre-maintenance backup above remains the release backup; automatic trading has
stayed OFF and no order was submitted during either compatibility review.

## Verified recovery

Follow-up **`6b7080a`** committed/deployed December 10, with **no migration**.
Readiness/privacy/cache checks passed again. All **62** prior enabled flags,
environment hash, database/schema identity, policy v5, authorization generation 1,
and prior agent set were preserved. Eight agents are loaded (FPM, Nginx, scheduler
and five workers). Neither deployment changed brokerage approvals or position
selling holds. No preview/placement/dispatcher was manually invoked as a test.

At **16:49:10 UTC (10:49:10 Central)** the read connection was `connected` and
owner-authorized automatic activation **v12** was recorded. Fresh snapshot **3752**
was retrieved at **16:49:01 UTC**: account eligibility passes, actual approval
setting matches saved policy, zero pending external-order reviews and zero blocking
submissions. The fresh SPY quote, configured watchlist revision **7730**, regular
market calendar and recovery checkpoint passed. `AutomaticTrading::reason` is null.
Decision **1004** preserves the actual readiness review and owner-authorized resume,
separately from later scheduled execution outcomes. Old signals are not rearmed by
the new activation. Existing per-symbol eligibility, earnings, freshness, market,
capacity, sizing and submission checks remain necessary in every scheduled cycle.

The independent equities forward-paper study reports
`sources_changed_restart_required`: its frozen broker-config source needs a
separate exact-source continuation/replay review. This repair does not bypass that
study's guard or alter its frozen books/history. Kalshi paper/research flags were
preserved. A resumed equities live schedule does not claim that every independent
research study is ready, or that any particular trade or fill occurred.

After recovery, the missed morning daily-input collection was refreshed without
invoking execution: the earnings calendar completed at **16:52:36 UTC** with **379
events**; **139** listing/history reference records and **69** stored-data profiles
completed. These are new present-time observations, not backdated outage evidence.
A complete profile is not an entry authorization; its setup, eligibility, market,
earnings and risk gates still determine whether a future signal is usable.

The ordinary scheduler started live cycle **1357** at **16:51:05 UTC** for its
16:50 slot, under activation v12. No manual cycle/dispatcher was invoked.

Cycle **1357 completed at 16:53:35 UTC (10:53:35 Central)**: **2 evaluated, 1
submission attempt, result `accepted`**. This was ordinary owner-authorized
scheduled operation, not a test submission. Accepted is not asserted to be a
broker-confirmed fill. Decision **1006** records the observed outcome and original
signal **147070**; the original signal/intent/dispatch records remain authoritative.
Final **16:55:17 UTC** verification confirms automatic v12 with no reason, valid
recovery fence, unchanged policy/auth/environment/migration state and all 62
previous enabled flags. No application dependency or framework upgrade occurred.
The separate forward-paper source-continuation review remains the next research
maintenance item; it does not block the restored live equities schedule.
