# Kalshi fee-change evidence

December 7 UTC source increment: a bounded public research study now binds current
series/event fee metadata and reported fee changes to an owned immutable cost study.
It records known changes and metadata drift without approving fees, settlement,
paper entries or execution. Committed/deployed **`cb84b3b`**, verified at
**2026-12-07 13:02 UTC**. New gate stays off; no migration was applied.

## Verified rollout

The reviewed 19-file package was committed from baseline `7d07a25` and deployed
through the Mac runbook. Encrypted backup
`mcp-trading-20261207T125756Z.dump.enc`, **1,757,396,350 bytes**, and its offsite
copy completed before checkout. Isolated restore verified **138 tables /
1,065,431 rows**, encrypted columns readable and scratch database removed.

Before checkout, queued jobs, submitting dispatches and bounded command children
were zero. Locked Composer install, frontend build, database doctor, optimization
and readiness passed. No pending migration; migration count stayed unchanged.
`/ready` **200**, unauthenticated `/mcp/kalshi` **302**, `/.env` **403** and document/
fee-study command help passed. Runtime database/schema/role, all **55 existing
feature flags** and `.env` hash were preserved. Research tables and their row
counts, immutable triggers and runtime SELECT/INSERT grants were verified;
config cache remains 0600 without a cached deployment-owner connection.

Research/observation/paper/document/stream gates and the new fee-change gate are
off. Previously loaded services were restored; no new schedule, brokerage
permission, risk policy, entry activation or live brokerage mutation was introduced.

## Collection and binding

`prediction:fee-changes` requires an existing authorized operator, request UUID,
owned completed cost-study result and explicit future UTC `--through` within 31
days. The bound result/input fingerprints, original snapshot source/rules hashes
and observation identity are frozen. Document bindings and fee studies share a
single owned cost-evidence loader, which checks both input/result fingerprints,
versions, identities and availability. Original studies are never rewritten or
retroactively qualified by later data.

New collection requires research, observations and
`PREDICTION_MARKETS_FEE_CHANGES_ENABLED` all true. The last flag defaults false.
The manual command adds no schedule, worker, model call or brokerage mutation.
`--show` authorizes an owned, correctly versioned receipt after gates close, checks
input/result integrity and makes no HTTP request. `--dry-run` collects public data
without a claim/result write. Use `--show` to review a past window; new collections
require a present-time future horizon.

Read-only sources are the existing fixed KXCPI series and selected CPI event
metadata plus the official [series fee-change](https://docs.kalshi.com/api-reference/exchange/get-series-fee-changes.md)
and [event fee-change](https://docs.kalshi.com/api-reference/events/get-event-fee-changes.md)
routes. Series query is fixed to KXCPI with historical rows requested. Event
queries enforce the cost study's CPI event, 100 rows/page and opaque encoded
cursors, bounded to five pages. Series responses allow at most 500 rows and must
not advertise an unfinished cursor. These are resource bounds, not proof of an
exchange-wide historical guarantee. No credentials, redirects or automatic retries
are used; each response has the existing 2 MiB and 5/15-second connection/total
bounds. A maximum eight sequential GETs can take approximately 120 seconds.

Nonterminal/repeated cursors, duplicate IDs within a scope, excessive rows, wrong
series/event, malformed UTC times, unpaired overrides and unsupported fee fields
reject the entire study. Rejections retain only a fixed category, no partial
provider data. Operator authorization and process-loaded gates are rechecked
under lock at publication. Interrupted claims never restart automatically;
three PostgreSQL workers prove one same-UUID read/result. Reusing a persisted UUID
with changed inputs is refused. Environment edits take effect in new processes.

Every successful result freezes each raw-response hash, decoded payload, source
URI and retrieval time; event pages also freeze the requested cursor/event query.
Exact JSON numeric lexemes remain strings. Decimal comparison detects current
effective fee type/multiplier/scope drift against the original conditional cost
calculation; event overrides take precedence and both-null clears are explicit.
Flat fees can be recorded but are never treated as a zero-fee quadratic model.

Reported rows are sorted and separated by their scheduled effective time. The
requested window is `(start, through]`; historical and later rows are retained
without applying them as a reconstructed fee history. Changes effective during
the sequential reads, or a horizon that ends before collection finishes, have
explicit reasons. Local clock regression rejects publication. Read order is not
an atomic exchange snapshot. Empty feeds never guarantee stable future fees.
All semantic, fee-applicability, paper and execution booleans stay false.

## Native verification and remaining blockers

On **2026-12-07 05:03:09 UTC**, the production public series feed for KXCPI and
event feed for **KXCPI-26NOV** each succeeded, with empty change arrays and a
terminal event cursor. No key, database write or persistent setting was used.
This verifies adapter reachability and response shape for that sample, not full
account fee applicability or a persisted native bound study. Existing runtime
cost studies were not manufactured to enable a production trial.

The exact fee PDF returned **HTTP 429 at 05:01:22 UTC**. The official rulebook
index also returned **HTTP 429** on its native read. No alternate host, redirect,
browser token or guessed rulebook version was substituted. The full fee/settlement
acceptance items remain open. The API's [settlement documentation](https://docs.kalshi.com/getting_started/market_settlement.md)
also distinguishes simple yes/no settlement from scalar rounding; do not assume
one unconditional zero-settlement-cost rule for every possible outcome.

After deployment, fresh reads at **13:07 UTC** again returned **HTTP 429** for
both the exact fee PDF and official rulebook index. The fee PDF response at
13:07:17 UTC was not a PDF. Neither blocked acceptance item was marked complete.

Next: retrieve/review exact fee and current rulebook bytes, reconcile per-market
contingencies and fee applicability/entitlement, then vintage-safe evidence and
calibration. Entry qualification and bounded demo/live execution remain separate.

## Commands, verification and operations

After reviewed deployment and explicit read configuration:

```sh
php artisan prediction:fee-changes --actor=<id> --request=<uuid> --cost-study=<result-id> --through=2026-12-08T12:00:00Z --dry-run
php artisan prediction:fee-changes --actor=<id> --request=<uuid> --cost-study=<result-id> --through=2026-12-08T12:00:00Z
php artisan prediction:fee-changes --actor=<id> --request=<uuid> --show
```

Choose a future horizon at invocation; the example becomes invalid as time passes.
No dependency, schema, backfill or frontend-source change. Existing immutable
`pm_data_requests`/`pm_data_results` store the study. Rollback closes the new gate
and preserves history. Deploy through the normal backup/restore/readiness runbook,
with no owner migration or environment edit needed. Preserve existing flags.

Focused PostgreSQL prediction/unit/persistence: **254 tests / 1,391 assertions**,
one SQLite-only corruption fixture skipped. SQLite prediction/unit: **246 / 1,168
passed**. Tests cover exact decimals, historical/window boundaries, override
clears, pagination/cycles/exhaustion, identity/ownership, scoped offline review,
429/redirect/error handling, dry-run, revocation, interrupted claims, clock changes
and concurrent immutable publication. Final full serial PostgreSQL regression:
**1,192 tests / 7,973 assertions**, one pre-existing console action-allowlist failure
(`mcp.live.decision`) and two skips (existing environment case plus SQLite-only
fixture). No new failure; the full suite is not completely green.
Composer validation/platform, Pint and diff checks pass. No live brokerage mutation
was used as a test. Actual rollout is recorded above; existing dependency
advisories remain separate maintenance work.
