"""Offline research downloader for public Kalshi and Coinbase market data.

Usage (from the repository root):
    python3 -I research/kalshi/fetch.py cpi
    python3 -I research/kalshi/fetch.py btc 2026-09-08 2026-12-07
    python3 -I research/kalshi/fetch.py btc 2025-12-01 2026-09-08 btc15m-round2
    python3 -I research/kalshi/fetch.py coinbase 2026-09-07 2026-12-07

Public, credential-free GETs only. Responses are cached under
storage/app/private/research/kalshi/ and never re-requested once saved.
No account, order, ledger, policy or application state is touched.
See docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import concurrent.futures as cf
import datetime as dt
import json
import os
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
OUT = os.path.join(ROOT, "storage", "app", "private", "research", "kalshi")
KALSHI = "https://external-api.kalshi.com/trade-api/v2"
COINBASE = "https://api.exchange.coinbase.com"
UA = {"User-Agent": "research-client/1.0"}
HISTORICAL_CUTOFF = None  # set from /historical/cutoff

_lock = threading.Lock()
_last = [0.0]
MIN_INTERVAL = 0.12  # about 8 requests per second across threads


def get(url, params=None, attempts=6):
    if params:
        url += "?" + urllib.parse.urlencode(params, doseq=True)
    for attempt in range(attempts):
        with _lock:
            wait = _last[0] + MIN_INTERVAL - time.monotonic()
            if wait > 0:
                time.sleep(wait)
            _last[0] = time.monotonic()
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=UA), timeout=30) as r:
                return json.load(r)
        except urllib.error.HTTPError as e:
            if e.code in (429, 500, 502, 503, 504) and attempt < attempts - 1:
                time.sleep(2 ** attempt)
                continue
            raise
        except (urllib.error.URLError, TimeoutError):
            if attempt < attempts - 1:
                time.sleep(2 ** attempt)
                continue
            raise


def save(path, data):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    tmp = path + ".tmp"
    with open(tmp, "w") as f:
        json.dump(data, f)
    os.replace(tmp, path)


def ts(iso):
    return int(dt.datetime.fromisoformat(iso.replace("Z", "+00:00")).timestamp())


def cutoff():
    global HISTORICAL_CUTOFF
    if HISTORICAL_CUTOFF is None:
        HISTORICAL_CUTOFF = ts(get(f"{KALSHI}/historical/cutoff")["market_settled_ts"])
    return HISTORICAL_CUTOFF


def markets(series, min_close=None, max_close=None):
    """All markets of a series from both the historical and live endpoints."""
    out = {}
    for ep in ("historical/markets", "markets"):
        cur = None
        while True:
            q = {"series_ticker": series, "limit": 1000}
            if ep == "markets":
                q["status"] = "settled"
            if min_close:
                q["min_close_ts"] = min_close
            if max_close:
                q["max_close_ts"] = max_close
            if cur:
                q["cursor"] = cur
            d = get(f"{KALSHI}/{ep}", q)
            for m in d.get("markets", []):
                out[m["ticker"]] = m
            cur = d.get("cursor")
            if not cur or not d.get("markets"):
                break
    return list(out.values())


def candles(series, m, start, end, period):
    ticker = m["ticker"]
    settled = m.get("settlement_ts") or m["close_time"]
    if ts(settled) < cutoff():
        url = f"{KALSHI}/historical/markets/{ticker}/candlesticks"
    else:
        url = f"{KALSHI}/series/{series}/markets/{ticker}/candlesticks"
    return get(url, {"start_ts": start, "end_ts": end, "period_interval": period})


def fetch_candles(series, ms, sub, window, period, workers=4):
    todo = []
    for m in ms:
        path = os.path.join(OUT, sub, m["ticker"] + ".json")
        if not os.path.exists(path):
            todo.append((m, path))
    print(f"{series}: {len(ms)} markets, {len(todo)} candle files to fetch", flush=True)

    def one(item):
        m, path = item
        start, end = window(m)
        try:
            save(path, candles(series, m, start, end, period))
            return None
        except Exception as e:  # record and continue; missing data stays missing
            return f"{m['ticker']}: {e}"

    errors = []
    done = 0
    with cf.ThreadPoolExecutor(workers) as ex:
        for err in ex.map(one, todo):
            done += 1
            if err:
                errors.append(err)
            if done % 250 == 0:
                print(f"  {done}/{len(todo)} ({len(errors)} errors)", flush=True)
    if errors:
        save(os.path.join(OUT, sub + "-errors.json"), errors)
    print(f"done; {len(errors)} errors", flush=True)


def cmd_cpi():
    ms = markets("KXCPI")
    save(os.path.join(OUT, "cpi-markets.json"), ms)
    settled = [m for m in ms if m.get("result") in ("yes", "no")]
    fetch_candles("KXCPI", settled, "cpi-candles",
                  lambda m: (ts(m["close_time"]) - 26 * 3600, ts(m["close_time"])), 60)


def cmd_btc(start, end, name="btc15m"):
    """Market list goes to <name>-markets.json; candle files are shared by ticker."""
    lo, hi = ts(start + "T00:00:00Z"), ts(end + "T00:00:00Z")
    ms = [m for m in markets("KXBTC15M", lo, hi)
          if m.get("result") in ("yes", "no") and lo <= ts(m["close_time"]) < hi]
    save(os.path.join(OUT, f"{name}-markets.json"), ms)
    fetch_candles("KXBTC15M", ms, "btc15m-candles",
                  lambda m: (ts(m["open_time"]), ts(m["close_time"])), 1)


def cmd_coinbase(start, end):
    lo, hi = ts(start + "T00:00:00Z"), ts(end + "T00:00:00Z")
    step = 300 * 60
    out_dir = os.path.join(OUT, "coinbase-btc-usd-1m")
    t = lo
    while t < hi:
        path = os.path.join(out_dir, f"{t}.json")
        if not os.path.exists(path):
            s = dt.datetime.fromtimestamp(t, dt.timezone.utc).isoformat()
            e = dt.datetime.fromtimestamp(min(t + step, hi) - 60, dt.timezone.utc).isoformat()
            save(path, get(f"{COINBASE}/products/BTC-USD/candles", {"granularity": 60, "start": s, "end": e}))
        t += step
    print("coinbase done", flush=True)


if __name__ == "__main__":
    {"cpi": cmd_cpi, "btc": cmd_btc, "coinbase": cmd_coinbase}[sys.argv[1]](*sys.argv[2:])
