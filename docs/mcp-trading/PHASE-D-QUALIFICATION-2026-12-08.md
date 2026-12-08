# Phase D external qualification review

Later owner amendment: missing qualification no longer blocks provisional
observational research. The findings below remain unverified; see the
[immutable prospective cohort and retrospective policy](PREDICTION-PROSPECTIVE-RESEARCH.md).
This checkpoint records the earlier review, not the later study activity.

December 7 Central / December 8 UTC, 2026. Review checkpoint **00:19:58 UTC**.
The owner requested continuing from fixture robustness to real source, fee and
settlement qualification. This review used bounded public reads and a read-only
transaction against existing runtime observations. **Qualification remains blocked
by missing external evidence. No runtime state, trading gate or policy changed.**

[Machine-readable public receipts](PHASE-D-QUALIFICATION-2026-12-08.json) retain
response statuses, safe headers, byte hashes and the exact public market response
as base64. Denial bodies are identified by hash only, never accepted as documents.
The review checkpoint is actual local review time. HTTP Date is a server/cache
header, not proof of publication, download time or historical availability.

## Fresh checks and exact remaining gates

| Gate | Verified result | Remaining acceptance evidence |
|---|---|---|
| Original CPI release archive | Official BLS archive request returns **403**, response HTTP Date December 8, 00:08:31 UTC | Permitted original release bytes, correction/vintage review and defensible historical availability |
| Official fee PDF acquisition | Official Kalshi PDF request returns **429**, HTML challenge response, HTTP Date 00:08:47 UTC | Source-authenticated schedule/version and account-specific applicability; the owner-supplied packet remains identified, not newly authenticated |
| Current CPI terms bytes | Native **200**, 41,838 bytes, SHA-256 matches retained terms exactly | Complete governing amendment chain, version applicability and market/rulebook interpretation |
| Current sampled market text | Public **200** for `KXCPI-26DEC-T0.0`, HTTP Date 00:17:35 UTC | Written resolution of the continuing inconsistency with the linked terms |
| Actual fee replay | Fresh stored successful observation contains **zero fills and zero settlements** in its supported scope | Properly sourced actual fills, sufficient per-order sequence/liquidity/rounding evidence and applicable fee version |

The freshly retrieved [CPI terms](https://assets.kalshi.com/contract_terms/CPI.pdf)
have SHA-256
`2cdb3a94c1419e18d0652c47133dd82284a2c153366a7603c03ac0370daf57e6`,
matching the previously archived byte version. This independently rechecks current
public bytes; it does not approve their governing applicability or rewrite earlier
prepared contexts. The PDF server Date was December 7, 16:55:47 UTC, consistent
with a cached response; it is not treated as this review's acquisition time.

The PDF's expiration provision specifies a three-month latest expiration limit.
The current sampled market's secondary text still describes a shutdown extension
through release or six months after shutdown end. Its creation time is September
17, 2026 and latest reported update is November 30. Earlier regulatory filings and
the April 2025 redline do not, by themselves, establish the complete governing
chain for that market. No legal priority between the documents is inferred.
Rulebook paragraph alignment and treatment of fallback/revisions remain open.
See the [prior applicability questions](KALSHI-ACCOUNT-FEE-CONTEXT.md#remaining-contract-applicability-questions).

## Stored account observation inspection

At **00:17:10 UTC**, the inspection verified actual database `postgres`, schema
`mcp_trading`, runtime role `mcp_trading_runtime`, then used an explicit PostgreSQL
**read-only transaction**. It made no authenticated broker request and did not
access/export connection credentials. The latest existing production observation
was successful run **318**, completed **00:15:10.090809 UTC** and recorded
**00:15:10 UTC**. Its encrypted payload fingerprint was verified before inspecting
only scoped counts and coverage metadata.

That observation contains zero retained fills, zero CPI fills and zero settlements.
Its stated coverage is recent primary/event-exchange-0 monitoring, with
`archived_history_complete=false`. These counts are not a full-history assertion,
zero-fee proof, entitlement check, strategy finding or an instruction to trade.
No balances, private fill details or credentials are copied into this report.

There is also a known local evidence limitation: `KalshiRecords` does not retain
`is_taker` in normalized fills, although the [official fills schema](https://docs.kalshi.com/api-reference/portfolio/get-fills.md)
provides it. The [rounding specification](https://docs.kalshi.com/getting_started/fee_rounding.md)
uses a per-order accumulator across maker and taker fills. An observed `fee_cost`
total alone cannot validate that model. Any future retention improvement must be
additive and separately versioned, preserving old immutable economic fingerprints;
missing historical liquidity, ordering or carry cannot be invented or backfilled
as observed fact. No collector/normalization change was made in this review.

## Owner confirmation and provider questions

During this review the owner answered **“No confirmation yet”** when asked whether
Kalshi had supplied the governing-version and account-fee clarification. This is
an evidence status, not a new investment decision or execution authorization.

The following is a concrete draft for the owner/provider; **no message was sent**:

> Please clarify the governing terms for `KXCPI-26DEC`, specifically market
> `KXCPI-26DEC-T0.0`. Its public secondary text contains the six-month shutdown
> extension, while the currently linked CPI PDF has a three-month latest-expiration
> provision. Which complete contract/amendment chain and DCM rulebook version govern
> this market? Please identify effective dates, controlling expiration/fallback and
> revision provisions, and how the PDF's older rulebook references should be read.
>
> For my account opened directly on Kalshi and accessed through the native primary
> account API, which KXCPI maker/taker schedule and effective fee versions apply?
> Please confirm balance precision, per-fill rounding/accumulator behavior and any
> account-specific adjustments, rebates or other applicable charges. Account origin
> and API access are recorded separately from verified fee entitlement.
>
> Which read-only records/export provide a complete ordered fill sequence per order,
> maker/taker classification and sufficient information to reconcile net `fee_cost`,
> rounding rebates and any starting accumulator? If fee components or ordering are
> unavailable, please identify that limitation explicitly.

This draft contains no key, credential, balance or private account identifier.
It does not request a trade, account change or approval change. Actual fee replay
must wait for appropriate existing/future records; no live test order is authorized.

## Verification and stopping point

No application code, schema, dependency or frontend change in this increment.
Composer validation and PHP syntax check of the temporary read-only inspection
passed. Focused guarded PostgreSQL source/fee-context checks passed **36 tests /
194 assertions**, with external clients faked. The prior full regression remains
**1,362 tests / 8,969 assertions, two skips**; it was not repeated for documentation
and read-only evidence checks. The sandbox initially blocked PostgreSQL access;
the approved inspection then completed with no writes.

All earlier source-only Phase D changes remain uncommitted/undeployed, and pending
`000052` is unchanged. No runtime migration, configuration refresh, scheduled-job
resumption, brokerage mutation, AI call, public message or source-control commit.

**Next required input:** permitted original-release evidence with provenance,
Kalshi's governing-version/account-fee clarification, and sufficient actual fill
records when available. Until then, real-data replay/calibration, fee-model replay,
settlement qualification, Phase E acceptance and real-market paper admission remain
open. Additional synthetic results cannot close these gates.
