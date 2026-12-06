# Kalshi persistent native monitoring

December 6, 2026. This increment adds an independently owned, encrypted native
connection and read-only portfolio observations. It does not implement or activate
Kalshi orders. Existing Robinhood automation, policies and personal watchlists are
outside this increment.

## Binding and credentials

`kalshi:monitor bind` requires an existing `operate-finances` operator, explicit
demo/production environment, the account-read gate, and owner-only regular local
credential files. The owner is selected by existing user ID; this command cannot
create users or grant operator permissions. An authenticated balance GET must
succeed before native credentials are stored with Laravel encryption. Credentials,
broker identifiers and account values never belong in source/fixtures/logs.

The unique binding is an app-key HMAC of environment, native API key ID, primary
subaccount and event exchange 0. It proves access through that key, **not a canonical
broker account identity**. Broker user ID remains unknown for an empty order history;
when observed in orders, it must remain consistent. Rotation to another key requires
a separate reviewed binding: no history/policy/activation is silently transferred.
The connection never borrows a Robinhood account identity or ChatGPT OAuth token.

Repeated binding of the same active key by the same operator is idempotent and
cannot replace its credentials. Another operator cannot claim it. Local disconnect
erases the encrypted credentials and cannot be undone by replaying bind. Broker
key revocation, reauthorization and key rotation are separate owner actions.

## Collection and reconciliation

Fixed signed GET paths are balance, positions, orders, fills and settlements. No
method/URL/filter supplied by broker text or strategy content can extend the
allowlist. Signing supports native Ed25519 or RSA-PSS/SHA-256. Hosts are fixed per
environment; redirects, cookies and HTTP retries are disabled. Each response is
bounded to 1 MiB; each paginated resource to 10 pages of 100 records. Collection
checks a 30-second work deadline between requests (an in-flight request can take
up to 10 further seconds). Repeated cursors and duplicate record IDs fail the whole
observation. Per-process balance spacing respects the documented basic one-per-second
bucket; other clients can still cause 429, which fails rather than retrying.

Coverage is explicitly **primary subaccount / event exchange 0**, unsettled market
positions and the recent live order/fill/settlement data sets. Settlement reads have
no shard filter: all their pages are checked, with other shards excluded locally.
Other subaccounts/exchanges and archived history are unknown. Event aggregates are
not used as an independent ledger. Dollar/count strings stay exact; source times
remain unknown when absent. Retrieved time never replaces source time.

Balances are read at both ends; changed observed cash/value rejects collection.
Matching balances still do not prove an atomic broker snapshot, completeness across
history or fresh exchange state. Output preserves its observation window, coverage,
page hashes and retrieval times and is always ineligible for execution.

A run is staged before HTTP. Completion publishes its entire encrypted observation
atomically, rechecking operator, connection state, account scope and read gate under
an account row lock. Failure appends a sanitized result and retains previous valid
data. An interrupted staged run is visible as `in_progress_or_interrupted`. Reusing
a request UUID returns its state without HTTP; a new explicit read uses a new UUID.
Concurrent requests cannot duplicate a run or fill. Publication order does not let
an older-started run replace a newer-started observation.

Fill economic identity is deduplicated persistently, including exact quantities,
prices, fees and side convention. Conflicting economics for the same fill reject
publication, roll back new evidence and preserve the last valid snapshot. Decimal
formatting and later source-time enrichment do not invent a different fill. Broker
orders are unattributed; nothing is labeled an app fill or a realized strategy return.
Position differences are observations between complete reads, not inferred fills.
A failed/partial read never closes a holding. Latest attempt failure/interruption,
disconnection, or an observation over five minutes old marks retained data stale.

## Commands and dashboard

Defaults remain off in source. Operator activation of native reads uses
`KALSHI_ACCOUNT_READS_ENABLED=true`; it enables no scheduled job or trading path.
Use the same request UUID only when checking/repeating the same logical sync.

```sh
php artisan kalshi:monitor bind --actor=<existing-operator-id> --environment=production --key-id-file=/private/key-id.txt --private-key-file=/private/key.pem
php artisan kalshi:monitor sync --actor=<existing-operator-id> --connection=<id> --request=<uuid>
php artisan kalshi:monitor status --actor=<existing-operator-id> --connection=<id>
php artisan kalshi:monitor disconnect --actor=<existing-operator-id> --connection=<id>
```

`/mcp/kalshi` is authenticated, operator-scoped, read-only and served with no-store.
It makes no broker request on page load. Status/history and local disconnect remain
available with the read gate off. The page does not offer trade or policy controls.
There is no new scheduler, inbound webhook or network tunnel.

`kalshi:monitor note --actor=<id> --connection=<id> --request=<uuid> --note-file=/private/note.json`
stores encrypted immutable decision evidence with recommendation, actual owner
choice, reason, provenance, unknown/known source/occurrence times and execution
outcome separated. The note file must be private. Backdated discussion imports use
`kind=retrospective`. There are no Kalshi signals/intents yet, so signal references
must be empty and execution outcomes cannot claim a fill. Notes never change policy,
credentials, trading permissions or automation. Do not attach equity IDs to Kalshi.

## Persistence and rollout

Forward-only migration `000046` adds connections, staged sync runs, immutable results,
immutable fill evidence and immutable decision records. Payloads/credentials are
encrypted; identity/fingerprint indexes contain hashes. PostgreSQL rejects mutation
of history and binding owner/environment/scope. No backfill or destructive reset.
Only the dedicated test database is used for automated tests.

Source acceptance and actual deployment evidence are recorded separately in the
checklist. Runtime rollout uses a fresh encrypted backup, verified schema owner,
reviewed pending migrations and unchanged existing runtime flags except explicit
Kalshi read activation. Never migrate/reset the operator database through tests.

Next: canonical identity/key-rotation reconciliation, archived history and cash-flow
coverage, qualified real-market data, versioned owner risk policy, demo execution
and failure recovery before a separate production execution boundary. Conditional
promotional credits remain excluded until their account terms are verified. This
monitor does not establish strategy quality or automated trading readiness.

Primary contracts reviewed:
[positions](https://docs.kalshi.com/api-reference/portfolio/get-positions),
[orders](https://docs.kalshi.com/api-reference/orders/get-orders),
[fills](https://docs.kalshi.com/api-reference/portfolio/get-fills),
[settlements](https://docs.kalshi.com/api-reference/portfolio/get-settlements),
[rate limits](https://docs.kalshi.com/getting_started/rate_limits).

## Verified runtime activation

Deployed `ace8158` after the normal encrypted backup and migration review. All four
pending prediction/Kalshi migrations applied; the connection and first complete
scoped observation are persisted under the explicitly supplied existing operator.
Only native Kalshi reads were enabled; prior runtime feature flags and the existing
equity connection count were verified unchanged. The dashboard renders through its
authenticated route and denies unauthenticated access. Exact check counts and
read/deployment times are in the checklist. Owner risk discussion is stored only in
encrypted retrospective decision evidence, with no applied execution policy.

At this checkpoint there was no recurring collector. The subsequent
[scheduled reconciliation increment](KALSHI-SCHEDULED-RECONCILIATION.md), deployed as
`62d3255`, enables five-minute read slots and archive coverage and stores prepared
owner-limit proposals. It supersedes the manual-only limitation, while preserving
all execution prohibitions and explicit historical/identity gaps.
