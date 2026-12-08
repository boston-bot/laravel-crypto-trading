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

Runtime verification: release `e0fa1d8` deployed with healthy `/ready` and doctor
checks and no pending migrations. An encrypted backup was verified and copied
offsite before deployment. After the owner signed in, the authenticated Control
Center applied policy v3. Comparing decrypted v2/v3 payloads confirmed that only
`max_orders_per_session` changed, from 2 to 4. Account decision records #275 and
#277 preserve the request and application outcome. CRWD selling remains suspended.

The expected `automatic_authorization_or_policy_changed` gate blocks the prior
activation. The open Control Center activation form is handed to the owner for
its final real-order enable action. The policy is saved; automatic trading must
not be reported active until that separate action is completed and verified.

Next milestone: continue the existing bounded execution pilot; this change does
not advance the crypto or strategy roadmap.
