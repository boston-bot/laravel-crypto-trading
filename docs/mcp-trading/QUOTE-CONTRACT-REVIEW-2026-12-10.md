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

**Not deployed.** Runtime revision remains `a69aeb7`; connection and all execution
controls are unchanged. A deployment that clears discovery could resume scheduled
real orders because activation remains ON. Obtain an explicit owner instruction
before such a release/resume, as required by the repository working agreement.
Review fresh read-only account/reconciliation/readiness evidence and the recovery
fence before release; do not test by submitting an order. Use the normal verified
backup/deployment runbook. An independent forward-paper trial pins the broker
configuration source and may require its own continuation review; this change
does not approve a new source transition or rewrite paper history.
