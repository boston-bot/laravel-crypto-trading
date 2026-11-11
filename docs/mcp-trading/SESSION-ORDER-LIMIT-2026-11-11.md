# November 11 session order limit

The owner requested increasing the agentic account's live `max_orders_per_session`
from 2 to 4. This is an account-scoped, immutable live policy change through
the authenticated Control Center, not a new default for other accounts.
All other saved live settings must remain unchanged, including the $25 order
notional cap and existing position selling controls.

The cap counts all order claims for the account in the verified market session,
including buys, sells and subsequently cancelled orders. It allows at most four
claims, not four guaranteed fills or four buys in addition to exits. Eligibility,
entry conditions, freshness and every other submission check still apply.

The integration regression exercises limits of 1 and 4 using fake broker reads
and a dedicated PostgreSQL database. It admits exactly the configured number of
claims, reconciles cancelled orders, and rejects the next claim with
`live_session_order_limit`. Verification: `composer validate --no-check-publish`
and the PostgreSQL `LiveExecutionBoundaryTest` / `LiveSubmissionChecksTest`
suites passed (27 tests, 236 assertions). No broker mutation was used as a test.

No migration, backfill, strategy rule or default configuration change is needed.
Deployment alone does not apply the account policy. After applying the new policy,
the old automatic activation fails its fingerprint check; the authenticated owner
must review and enable automatic trading against the new version. Do not edit an
existing policy or activation, bypass the fingerprint check, or reset session
counts. Preserve the CRWD selling suspension.

At the source verification checkpoint, the authenticated localhost session was
awaiting owner sign-in. Runtime application and activation must be verified
separately before reporting the four-order policy active.

Next milestone: continue the existing bounded execution pilot; this change does
not advance the crypto or strategy roadmap.
