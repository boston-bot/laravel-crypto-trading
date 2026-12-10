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
