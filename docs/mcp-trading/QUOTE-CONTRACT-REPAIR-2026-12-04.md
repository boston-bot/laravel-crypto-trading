# December 4 quote contract repair

The local connection stopped passing discovery on November 30 at 22:40:08 UTC.
Automatic activation v10 remained ON under policy v5, with no emergency stop,
policy mismatch, recovery-checkpoint error or blocking dispatch. The connection
was `schema_changed`, so the live cycle could not select it. The last complete
account snapshot was November 30 at 22:00:10 UTC; later eligibility was stale.

December 4 app-owned read-only discovery verified exactly one changed reviewed
contract: `get_equity_quotes` adds a required outer result `symbol`. Its input,
nested quote, optional close, decimal units and component source times are
unchanged. The reviewed structural fingerprint changes from
`ae164ba8c6d2b1bfd9902cb292cd67f8f1ddbae6095daff4fedce7f5e1dc4bf1` to
`15dbc30bf161ed361a3db4dda797e2e0ac08226e15ca8217b3faaf4eb24faf5d`.
The sanitized December 4 catalog fixture retains the November 27 baseline for
other tools and contains no private account data or credentials.

The app pins the reviewed contract and refuses quotes whose outer and inner
symbols disagree. Missing/null/stale quotes remain unusable. Optional settled
close data is not substituted for live prices or timestamps. Discovery must
still pass all configured contracts; there is no direct status override.

The separate forward-paper study pins the broker config source file. A bounded
continuation permits only the exact old/new config hashes for this repair;
arbitrary config edits, reversed transitions, new dependencies and changed book
or input sources remain refused. Its normal continuation review still verifies
the existing books by deterministic replay and preserves the frozen policy,
balances, hypothesis and historical steps. No historical outage interval is
backfilled.

Verification before deployment:

- Composer validation passed; PHP 8.5.12 and existing dependency lockfiles used.
- MCP feature suite: 69 tests / 443 assertions passed.
- Dedicated PostgreSQL quote/activation/automatic/forward-paper checks:
  34 tests / 239 assertions passed after the bounded continuation addition.
- Changed PHP files pass Pint; `git diff --check` passes.
- No frontend changes, migration or backfill. No live order is used as a test.

Deployment uses the existing committed-revision Mac deployment script. After
deployment, use app-owned read-only discovery, quote read and account sync,
verify the independent execution checkpoint and current automatic reason, then
record the bounded paper continuation/replay. Existing owner activation and
policy remain authoritative; normal scheduled cycles may submit real orders
once their independent freshness and submission checks pass. Do not manually
invoke a dispatcher as a verification step.

Rollback is deployment of the previous committed revision. The changed broker
contract will again block reads; rollback does not clear an incident or alter
owner controls. Actual deployed results are appended after verification.

## Observed deployment

Deployed **517eb0b** December 4. The first deployment invocation could not find
npm; the existing Herd Node v24.22.1 bin directory was added to that process's
PATH and the normal deployment script completed. No dependencies or system
configuration were changed. Build, database doctor, migration check (none
pending), worker/FPM refresh and HTTP `/ready` passed.

At 16:03:39 UTC read-only app discovery reported `connected`. A fresh SPY quote
read was complete and the account sync completed at 16:03:44 UTC. Existing
automation v10 remained ON under unchanged policy v5, no automatic reason,
no blocking dispatch, buys unpaused, emergency stop off, valid recovery fence.
No dispatcher was invoked manually.

Paper continuation review **3** verified all **3,079** existing journal steps;
book versions/fingerprints were identical before/after and source/policy
`blocked_reason` is null. The independent study retains its pre-existing
`ALLE: unsupported_corporate_action` action block in both books (accounting
block is null). This explains its separate critical health status; this repair
does not invent a corporate-action adjustment or remove its recorded block.
Decision **603** records the owner's request, diagnosis, repair and verification
separately from future investment decisions.

The ordinary scheduler started cycle **1064** at 16:06:05 UTC and completed it
at **16:08:30 UTC (10:08:30 Central)**, with **41 evaluated, zero submission
attempts, no failure reason**. Automatic-trading health changed to OK. This
verifies resumed ordinary operation, not a live fill or strategy performance.
