# Bounded authenticated Kalshi stream evidence

Deployment follow-up: **`6c8cb20`**, migration `000049` batch **30**, verified by
**2026-12-07 04:02 UTC**. Encrypted backup/restore passed (135 tables / 1,056,046
rows); readiness/privacy, empty encrypted tables, immutable triggers, runtime grants
and private cache passed. All 53 prior flags and the runtime environment were
preserved. **Native stream, prediction research/observations/paper remain off.**
No persisted operator capture or trading activation occurred.
[Actual rollout detail](DEVELOPMENT-CHECKLIST.md#kalshi-authenticated-stream-capture-december-6-central--december-7-utc).

December 6 Central / December 7 UTC, 2026. This increment adds manual authenticated
CPI snapshot capture, using the application's existing encrypted native binding.
It introduces no strategy, paper/live order path, subscription schedule, callback,
account permission change or paid model call. Source defaults remain disabled.

## Read boundary and scope

`kalshi:stream` requires an existing authorized local operator, their bound native
production connection and 1–75 distinct owned production CPI discovery snapshots.
Each selected snapshot's source/rule hashes and explicit event-exchange-0 provenance
must validate. Demo bindings cannot be mapped to production discovery records.
The frozen inputs identify the environment, native connection, exact snapshots,
parameter/version identity and the fact that a key binding is not canonical broker
account identity. No credential is copied from a ChatGPT or browser session.

Required gates are research, market observations, native account reads and the new
`KALSHI_MARKET_STREAM_READS_ENABLED=false`. The stream flag is boolean; the transport
clock allowance is an integer in 0–250 ms, default 250. No runtime setting is changed
by the capture command. Existing monitoring/schedules and execution controls are
independent and unchanged.

`KalshiSigner::websocketHeaders()` signs only `GET /trade-api/ws/v2`, using the
existing native Ed25519/RSA-PSS implementation. REST signing still rejects that
path. `AmpKalshiStreamClient` permits only fixed production/demo `wss` hosts and a
literal `subscribe` command for `orderbook_delta`, with selected CPI tickers and
`update_interval_ms=0`. No arbitrary URLs, channels, methods, order operations or
caller-selected broker messages are exposed. Protocol ping/pong and close are
handled by the WebSocket library. There is no reconnect or resubscribe loop.

The maintained AMPHP client is locked at **2.0.2**, with 18 new transitive packages.
No existing locked version changed. Retry, redirect and WebSocket compression
defaults are explicitly disabled. The session has a 25-second cancellation deadline,
five-second connection/TLS limits, a 16-KiB handshake-header bound, at most 256
messages, one MiB per message and four MiB total wire payload, followed by bounded
close. Connect, receive, buffer and subscription-send waits share cancellation.
No frame is accepted from a binary message. Native sockets are explicitly refused
in the testing environment; automated tests substitute a fake client.

## Validation and time semantics

The collector requires one matching subscription acknowledgement and then snapshots
or deltas on its subscription ID. After the first data message, sequence numbers
must be contiguous. A delta requires an earlier snapshot of that market. Market
UUIDs cannot change or identify two tickers within the same capture. Exchange clocks
are compared per market, never between markets or across captures: deltas must
follow the snapshot clock, equal-clock deltas may occur, and a regression rejects
the run. A replacement snapshot replaces all prior levels, including with empty
depth when determination removes a market from the subscription.

All decimal lexemes pass through the existing exact JSON decoder and PHP decimal
math. Snapshot levels and delta prices use the stored contract's grid; quantities
use at most two decimals. Deltas update exact quantities, zero removes a level,
negative depth is rejected. Final bids/derived opposite-outcome asks use the shared
normalizer; locked/crossed final books cannot publish. Each requested market needs
a snapshot. Missing, malformed, over-bound, interrupted or gap-containing input
rejects the whole capture, and a rejected parser instance cannot resume.

Three different time concepts remain separate:

- `server_sent_at` is the envelope publication timestamp, not the source quote time;
- `last_exchange_event_at` is a delta's own timestamp, not the completeness time of
  every level in the book; snapshot replacements reset it to unknown;
- `received_at` is the application's actual local receipt time, retained with
  microseconds. It is never substituted for a missing source timestamp.

Exchange clocks and sequences are also retained. Messages older than the bounded
publication-age threshold fail. The initial native preflight reached the broker,
but strict zero-future-time validation rejected a measured **48 ms** server/local
clock offset. The explicit transport-only allowance now retains signed
`server_sent_minus_receipt_ms` and labels a slightly future send time
`ahead_within_transport_allowance`. It never clamps the offset to zero, changes the
machine clock, or makes a quote fresh. Future timestamps beyond the bound still
fail, and zero allowance restores strict behavior. This is a monitored transport
assumption, frozen in each capture's inputs, not an execution policy exemption.

Every normalized book's quote `source_at` remains null. Quote-source-time, semantic
rule/fee review, vintage and calibration blockers remain in place. Every capture
states `eligible_for_paper=false` and `execution_authorized=false`. These records
are not consumed by forecasts, fills or order boundaries. Empty depth is unknown;
it is not proof of market availability or a zero-valued position.

## Private persistence and recovery

Forward-only additive migration `000049` creates `kalshi_stream_requests` and
`kalshi_stream_results`. Requests are staged before connecting, with encrypted
input manifests, user/native-connection scope, normalized UUID and fingerprint.
Successful results encrypt the full normalized capture and original wire messages,
including any private own-order annotations that the book feed may contain.
Message hashes and local receipts preserve exact provenance. No key, signature or
handshake headers are included in the result. CLI output contains only counts,
fixed status and the unknown quote time; raw annotations never reach console logs.

PostgreSQL rejects updates/deletes of both tables and enforces a unique terminal
result. Actor/connection locks serialize claims. Same UUID/inputs returns the
original outcome; changed inputs or another scope are refused. A recent unfinished
request prevents another persisted capture on the connection. After one minute an
operator may explicitly make a new request; the old UUID remains pending and is
never automatically replayed. Dry runs make no request/result writes and do not
claim a persistent connection slot.

Publication rechecks current operator authorization, the bound connection and
unchanged encrypted credentials under lock. Process-loaded gates are rechecked;
as with existing account reads, an external configuration edit takes effect for
new processes. Local disconnection prevents publication. Failures retain only the
fixed unavailable category, with no partial book, credentials or provider diagnostics.
`--show` reads owned retained evidence without a network connection or credentials,
even after gates are disabled or the connection is disconnected. Ciphertext and
input/result fingerprints are checked on review. Lost-process runs remain explicit.

There is no backfill, policy application, automatic retry or destructive rollback.
Rollback disables the new flag and preserves the encrypted evidence and APP_KEY.
Only the dedicated test schema was migrated during initial source verification;
the later operator deployment is recorded above. No backfill was needed.

## Commands

After separately reviewed deployment and explicit read configuration:

```sh
php artisan kalshi:stream --actor=<id> --connection=<id> --request=<uuid> --snapshot=<id> --snapshot=<id> --dry-run
php artisan kalshi:stream --actor=<id> --connection=<id> --request=<uuid> --snapshot=<id> --snapshot=<id>
php artisan kalshi:stream --actor=<id> --connection=<id> --request=<uuid> --show
```

`--show` cannot be combined with capture inputs or `--dry-run`. A previously claimed
UUID returns its stored outcome even when supplied to a dry-run capture. Use a new
UUID only for a new present-time observation, never to manufacture a past record.
No scheduler or worker needs starting for this manual path.

## Verification and remaining work

Fake-client tests cover signed paths for both key types, source/receipt separation,
exact interleaved deltas, per-market clock behavior, source/sequence/UUID conflicts,
snapshot replacement, zero/negative depth, rejected-stream poisoning, message/byte
bounds, private annotation encryption, scope/demo exclusion, disabled/dry-run/review,
clock allowance/strict rollback, interrupted requests and publication revocation.
Three PostgreSQL workers claim one native connection and one immutable result;
schema placement, trigger protection and forward-only redeployment are verified.
Final targeted PostgreSQL: **214 tests / 1,158 assertions passed**; SQLite prediction/
unit tests: **207 / 956 passed**. Final full serial PostgreSQL: **1,152 / 7,740**, one
pre-existing console action-allowlist failure (`mcp.live.decision`) and one skip.
Composer validation/platform, Pint and diff checks passed. Audit limitations are
recorded below. Exact commands are in the development checklist.

An explicit candidate-source preflight using the existing app-owned runtime binding
passed at **2026-12-07 03:40:31 UTC**: two CPI books, three messages, **2,254 wire
bytes**. Server-send timestamps were `03:40:31.009000Z`; local receipts were
`03:40:30.964340Z` and `03:40:30.958674Z`, retained independently. Quote source time
remained null. This one-shot preflight wrote no database record, cached no setting
and exported no credential; the stream flag was enabled only in that process.
It is not a deployed persisted capture or evidence of sustained availability.

Composer audit reports **34 advisories in eight pre-existing packages**, including
the pinned Laravel/MCP/Symfony dependencies. No new dependency is listed and no
existing version changed. The audit does **not** pass; remediation remains separate
from this milestone's instruction against an unrelated framework upgrade.

Primary contracts: [authentication/hosts](https://docs.kalshi.com/getting_started/quick_start_websockets),
[snapshot, sequence, clock and delta semantics](https://docs.kalshi.com/websockets/orderbook-updates),
and [AMPHP client](https://amphp.org/websocket-client). The installed library's
retry/redirect, parser-limit and cancellation APIs were inspected locally.

Next: hash-bound contract and fee-document review, then vintage-safe evidence and
calibration before real-market paper eligibility. Canonical account identity,
cash-flow completeness and separately bounded demo/production execution remain
independent gates. No new trading authorization follows from this capture.
