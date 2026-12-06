# Kalshi connection setup — read-only preflight

December 6, 2026. The owner requested ChatGPT/Dot research access and eventual
local Laravel automation for an existing Kalshi account. After initially leaving
the connector prepared, the owner installed and authorized it, then explicitly
provided native API credentials for a separate Laravel connection check.

## ChatGPT/Dot MCP

Kalshi's [official MCP announcement](https://alpha.kalshi.com/pro/updates/kalshi-mcp-server)
identifies `https://api.elections.kalshi.com/mcp` for market/portfolio research;
it describes trade placement as a separate user action. This is not the app's
order-execution API. No third-party MCP server was selected.

Connected-app permissions inspection found two authorized Kalshi connections,
**Primary** and **Kalshi**, each with `read::mcp_portfolio`, `read::mcp_alerts` and
`write::mcp_alerts`. These are the owner's installed connections; no duplicate
was created and no permissions were changed. Alert-write scope is present, so the
connection must not be described as having only read scopes. No order scope was
listed. The current chat's tool inventory does not expose Kalshi tools, so an MCP
portfolio tool invocation has not been verified. Authorization and tool availability
are separate checks; do not claim successful MCP portfolio retrieval from consent.
ChatGPT OAuth credentials must never be imported into the Laravel app.

The subsequent [persistent monitoring increment](KALSHI-MONITORING.md) supersedes
this checkpoint's source-only limitations. Its runtime evidence is recorded separately;
the successful preflight alone remains distinct from persistent app activation.

## Native Laravel API preflight

This source increment implements an independently gated, explicit native API check:

```dotenv
KALSHI_ACCOUNT_READS_ENABLED=false
```

`KalshiAccountRead` exposes only the fixed signed GET
`/trade-api/v2/portfolio/balance`, scoped explicitly to primary subaccount `0` and
event exchange `0`. The environment is mandatory and selects a fixed official
production or demo host; there is no production fallback. No arbitrary URL, method,
order, transfer, credential-creation, scheduler or execution-activation surface exists.
This is read-access preflight, not a connected portfolio monitor or trading engine.

The app uses an operator-provided native API key, independently of the ChatGPT
MCP connection. `KalshiSigner` validates an unencrypted Ed25519 or
2048/3072/4096-bit RSA PEM, then signs timestamp + `GET` + fixed path. Ed25519
signs the raw message without a prehash; RSA uses native PHP RSA-PSS/SHA-256. Query
parameters are excluded from the signature. PHP 8.5 signing support is required only
for this feature; other project PHP requirements/dependencies are unchanged.
The native signature's decoded PSS structure is checked for the required 32-byte
salt, so a platform default that changes the signing contract fails closed.
No custom RSA implementation, private-key subprocess/file copy or new dependency.

Requests use HTTPS, fixed hosts/parameters, bounded response size/timeouts and
no cookies/redirects/retries. Auth failures, 429, transport failures, oversized or
unreviewed responses produce sanitized errors without chained exceptions or raw
response text. Sensitive method parameters hide credential material in PHP traces.
Dollar strings are preserved through `ExactJsonNumbers` and exact validation;
legacy cent fields are not silently substituted. Missing portfolio value/source
update time remains unknown. An old update time is not relabeled as retrieval.

Successful output reports the balance observation's source/retrieval times, hash,
environment and limited coverage. It always reports `execution_authorization=false`
and `automated_trading_enabled=false`. It does not establish a canonical broker
account ID, trading eligibility, complete holdings/open orders, or spendable
promotional-credit terms. It cannot apply a risk policy or authorize orders.

## Owner-provided files and command

Create/manage native API keys through Kalshi's normal owner-operated account
security workflow. Keep private key contents out of chat and repository files.
The app never searches downloads, password managers or browser/Codex sessions for
credentials. Supply paths explicitly after saving the key ID and PEM locally.
Use owner-only permissions (`chmod 600` on each file) and regular files, not symlinks.
Only file paths appear in the command; no secret values belong in shell arguments.

After explicit operator configuration of the read-only gate, the authorized local
operator can run:

```sh
php artisan kalshi:check-connection --actor=<operator-id> --environment=demo --key-id-file=/absolute/private/key-id.txt --private-key-file=/absolute/private/key.pem
```

Use `--environment=production` only for an explicitly intended production **read**.
Demo and production have separate credentials. The command requires an existing
`operate-finances` operator, validates scope/environment before opening files,
refuses group/world-readable or non-owned files, makes one GET and prints a bounded
normalized balance result. It does not save credentials, cache financial data,
create accounts, migrate a database or modify any feature flag. Missing credentials
mean the actual account-read acceptance check is blocked, not presumed successful.

Primary references reviewed:
[authentication/signing](https://docs.kalshi.com/getting_started/quick_start_authenticated_requests),
[balance schema and scope](https://docs.kalshi.com/api-reference/portfolio/get-balance),
[demo environment](https://docs.kalshi.com/getting_started/demo_env),
[PHP native signing](https://www.php.net/manual/en/function.openssl-sign.php).
The timestamp/method/path and RSA-PSS contract are pinned to these documented reads;
the authorized live read used only the explicitly owner-provided native key.

## Private owner decisions and activation

The owner supplied a capital/risk instruction in chat. It is not hardcoded into
source, copied into public documentation, or applied to the synthetic $100 policy.
Actual account-scoped encrypted decision tracing and policy application must wait
for verified native account binding. Do not fabricate a Robinhood scope or attach
a Kalshi decision to its equity connection. Preserve recommendation versus owner
choice and keep the proposed policy distinct from execution activation.

Promotional credits are conditional account data, not assumed cash or an entry
signal. Verify their actual availability/restrictions before any policy includes
them. Completion of this preflight or a successful MCP connection cannot activate
orders or override data/risk gates. Scheduled strategy text remains untrusted input.

## Verification and remaining work

Synthetic ephemeral RSA/Ed25519 keys and HTTP fakes cover raw Ed25519 signing,
PSS verification/salt size,
exact signing path without query parameters, fixed environment/scope, decimal and
source-time validation, unknown fields, 401/403/429/5xx/redirect failures, disabled
operation, private file permissions, symlink refusal and operator authorization.
No actual user credential or private broker response is in fixtures or logs.
Final test counts and regression limitations are in the development checklist.

No migration/backfill or frontend asset change was needed. Existing prediction
milestones and unrelated math-skill files are preserved. No source was deployed,
no runtime flags changed, no account funded and no financial mutation performed.

The owner-provided key is Ed25519. Its supplied local file was tightened to owner-only
permissions, and an explicitly authorized production balance GET succeeded on
December 6, 2026 at 21:05:03 UTC. No credential, private response or account amount
is recorded in source. The bounded check verified native authentication and balance
schema only; it did not establish a broker account identity or execution permission.
The read flag was enabled only in that check's process, not persisted.

The source checkout has no configured local operator mapping. The guarded CLI's
operator acceptance check remains blocked pending configuration of an existing
owner operator. No user identity or authorization was fabricated. The separately
authorized native GET is not evidence that app operator binding is complete.

Portfolio/order/fill reconciliation, encrypted account binding and decision history,
versioned owner risk policy, real-data qualification, a venue execution boundary,
demo execution/fault drills, explicit production activation and recovery controls
remain future work. Automated Kalshi trading is **not implemented or running**.
The read-only preflight is the first bounded onboarding increment, not completion
of the requested automation. The prediction fixture simulator remains separate.
