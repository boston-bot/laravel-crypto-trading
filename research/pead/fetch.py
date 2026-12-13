"""EH-003 downloader: SEC EDGAR bulk files and Alpaca assets and SIP daily bars.

Usage (from the repository root or a worktree):
    python3 -I research/pead/fetch.py sec       # company_tickers.json, submissions.zip, companyfacts.zip
    python3 -I research/pead/fetch.py assets    # Alpaca us_equity assets, status=all
    python3 -I research/pead/fetch.py index     # local: SEC registrant index from submissions.zip
    python3 -I research/pead/fetch.py bars      # Alpaca SIP split-adjusted daily bars for the universe
    python3 -I research/pead/fetch.py bars-raw  # the same bars unadjusted (point-in-time price filters)
    python3 -I research/pead/fetch.py inactive-sample  # 20 random inactive listed symbols (coverage)

Read-only GETs. SEC: User-Agent from SEC_EDGAR_USER_AGENT, at most one request per 150 ms.
Alpaca: keys from ALPACA_KEY / ALPACA_SECRET, at most 100 symbols per request and 100
requests per minute. Credentials come from the main checkout's .env and are never printed.
Downloads are resumable (Range for the SEC zips, per-batch files for bars) and every file
is recorded in MANIFEST.json with URL, bytes, SHA-256 and UTC time.
See docs/mcp-trading/EDGE-HYPOTHESIS-REGISTER.md (EH-003).
"""
import datetime as dt
import json
import os
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import (BAR_END, BAR_START, DATA, MANIFEST, load_json, load_manifest, save_json,  # noqa: E402
                    sha256, submissions_zip)
import universe  # noqa: E402

SEC_FILES = [
    ("company_tickers.json", "https://www.sec.gov/files/company_tickers.json"),
    ("submissions.zip", "https://www.sec.gov/Archives/edgar/daily-index/bulkdata/submissions.zip"),
    ("companyfacts.zip", "https://www.sec.gov/Archives/edgar/daily-index/xbrl/companyfacts.zip"),
]
ALPACA_ASSET_HOSTS = ["https://paper-api.alpaca.markets", "https://api.alpaca.markets"]
ALPACA_DATA = "https://data.alpaca.markets/v2/stocks/bars"
SEC_INTERVAL = 0.15
ALPACA_INTERVAL = 0.6  # 100 requests per minute
_last = {"sec": 0.0, "alpaca": 0.0}


def now():
    return dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


def throttle(kind):
    gap = SEC_INTERVAL if kind == "sec" else ALPACA_INTERVAL
    wait = _last[kind] + gap - time.monotonic()
    if wait > 0:
        time.sleep(wait)
    _last[kind] = time.monotonic()


def record(name, url, extra=None):
    m = load_manifest()
    path = os.path.join(DATA, name)
    entry = {"url": url, "bytes": os.path.getsize(path), "sha256": sha256(path), "retrieved_utc": now()}
    if extra:
        entry.update(extra)
    m["files"][name] = entry
    save_json(MANIFEST, m, indent=1)
    return entry


def sec_headers():
    from common import env
    ua = env("SEC_EDGAR_USER_AGENT")
    if not ua:
        raise SystemExit("STOP: SEC_EDGAR_USER_AGENT is not set in the main checkout's .env")
    return {"User-Agent": ua, "Accept-Encoding": "identity"}


def sec_download(name, url):
    path = os.path.join(DATA, name)
    if os.path.exists(path) and name in load_manifest()["files"]:
        print(f"{name}: already downloaded")
        return
    part = path + ".part"
    for attempt in range(8):
        have = os.path.getsize(part) if os.path.exists(part) else 0
        headers = sec_headers()
        if have:
            headers["Range"] = f"bytes={have}-"
        throttle("sec")
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=headers), timeout=60) as r:
                if have and r.status != 206:
                    have = 0  # server ignored the range: start over
                total = r.headers.get("Content-Length")
                mode = "ab" if have else "wb"
                with open(part, mode) as f:
                    got = have
                    t0 = time.monotonic()
                    while True:
                        chunk = r.read(1 << 20)
                        if not chunk:
                            break
                        f.write(chunk)
                        got += len(chunk)
                        if time.monotonic() - t0 > 30:
                            print(f"{name}: {got / 1e6:.0f} MB", flush=True)
                            t0 = time.monotonic()
                expected = have + int(total) if total else None
                if expected is not None and got != expected:
                    raise IOError(f"short read {got} of {expected}")
            os.replace(part, path)
            e = record(name, url)
            print(f"{name}: {e['bytes']} bytes sha256 {e['sha256'][:12]}")
            return
        except urllib.error.HTTPError as e:
            if e.code == 403:
                raise SystemExit(f"STOP: sec.gov refused {name} with 403")
            if e.code in (429, 500, 502, 503, 504) and attempt < 7:
                time.sleep(2 ** attempt)
                continue
            raise
        except (urllib.error.URLError, TimeoutError, IOError, ConnectionError) as e:
            print(f"{name}: retry after {type(e).__name__}", flush=True)
            time.sleep(min(60, 2 ** attempt))
    raise SystemExit(f"{name}: failed after retries")


def alpaca_headers():
    from common import env
    key, secret = env("ALPACA_KEY"), env("ALPACA_SECRET")
    if not key or not secret:
        raise SystemExit("STOP: ALPACA_KEY or ALPACA_SECRET is not set in the main checkout's .env")
    return {"APCA-API-KEY-ID": key, "APCA-API-SECRET-KEY": secret, "Accept": "application/json"}


def alpaca_get(url, params):
    full = url + "?" + urllib.parse.urlencode(params)
    for attempt in range(8):
        throttle("alpaca")
        try:
            with urllib.request.urlopen(urllib.request.Request(full, headers=alpaca_headers()), timeout=60) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            if e.code in (401, 403):
                raise
            if e.code in (429, 500, 502, 503, 504) and attempt < 7:
                time.sleep(min(60, 2 ** attempt))
                continue
            raise
        except (urllib.error.URLError, TimeoutError, ConnectionError):
            time.sleep(min(60, 2 ** attempt))
    raise SystemExit(f"failed after retries: {url}")


def assets():
    params = {"status": "all", "asset_class": "us_equity"}
    refused = []
    for host in ALPACA_ASSET_HOSTS:
        url = host + "/v2/assets"
        try:
            data = alpaca_get(url, params)
        except urllib.error.HTTPError as e:
            refused.append({"host": host, "status": e.code})
            continue
        save_json(os.path.join(DATA, "alpaca-assets.json"), data)
        e = record("alpaca-assets.json", url + "?" + urllib.parse.urlencode(params),
                   {"host_used": host, "hosts_refused": refused, "assets": len(data)})
        print(f"assets: {len(data)} from {host}; refused {refused}")
        return
    raise SystemExit(f"STOP: every Alpaca assets host refused: {refused}")


def build_index():
    """cik -> entityType, name, tickers, exchanges from every primary submissions file."""
    out = {}
    pat = re.compile(r"CIK(\d{10})\.json$")
    with submissions_zip() as z:
        names = [n for n in z.namelist() if pat.search(n)]
        for i, n in enumerate(names):
            with z.open(n) as f:
                d = json.load(f)
            out[str(int(pat.search(n).group(1)))] = {
                "entityType": d.get("entityType"), "name": d.get("name"),
                "tickers": d.get("tickers") or [], "exchanges": d.get("exchanges") or [],
                "files": [x.get("name") for x in (d.get("filings", {}).get("files") or [])]}
            if i % 100000 == 0:
                print(f"index: {i} of {len(names)}", flush=True)
    save_json(os.path.join(DATA, "sec-index.json"), out)
    print(f"index: {len(out)} registrants")


def bars(adjustment="split", symbols=None, folder="bars"):
    if symbols is None:
        symbols = sorted(set(universe.build()["symbols"]) | {"SPY"})
    out_dir = os.path.join(DATA, folder)
    os.makedirs(out_dir, exist_ok=True)
    batches = [symbols[i:i + 100] for i in range(0, len(symbols), 100)]
    params_base = {"timeframe": "1Day", "start": BAR_START, "end": BAR_END + "T23:59:59Z",
                   "adjustment": adjustment, "feed": "sip", "limit": 10000, "sort": "asc"}
    print(f"bars: {len(symbols)} symbols in {len(batches)} batches", flush=True)
    for b, batch in enumerate(batches):
        name = f"{folder}/batch-{b:04d}.json"
        path = os.path.join(DATA, name)
        if os.path.exists(path):
            continue
        params = dict(params_base, symbols=",".join(batch))
        got, token, pages = {}, None, 0
        while True:
            p = dict(params, page_token=token) if token else params
            try:
                d = alpaca_get(ALPACA_DATA, p)
            except urllib.error.HTTPError as e:
                if e.code == 403:
                    raise SystemExit("STOP: Alpaca refused SIP history (403)")
                raise
            pages += 1
            for sym, rows in (d.get("bars") or {}).items():
                got.setdefault(sym, []).extend(rows)
            token = d.get("next_page_token")
            if not token:
                break
        save_json(path, {"symbols": batch, "pages": pages, "bars": got})
        record(name, ALPACA_DATA + "?" + urllib.parse.urlencode(dict(params_base, symbols=f"<{len(batch)} symbols, see file>")),
               {"pages": pages, "symbols_requested": len(batch), "symbols_with_bars": len(got)})
        if b % 10 == 0:
            print(f"bars: batch {b + 1}/{len(batches)}, {len(got)} of {len(batch)} with bars, {pages} pages", flush=True)
    print("bars: done", flush=True)


def inactive_sample():
    """Split-adjusted bars for 20 inactive listed symbols drawn from all inactive assets
    (not only the CIK-mapped ones), seed 20261212, to measure Alpaca's inactive coverage."""
    import random
    from common import EXCHANGES
    pool = sorted(a["symbol"] for a in load_json("alpaca-assets.json")
                  if a.get("class") == "us_equity" and a.get("exchange") in EXCHANGES
                  and a.get("status") == "inactive" and re.fullmatch(r"[A-Z]{1,5}(\.[A-Z]{1,2})?", a["symbol"]))
    sample = sorted(random.Random(20261212).sample(pool, 20))
    bars(symbols=sample, folder="inactive-sample")
    save_json(os.path.join(DATA, "inactive-sample", "sample.json"), {"pool": len(pool), "seed": 20261212, "symbols": sample})


def main():
    cmd = sys.argv[1] if len(sys.argv) > 1 else ""
    os.makedirs(DATA, exist_ok=True)
    if cmd == "sec":
        for name, url in SEC_FILES:
            sec_download(name, url)
    elif cmd == "assets":
        assets()
    elif cmd == "index":
        build_index()
    elif cmd == "bars":
        bars()
    elif cmd == "bars-raw":
        # Unadjusted closes, for the point-in-time $5 and market-cap filters only.
        bars(adjustment="raw", folder="bars-raw")
    elif cmd == "inactive-sample":
        inactive_sample()
    else:
        raise SystemExit("usage: fetch.py sec|assets|index|bars|bars-raw|inactive-sample")


if __name__ == "__main__":
    main()
