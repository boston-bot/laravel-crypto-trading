# November 27 earnings contract repair

The owner requested repairing the inactivity blocker and preparing the account for
trading again. The connection entered `schema_changed` on November 13 at
02:55:06 UTC (November 12, 20:55:06 Central). No live evaluation cycles were
recorded after the November 12 session. Missing intervals are not reconstructed.

A fresh read-only catalog discovery on November 27 confirmed that the earnings
calendar alone differed from the configured operation fingerprints. Comparing the
sanitized schema against the October 19 fixture found only optional `end_date`
(string) and `symbols` (nullable string array) inputs. The response schema is
unchanged. The new exact reviewed fingerprint is
`9e2902b7a081d23cfacecb1d775387b8bdcb6173008c2528a879661672ca76a0`.
The application continues to request `days: 31` and `start_date`, with no symbol
filter. It does not weaken schema checks or grant permission from broker text.

For an enabled account, the automatic status now reports
`broker_api_contract_changed` instead of incorrectly suggesting a policy or
authorization change. Further unreviewed schema changes still block before a
tool call, and a blocked connection cannot enter the live submission cycle.

## Verification and rollout

- Composer validation and scoped Pint passed.
- Dedicated PostgreSQL earnings, read gateway, automatic trading and live
  dispatch suites passed: 57 tests, 383 assertions, fake external clients only.
- No migration, backfill, dependency upgrade or strategy/policy change.
- Before recovery, recorded automatic OFF v8 and emergency disable v9 through
  the existing domain controls. Returning the connection to `connected` cannot
  silently restart orders. Preserve the independent execution checkpoint.
- Deploy the committed repair after encrypted backup, then verify the current
  catalog, account snapshots/order reconciliation, watchlists, earnings calendar,
  market history and profiles. Record actual outcomes separately below.
- Keep submission stopped until readiness review and the authenticated owner's
  final enable action. Do not run live submission as a test or replay missed slots.

The last historical snapshot had eight holdings, meeting the unchanged position
cap. A four-order session limit does not provide a ninth holding slot. The CRWD
selling suspension remains in force. Current portfolio capacity must be reviewed
from fresh broker data; this repair authorizes no liquidation or risk increase.

Next milestone: resume the existing bounded equities pilot after fresh evidence
and owner activation; crypto automation remains separate.

## Additional contracts exposed during recovery

Release `a867436` deployed healthy with no pending migrations. Discovery under
the repaired configuration exposed further current schema differences: positions
adds optional `nonzero`; order history adds optional `state_group` and
`updated_at_gte`. Their output schemas are unchanged. The November 27 read fixture
preserves the October baseline and replaces only these two reviewed tools. Broad
account/history reads continue without these optional filters.

Placement adds optional `direction` and `legs` metadata inside proposed/actual
approval objects. Its request and direct order response schemas are unchanged;
the preview schema is unchanged. Reviewed order descriptions clarify regular-hours
fractional/GFD requirements, optional tax lots and non-empty reference keys. The
app continues to send explicit share quantities, UUID references, regular-hours
GFD orders and no tax-lot or option-leg arguments. No permission comes from remote
workflow prose. Existing receipt matching, ambiguous-outcome blocking, previews,
approval handling and submission checks remain in force. Placement's structural
pin and the two reviewed description hashes are updated.

Broader fake-client PostgreSQL verification passed: 61 tests / 423 assertions
across captured read contracts, execution gateway, earnings, automatic cycles and
dispatch. Scoped Pint and diff checks passed. No live preview or placement was
called. Runtime data refresh remains blocked until this follow-up is deployed and
its catalog is verified; automatic OFF/emergency disable remain in force.
