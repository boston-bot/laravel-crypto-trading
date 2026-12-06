# Scheduled Kalshi reads, archive observations and prepared limits

December 6, 2026. This increment extends the existing native monitor. It adds no
order gateway, demo/live execution, strategy selection, automatic funding, ChatGPT
callback or paid model loop. Native credentials remain encrypted and separate from
ChatGPT's OAuth connector. No existing Robinhood setting or schedule is changed.

## Read schedule

Source defaults remain disabled:

```dotenv
KALSHI_ACCOUNT_READS_ENABLED=false
KALSHI_SCHEDULED_READS_ENABLED=false
KALSHI_HISTORY_READS_ENABLED=false
```

With both account and scheduled reads explicitly enabled, the existing Laravel/Mac
scheduler registers `kalshi:reconcile --once` every five minutes, in a background
process, with a two-minute overlap lock. Registration is before the legacy-crypto
schedule guard: no legacy schedule must be enabled to collect Kalshi observations.
The Mac scheduler must already preserve background children, as documented in the
existing native scheduler lifetime correction. No new LaunchAgent or worker queue.

The reconciler selects bound native connections owned by currently authorized local
operators. Each connection/current UTC five-minute slot has a stable UUID. Repeating
a slot observes its staged/result state without another HTTP attempt. An unavailable
slot is not retried; a later slot makes a new observation. Past slots are never
backfilled with invented reads. Output contains counts only, never balances, keys,
orders, source text or policy values. A global work deadline bounds multi-account
loops; remaining connections are skipped rather than extending indefinitely.

Staging now serializes new requests per connection and refuses another new read
while an unfinished attempt is less than two minutes old. This covers manual versus
scheduled reads as well as two schedulers. After an interrupted attempt ages out, a
new request can read again; it does not manufacture a result for the old attempt.
An old process cannot replace a newer observation because reports order by staged
run ID. Publication rechecks the database binding/owner and the process-loaded operator/read
configuration. Configuration changes take effect for newly started commands.

Disabling scheduled reads prevents future slots without revoking the key. Disabling
account reads blocks collection. Local disconnect still erases stored credentials.
An in-flight read may finish under its loaded configuration after a read flag is
disabled. Database disconnection, which is rechecked under lock, denies publication. None of these
controls submit, cancel or resume an order.

## Archive coverage

History reads require their separate gate. Current positions stay **unsettled**;
settled live positions and archived positions are collected separately so history
can never create a held position. The fixed GET allowlist adds:

- `/historical/cutoff` before and after archive collection;
- `/portfolio/positions?settlement_status=settled&subaccount=0`;
- `/historical/positions`, `/historical/orders`, `/historical/fills`, each primary
  subaccount only, with all pages checked and event-exchange-0 rows retained.

These historical endpoints have no exchange filter. Their returned shard IDs are
validated before other shards are excluded locally. Invalid scope is unknown, not
an empty account. Records use the same exact-decimal/source-time normalizer as
current reads. Bounds remain ten pages of 100 rows per resource, one MiB per response,
and a 30-second work deadline checked between requests; an in-flight request may
add up to its ten-second timeout (plus bounded balance spacing). A failed required
archive page fails publication of the combined observation and retains the last
complete snapshot. A changed cutoff similarly rejects publication. No retry loop.

Live settled positions are read before archived positions to follow the documented
handoff direction. Identical overlap is deduplicated by ticker; combined orders by
order ID; fills by fill ID. Conflicting economics reject the observation. Equivalent
decimal formatting and source-time enrichment do not create new fills. Persistent
fill evidence now includes the deduplicated live/archive union. Observed broker
user IDs must be consistent across both order datasets and previous observations.

`archive_pages_complete=true` proves traversal of the selected bounded datasets,
not an atomic point-in-time history. Archive handoff uncertainty remains explicit,
so `archived_history_complete` stays false. Other subaccounts/exchanges, cash-flow
history and promotional-credit terms remain unknown. Archived positions do not
provide the same detailed settlement records as the live settlements endpoint;
those missing settlement details are not fabricated. There is no historical P&L
claim or performance benchmark. The dashboard shows archive counts and these gaps.

## Prepared owner policy

Additive forward-only migration `000047` creates `kalshi_policy_versions`: encrypted
payload, owner/connection/decision/source-observation references, version and request
uniqueness, and the existing immutable PostgreSQL history trigger. No backfill.
Concurrent preparation is serialized on the connection; a caller must supply the
current base version. Reusing a request with changed content is refused.

`kalshi:monitor prepare-policy --actor=<id> --connection=<id> --request=<uuid> --base=<version-or-0> --decision=<owned-note-id> --policy-file=/private/limits.json`
accepts a private regular owner-only file containing quoted exact-decimal `capital`,
`event_loss_cap`, `daily_loss_cap`, `total_loss_cap`, and these strict booleans:
`fees_included=true`, `conditional_bonus_included=false`,
`new_deposits_auto_increase_limits=false`. Every cap must be positive and no larger
than capital. Capital cannot exceed cash in the latest successful observation,
which must be no more than five minutes old. Failed/latest-interrupted reads do
not qualify. A decision from a different connection or actor cannot supply context.

Money values and owner choices are stored privately, never copied into repository
configuration. The frozen proposal specifies USD, primary/event exchange 0, the
owner's America/Chicago daily-loss boundary, refusal on unknown fees/loss state,
and refusal of entries on unattributed activity. It remains `prepared_only` and
`execution_authorized=false`. There is no apply/activation action, order pathway
or submission check in this increment. These are proposed future boundary rules,
not evidence of a functioning risk engine. A note or dashboard view cannot activate
them. Fresh observed cash is a preparation ceiling, not proof of spendable funds,
complete account identity or strategy eligibility. Conditional bonuses remain excluded.

## Rollout and acceptance

Use the existing verified encrypted backup, owner migration review/deployment, and
private runtime config backup/cache procedure. Enable only the new scheduled/history
read flags; preserve existing native read activation and all equity/crypto policies,
flags, credentials and schedules. Verify a real scheduler-produced read slot, retained
history, strict scope, dashboard privacy and proposed policy status. No live brokerage
mutation is an acceptance test. Exact source checks and runtime evidence are in the
checklist. Rollback disables the new read flags and retains immutable observations
and proposed policy history; never delete/reset history or replay old runs.

Next: broader identity/cash-flow reconciliation and qualified real-market data,
then a separately bounded demo execution milestone using shared deterministic rules
and accounting. Production order execution is still a later, separately activated
boundary. No entry eligibility or profitability is established by this increment.

Primary contracts: [archive handoff and coverage](https://docs.kalshi.com/getting_started/historical_data),
[historical fills](https://docs.kalshi.com/api-reference/historical/get-historical-fills),
[historical orders](https://docs.kalshi.com/api-reference/historical/get-historical-orders),
[historical positions](https://docs.kalshi.com/api-reference/historical/get-historical-positions),
[cutoffs](https://docs.kalshi.com/api-reference/historical/get-historical-cutoff-timestamps).

## Verified runtime rollout

Deployed `62d3255`, applied migration `000047` through the verified schema owner
after the normal encrypted backup, and enabled only scheduled/history reads in the
private runtime configuration. Existing native reads and all captured prior runtime
feature flags were preserved. The native Mac scheduler launched the new background
command at 21:55:12 UTC on December 6, and run 2 completed at 21:55:14.584720 UTC
with its deterministic scheduled-slot UUID and archive pages complete. No manual
scheduler run or broker mutation was used as a test. One successful slot is observed;
no uninterrupted-uptime or complete historical-coverage claim is made.

Prepared encrypted owner policy 1/version 1 against that fresh observation, linked
to original owner decision 1. The current phase instruction is separately recorded
as encrypted owner note 2. Actual owner amounts remain private. Policy status stays
`prepared_only`, execution authorization stays false, and the canonical broker user
identity remains unobserved for this empty order history. Dashboard rendering and
readiness returned 200; unauthenticated access redirected to login. Test counts,
backup evidence and the known unrelated full-suite failure are in the checklist.
