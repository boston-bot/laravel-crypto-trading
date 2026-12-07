# Owner-confirmed account fee context

December 7 source increment: encrypted, versioned **prepared-only** fee context
binds an explicit owner account-origin confirmation, an existing production native
connection, a fresh account observation and fee-change evidence to stored document/
cost research. It never applies a fee policy, enables entries or authorizes orders.

## Owner decision and independent evidence

The owner answered **“Directly on Kalshi”** to the account-origin question. This
was recorded as encrypted account-scoped decision **3**, preserving recommendation
separately from owner choice. Historical signup/source time was not supplied and
was left null; recording time is actual. Original signal IDs remain empty and
execution outcome is `no_order_submitted`. The note alone changes no policy.

Kalshi's [rounding documentation](https://docs.kalshi.com/getting_started/fee_rounding.md)
associates accounts opened directly on its app/site with 0.0001 balance precision.
The prepared context records that **owner-confirmed assumption**, separately from
broker-observed membership/fee entitlement. Successful authenticated portfolio
reads corroborate access to the native direct-account API scope; they do not
establish canonical broker identity or every applicable fee/discount. [Fills](https://docs.kalshi.com/api-reference/portfolio/get-fills.md)
and [settlements](https://docs.kalshi.com/api-reference/portfolio/get-settlements.md)
document their direct-account availability and historical coverage limits.

The initial inspected native observation (December 7, 15:10 UTC) contained no
observed fills, orders, positions or settlements in its supported coverage, and
no archived fills. This is not a complete-history assertion. Empty observations
cannot prove zero fees, account entitlement or a fee-model replay. Current account
and public fee sources must be refreshed before a new context is prepared.

The first native preparation stopped at rejected public fee-change result **8**;
no private context was written. The native Get Event response omitted both optional
override fields. Its [official schema](https://docs.kalshi.com/api-reference/events/get-event.md)
marks both nullable/omittable and gives a present override precedence over series
fees. The reader now accepts both fields absent in event metadata only. Partial
pairs and missing change-record pairs still reject the entire study. The rejected
UUID/result remains immutable; a subsequent attempt must use a new fee-read UUID.
Focused PostgreSQL fee-change/context/concurrency checks after the fix:
**36 tests / 177 assertions pass**; Composer validation and Pint pass.

## Source and lifecycle checks

New `KALSHI_FEE_CONTEXTS_ENABLED` defaults false; native account reads must also
be enabled. No schedule, worker, new broker endpoint, model call or order gateway
is added. `prepare` performs only local reads and one atomic database insert.
Existing public/account collectors refresh observations separately.

Preparation requires the authorized actor's bound production connection, explicit
base version and UUID, owned direct-origin decision, latest successful observation
run, owned document-binding UUID and completed fee-change result for the same
cost study/fingerprint. Decision, public request/result and encrypted account
observation fingerprints are verified. Observation completion/recording and fee
change publication/availability must be nonfuture and at most 300 seconds old.
A newer incomplete/failed native run prevents use of an older success. Connection
serialization, final authorization/gates and unique request/version constraints
prevent overlapping or stale-base preparation.

Same UUID/inputs returns the original record even after its sources age. Changed
inputs or a stale base cannot replace history. All work is local: transaction
failure rolls back without an ambiguous external outcome. `--dry-run` writes no
context. `show` is owner/connection scoped and works after gates close or a local
connection is disconnected, with no network/credential access.

The payload freezes source fingerprints, owner decision and connection-scope basis,
rounding assumption, document/model agreement, current fee-metadata comparison,
reported future changes and bounded same-market fill/settlement counts. An exact
sum of **reported fill fee costs** is descriptive, encrypted and separate from a
fee calculation. No matching fills means **null**, not a fabricated zero fee.
Retained monitoring records do not preserve all per-fill liquidity/accumulator
state, so they cannot prove a model replay. This increment does not alter fill
normalization or immutable historical economic identities.

Every full fee-applicability, settlement-semantic, paper and execution flag remains
false. Existing prepared capital/loss policy is unchanged. The source binding may
be historical research; it never becomes current contract approval merely because
account context was prepared later. Broker text, notes and model text cannot
change risk limits or permissions.

## Remaining contract applicability questions

The API's original CPI filing link is a [June 2021 certification](https://assets.kalshi.com/regulatory/product-certifications/CPI.pdf),
not a complete current amendment chain. The previously archived live market
secondary text includes the six-month government-shutdown extension, whereas the
downloaded CPI terms specify a three-month latest-expiration provision. A
[November 2023 filing](https://www.cftc.gov/filings/orgrules/rules1106238217.pdf)
describes the shutdown extension, and an [April 2025 CPI redline](https://www.cftc.gov/sites/default/files/filings/orgrules/25/04/rules04142519297.pdf)
shows it being replaced in that contract's expiration provision. This establishes
an applicability question, not a legal conclusion that either current source wins.
Older/current rulebook paragraph numbers also differ as already recorded in the
[local document review](KALSHI-LOCAL-DOCUMENTS.md).

Questions prepared for owner/provider clarification (no message sent):

1. Which complete CPI terms/amendment chain and rulebook version govern the sampled
   KXCPI market, and how should its older paragraph references be read?
2. Does the shutdown extension in the current market secondary text override or
   supplement the three-month latest-expiration/fallback provisions in its linked PDF?
3. Does this directly opened account receive the published CPI maker/taker schedule
   without additional charges or a special adjustment, with 0.0001 fill rounding?

No clarification was fabricated and no third party was contacted. Further evidence
is required before declaring settlement or actual account fee applicability verified.

## Persistence, commands and verification

Additive migration `2026_12_07_000051_create_kalshi_fee_contexts` creates one encrypted
append-only table in quoted `mcp_trading`, with owned source references, unique
connection/version and request UUID, and the existing immutable-history trigger.
No backfill. Rollback closes the gate and preserves records; destructive down is
refused. Use the owner migration helper after encrypted backup/isolated restore.

```sh
php artisan kalshi:fee-context prepare --actor=<id> --connection=<id> --request=<uuid> --base=0 --decision=<id> --observation=<run-id> --binding=<binding-uuid> --changes=<result-id> --dry-run
php artisan kalshi:fee-context show --actor=<id> --connection=<id> --request=<uuid>
```

Remove `--dry-run` only for a separately intended present-time prepared context.
CLI output omits private account evidence/amounts. New runtime settings default
off; an authorized one-shot preparation may use process-only gates without changing
the environment, schedules or execution policy.

Focused PostgreSQL prediction/unit/persistence: **282 tests / 1,543 assertions**,
one SQLite-only fixture skip, followed by final migration/concurrency checks
**1 / 16 pass**. SQLite prediction/unit **272 / 1,293 pass**. Tests cover encryption,
null/observed exact fees, ownership, production/demo separation, scope/integrity,
stale observations and fee changes, incomplete latest reads, uncertain origin,
version/request conflicts, concurrent preparation, triggers/forward-only migration,
revocation and offline review. Automated external clients are faked and the runtime
database is never tested. Composer validation/platform, Pint and diff pass; no
dependency or frontend-source change. Final full regression: **1,220 tests / 8,127
assertions**, only the pre-existing console allowlist failure (`mcp.live.decision`),
two skips. The initial 128 MiB full-run process exhausted memory in a large JSON
fixture; the final command used a **test-process-only 256 MiB limit**:
`php -d memory_limit=256M vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`.
Production PHP limits were not changed. Existing
dependency advisories remain separate maintenance work.

## Verified deployment and native records

December 7, **15:44 UTC**: source **`8012a6f`** and optional-event-field correction
**`927be35`** committed/deployed. Additive migration `000051` is batch **32**;
no backfill. Before the migration, encrypted/offsite backup
`mcp-trading-20261207T153104Z.dump.enc` restored **138 tables / 1,071,187 rows**
in isolation. Before the correction deployment, backup
`mcp-trading-20261207T153959Z.dump.enc` restored **139 tables / 1,071,747 rows**,
including the new, then-empty table. Encrypted columns were readable and both
scratch databases dropped. Neither drill claims recovery of the later context.

Readiness **200**, unauthenticated Kalshi MCP **302**, environment-path **403**,
CLI help, immutable trigger/runtime grants and cached-config permissions **0600**
passed. The owner migration connection was absent from cached configuration.
All **57 pre-existing flags**, the environment hash and prior loaded agents were
preserved. New context gate remains **false**, as do prediction research/entry
gates. Existing unrelated account settings were not changed.

The one-shot native attempt retained completed book/cost/binding results **5/6/7**
and rejected fee-change result **8**. The corrected read used a distinct UUID
`5e16220c-001a-481f-bed6-7eab2d984b8d`, retaining the successful historical binding
`57820231-3a44-4745-8c5b-55bde66b253d` to cost result **6**. It refreshed account
and public fee evidence as needed; no rejected request was replayed or overwritten.

Prepared context **1**, version **1**, request
`9024151e-8f56-40c1-9242-80a721e49c0e`, binds owner decision **3**. Dry run wrote
no context; persistence/encrypted readback and offline review after the process-only
gate closed passed. Balance precision is an owner/document-based **0.0001
assumption**; document fee profile and current fee metadata agree, with **0 reported
changes** in the requested one-day window. This is not a future-rate guarantee.
Matching fills/settlements are **0/0**, fee cost is **null**, and replay status is
`no_matching_fills`. All fee/settlement/paper/execution qualification flags remain
false. Five new public results, including the rejected one, are retained.

After the correction, broader PostgreSQL prediction/unit/persistence checks passed
**284 tests / 1,555 assertions**, one SQLite-only fixture skip. Focused SQLite
fee-change/context checks passed **35 / 161**. The full-suite result above predates
this narrow correction; its known console failure remains unresolved.

Next: obtain the governing CPI terms/amendment-chain clarification and retain
properly sourced actual fill evidence when available. No fill, fee entitlement or
settlement proof should be fabricated to close those gates.
