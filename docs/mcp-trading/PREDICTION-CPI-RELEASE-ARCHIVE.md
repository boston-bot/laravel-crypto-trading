# Phase D: official CPI release archive candidates

December 7, 2026. **Source only, default off, not deployed.** This increment adds
manual, bounded acquisition of official BLS CPI archived news releases, exact-byte
retention and strict headline candidate extraction. It does not qualify original
release vintages, backdate local availability, modify frozen experiments or enable
paper entries. [Phase D replay and remaining work](PREDICTION-MARKETS-PHASE-D.md).

## Source review and actual native outcome

The [official CPI archive](https://www.bls.gov/bls/news-release/cpi.htm) lists dated
releases and warns that later releases may revise the archived figures. The
[seasonal-adjustment explanation](https://www.bls.gov/cpi/seasonal-adjustment/)
describes annual revisions. Consequently, current API indexes and later reports'
prior-month figures cannot reconstruct the target month's original headline.

Official public pages inspected through the research browser included
[January 2025](https://www.bls.gov/news.release/archives/cpi_02122025.htm),
[January 2024](https://www.bls.gov/news.release/archives/cpi_02132024.htm),
[March 2025](https://www.bls.gov/news.release/archives/cpi_04102025.htm), and
[July 2022](https://www.bls.gov/news.release/archives/cpi_08102022.htm).
They support the reviewed headline wording and source-declared 08:30 Eastern
embargo fields. These browser-rendered pages are research evidence, not native
exact-byte archives or proof of when this application originally received data.

BLS [copyright information](https://www.bls.gov/bls/linksite.htm) places its
published material in the public domain except previously copyrighted photos and
illustrations and requests attribution. The collector retains HTML text with its
official source URI; it does not download images or make any market-data licensing
claim about venue quotes, historical books or third-party forecasts.

**Native acceptance remains blocked.** The first sandboxed request failed DNS;
the approved direct request to
`https://www.bls.gov/news.release/archives/cpi_02122025.htm` returned **HTTP 403**.
Response Date: **2026-12-07 19:57:39 UTC**. The 1,325-byte response is an access
denial, SHA-256
`91dbad2306cc75f8460bcf1ff026f03a3fe076f5b0b10a63ca249b2ca25888e1`.
This hash identifies the denial response, never a CPI release or approved source
profile. No native source document was accepted, no operator database write was
made, and no alternate-host retry was attempted. Successful native acquisition
**and parsing of complete official HTML** are unverified acceptance checks.

## Implemented boundary

- `CpiReleaseHttp`: only HTTPS `www.bls.gov/news.release/archives/cpi_MMDDYYYY.htm`,
  with explicit valid release dates from 2020 onward, never future dates. At most
  twelve unique dates per request, deterministic date ordering, no supplied URLs,
  credentials, redirects, cookies or automatic retries. Fifteen-second timeout,
  2 MiB response/progress bound, HTTP 200 and HTML/UTF-8 only; partial responses
  and Content-Range are rejected. Denials/rate limits stop the packet.
- `CpiReleaseParser`: pure candidate extraction from one complete preformatted
  release block in complete HTML. Exact source date, weekday, release-number year,
  08:30 ET time and previous reference month must agree. America/New_York converts
  both standard and daylight time to UTC. Reviewed increase/decrease/unchanged
  headline forms produce exact quoted monthly-percent values. It never derives
  a value from prior-month prose, tables, annual rates or the current CPI API.
- `CpiReleaseArchive`: user-scoped immutable read claims/results and exact document
  bytes using existing `pm_data_requests`, `pm_data_results` and `pm_documents`.
  New gate `PREDICTION_MARKETS_CPI_RELEASE_ARCHIVES_ENABLED=false`; main research
  and observation gates must also be open. No replay/paper gate is enabled.
- `prediction:release-archive`: manual `collect`/`show`, authorized actor and UUID,
  repeated `--date` options, dry run and scoped offline integrity review.

Parser schema checks are exercised with explicitly **invented test HTML**. The
native HTML structure has not been verified because of the 403. Unexpected layouts,
ambiguity, malformed dates, unsupported wording, correction/reissue notices, entity
declarations, missing closing markup and future capture times reject parsing.
DOM parsing forbids network access. Text and links cannot choose another endpoint
or grant application authority. A parsed headline is still only a candidate;
absence of a recognized correction notice does not prove unchanged original bytes.

## Timestamp and qualification semantics

Each candidate separates:

| Field | Meaning |
|---|---|
| `source_declared_release_at` | Parsed source embargo/publication declaration, converted from Eastern time |
| `retrieved_at` | Actual application retrieval time, with microseconds |
| `available_at` | Same actual retrieval time; never backdated from the declaration |
| `historical_available_at` | Null; historical delivery has not been established |
| `vintage` | `archived_release_candidate`, never automatically `initial` |
| `original_release_bytes_verified` | False; current archive bytes alone do not prove the original release |
| `historical_replay_qualified` | False; no candidate-to-replay promotion path exists |

Candidates and top-level results also retain `eligible_for_paper=false` and
`execution_authorized=false`. The existing synthetic replay validator is unchanged
and does not accept these candidates. No forecast, score, cash, settlement, trading
signal or order is generated. The source embargo declaration is useful provenance,
but does not prove successful public delivery at precisely that time, unchanged
content since publication or governing contract applicability.

## Persistence and restart behavior

All dates and the fixed source map are frozen in an immutable request before HTTP.
The parser version is recorded. Same UUID/same inputs returns its original result,
including a rejected result, without another request. Changed inputs cannot reuse
that UUID. An interrupted claim without a result remains `pending_or_interrupted`;
review it and deliberately use a new UUID for another read. There is no automatic
resume, overwrite or hidden network replay.

The entire packet is read and parsed before publishing document rows. One failure
keeps all document rows from that request absent; only a sanitized rejected result
is retained. Authorization and gates are checked before reads and at publication.
A user row lock serializes publication/deduplication. Identical content shares one
immutable byte record with distinct retrieval receipts; changed bytes at the same
URI create another unqualified version. PostgreSQL rejects updates/deletes.

Offline `show` requires the authorized owner but no open read gate or network. It
verifies request/result hashes, input binding, byte hash/count, source URI/resource,
ownership and receipt/document times against publication. A concurrent earlier
receipt may publish after another reader introduced the same bytes; both times
must precede publication, without inventing a different retrieval sequence.

## Commands and deployment impact

After a separately reviewed deployment and deliberate research/read configuration:

```sh
php artisan prediction:release-archive collect --actor=<id> --request=<uuid> --date=2025-02-12 --dry-run
php artisan prediction:release-archive collect --actor=<id> --request=<uuid> --date=2025-02-12 --date=2025-04-10
php artisan prediction:release-archive show --actor=<id> --request=<uuid>
```

A dry run reads/parses but writes no claim, result or document. A rejection returns
a sanitized reason and command failure; 403 and 429 have separate reason codes.
`show` forbids new dates and dry-run flags. Closing the new gate stops collection
while retaining history and offline review. No scheduler or worker is added.

**No new migration or backfill in this increment.** It uses the already deployed
observation/document schema. The preceding fixture-replay source's pending
`000052` migration remains separate and was applied only in the guarded test
database. No runtime migration, deployment, private configuration change,
credential access, broker read or write, account policy change or LLM call occurred.
Use the existing operator backup/restore, migration-review and deployment process
for any later rollout; preserve all current runtime gates.

## Verification and next Phase D work

Unit/feature tests cover quoted positive/negative/zero values, DST, source identity,
threshold-independent extraction, ambiguous/truncated/corrected content, invalid
dates, byte bounds, 403/429/redirect/partial/timeout behavior, no retries, sanitized
errors, atomic packet rejection, closed/invalid gates, authorization loss, duplicate
requests, interrupted claims, changed bytes, dry run, CLI and scoped offline reads.
Three fake-client PostgreSQL workers verify same-request deduplication, distinct
read receipts, exact bytes, immutable triggers and unqualified timestamps.

Focused PostgreSQL **363 tests / 1,705 assertions**, one SQLite-only fixture skip;
focused new SQLite tests **52 / 196 pass**. Composer validation/platform, targeted
Pint and whitespace checks pass. Broader SQLite prediction/unit checks pass
**357 tests / 1,601 assertions**. Full PostgreSQL regression passes **1,307 tests /
8,556 assertions, two skips, zero failures/errors**, using a test-process-only
256 MiB limit. No frontend source changed, so no frontend build was needed.

Next source gate: a successful permitted native archive read with exact-byte/parser
review, followed by original-release/correction and historical-availability
qualification under an explicit versioned research methodology. Until then, no real
vintage dataset or historical forecast score is claimed. [Log loss and frozen
calibration](PREDICTION-FORECAST-CALIBRATION.md) now have a fixture-only v2 path;
event-grouped uncertainty and qualified real-data evaluation remain Phase D work. Real-market paper
admission, actual fees and governing settlement terms remain open.
