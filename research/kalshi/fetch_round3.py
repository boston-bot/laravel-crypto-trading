"""Round 3 downloads: KXBTCD ladder, city high-temperature markets, archived forecasts.

Usage (repository root):
    python3 -I research/kalshi/fetch_round3.py forecasts
    python3 -I research/kalshi/fetch_round3.py weather
    python3 -I research/kalshi/fetch_round3.py ladder

Public, credential-free GETs only; cached under storage/app/private/research/kalshi/.
See "Round 3 pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import datetime as dt
import json
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fetch  # noqa: E402
from fetch import KALSHI, OUT, fetch_candles, get, save, ts  # noqa: E402

# Settlement stations (NWS daily climate report sites) and local standard time offsets.
CITIES = {
    "KXHIGHNY": ("Central Park", 40.7789, -73.9692, -5),
    "KXHIGHCHI": ("Chicago Midway", 41.7842, -87.7553, -6),
    "KXHIGHMIA": ("Miami Intl", 25.7881, -80.3169, -5),
    "KXHIGHAUS": ("Austin-Bergstrom", 30.1831, -97.6799, -6),
    "KXHIGHDEN": ("Denver Intl", 39.8466, -104.6562, -7),
    "KXHIGHPHIL": ("Philadelphia Intl", 39.8733, -75.2268, -5),
    "KXHIGHLAX": ("LAX", 33.9381, -118.3889, -8),
}
MODELS = ("gfs_seamless", "ecmwf_ifs025")
FIRST_DAY, LAST_DAY = "2025-01-06", "2026-12-06"
KEEP = ("ticker", "event_ticker", "open_time", "close_time", "settlement_ts", "strike_type", "floor_strike",
        "cap_strike", "result", "expiration_value")


def slim(m):
    return {k: m.get(k) for k in KEEP}


def cmd_forecasts():
    for series, (_name, lat, lon, _off) in CITIES.items():
        for model in MODELS:
            path = os.path.join(OUT, "forecasts", f"{series}-{model}.json")
            if os.path.exists(path):
                continue
            save(path, get("https://previous-runs-api.open-meteo.com/v1/forecast", {
                "latitude": lat, "longitude": lon, "models": model, "timezone": "GMT",
                "hourly": "temperature_2m_previous_day1,temperature_2m_previous_day2",
                "temperature_unit": "fahrenheit", "start_date": "2025-01-05", "end_date": "2026-12-07"}))
            print("forecast", series, model, flush=True)


def target_day(m):
    # Event tickers carry YYMONDD, e.g. KXHIGHNY-26DEC06 (one relisted 2024 event: HIGHCHI-2-24FEB28).
    part = next(p for p in m["event_ticker"].split("-")[1:] if re.fullmatch(r"\d{2}[A-Z]{3}\d{2}", p))
    return dt.datetime.strptime(part, "%y%b%d").date().isoformat()


def cmd_weather():
    for series in CITIES:
        listing = os.path.join(OUT, f"weather-{series}-markets.json")
        if os.path.exists(listing):
            ms = json.load(open(listing))
        else:
            ms = [slim(m) for m in fetch.markets(series)]
            ms = [m for m in ms if m["result"] in ("yes", "no") and FIRST_DAY <= target_day(m) <= LAST_DAY]
            save(listing, ms)
        # Hourly candles from 14:00 UTC the day before to 19:00 UTC on the day cover both decisions.
        def window(m):
            day = dt.datetime.fromisoformat(target_day(m) + "T00:00:00+00:00")
            return int((day - dt.timedelta(hours=10)).timestamp()), int((day + dt.timedelta(hours=19)).timestamp())
        fetch_candles(series, ms, "weather-candles", window, 60)


def cmd_ladder():
    lo, hi = ts("2026-11-07T00:00:00Z"), ts("2026-12-07T00:00:00Z")
    listing = os.path.join(OUT, "ladder-kxbtcd-markets.json")
    if os.path.exists(listing):
        ms = json.load(open(listing))
    else:
        ms, cur = [], None
        while True:
            q = {"series_ticker": "KXBTCD", "status": "settled", "limit": 1000, "min_close_ts": lo, "max_close_ts": hi}
            if cur:
                q["cursor"] = cur
            d = get(f"{KALSHI}/markets", q)
            ms.extend(slim(m) for m in d.get("markets", []))
            cur = d.get("cursor")
            if not cur or not d.get("markets"):
                break
        ms = [m for m in ms if lo < ts(m["close_time"]) <= hi and m["floor_strike"] is not None]
        save(listing, ms)
    print("ladder markets", len(ms), flush=True)
    # Only the nearest strike on each side of each top-of-hour 15-minute strike.
    fifteen = {ts(m["close_time"]): m for m in json.load(open(os.path.join(OUT, "btc15m-markets.json")))
               if ts(m["close_time"]) % 3600 == 0}
    by_close = {}
    for m in ms:
        by_close.setdefault(ts(m["close_time"]), []).append(m)
    need = []
    for close, f in fifteen.items():
        if not lo < close <= hi or close not in by_close:
            continue
        k = float(f["floor_strike"])
        ladder = sorted(by_close[close], key=lambda m: float(m["floor_strike"]))
        below = [m for m in ladder if float(m["floor_strike"]) <= k]
        above = [m for m in ladder if float(m["floor_strike"]) >= k]
        need += ([below[-1]] if below else []) + ([above[0]] if above else [])
    need = list({m["ticker"]: m for m in need}.values())
    fetch_candles("KXBTCD", need, "ladder-candles",
                  lambda m: (ts(m["close_time"]) - 16 * 60, ts(m["close_time"])), 1)


if __name__ == "__main__":
    {"forecasts": cmd_forecasts, "weather": cmd_weather, "ladder": cmd_ladder}[sys.argv[1]]()
