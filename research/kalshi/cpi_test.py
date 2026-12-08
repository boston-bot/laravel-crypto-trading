"""Test 1: CPI market price versus the point-in-time base rate.

Usage: python3 -I research/kalshi/cpi_test.py
Follows the pre-registration in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import collections
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import (DATA, block_bootstrap, brier, clipped, load, logloss, mean, quote_at,  # noqa: E402
                    reliability, ts)

HORIZONS = {"24h": 24 * 3600, "1h": 3600}


def value(text):
    return float(str(text).strip().rstrip("%"))


def main():
    markets = [m for m in load("cpi-markets.json") if m.get("result") in ("yes", "no")]
    events = collections.defaultdict(list)
    for m in markets:
        events[m["event_ticker"]].append(m)

    # One settled monthly value per event, known from its latest settlement time.
    history = []
    for ev, ms in events.items():
        vals = {value(m["expiration_value"]) for m in ms if m.get("expiration_value") not in (None, "")}
        if len(vals) != 1:
            print(f"warning: {ev} has values {vals}; excluded from history")
            continue
        history.append({"event": ev, "close": min(ts(m["close_time"]) for m in ms),
                        "known": max(ts(m.get("settlement_ts") or m["close_time"]) for m in ms),
                        "value": vals.pop()})
    history.sort(key=lambda h: h["close"])

    excluded = collections.Counter()
    rows = []
    settle_mismatch = 0
    for m in markets:
        if m.get("strike_type") != "greater" or m.get("floor_strike") is None:
            excluded["strike_type_not_greater"] += 1
            continue
        k = float(m["floor_strike"])
        y = 1 if m["result"] == "yes" else 0
        close = ts(m["close_time"])
        ev_value = next((h["value"] for h in history if h["event"] == m["event_ticker"]), None)
        if ev_value is not None and (ev_value > k) != bool(y):
            settle_mismatch += 1
        prior = [h for h in history if h["known"] < close and h["event"] != m["event_ticker"]][-24:]
        if len(prior) < 12:
            excluded["base_rate_insufficient_history"] += 1
            continue
        wins = sum(1 for h in prior if h["value"] > k)
        base = (wins + 1) / (len(prior) + 2)
        candles = load("cpi-candles", m["ticker"] + ".json")["candlesticks"]
        row = {"ticker": m["ticker"], "event": m["event_ticker"], "y": y, "base": base, "k": k}
        for name, h in HORIZONS.items():
            q, why = quote_at(candles, close - h)
            if q is None:
                excluded[f"{name}_{why}"] += 1
                row[name] = None
            else:
                row[name] = (q[0] + q[1]) / 2
                row[name + "_spread"] = q[1] - q[0]
                row[name + "_age_s"] = q[2]
        rows.append(row)

    report = {"settled_markets": len(markets), "events": len(events), "history_months": len(history),
              "settlement_value_vs_result_mismatches": settle_mismatch, "exclusions": dict(excluded),
              "horizons": {}}
    for name in HORIZONS:
        common = [r for r in rows if r[name] is not None]
        by_month = collections.defaultdict(list)
        for r in common:
            by_month[r["event"]].append(r)
        diff = lambda rs: mean([logloss(r["base"], r["y"]) - logloss(r[name], r["y"]) for r in rs])  # noqa: E731
        lo, hi = block_bootstrap(by_month, diff)
        report["horizons"][name] = {
            "markets": len(common), "months": len(by_month),
            "events_scored": sorted(by_month),
            "market_brier": mean([brier(r[name], r["y"]) for r in common]),
            "base_brier": mean([brier(r["base"], r["y"]) for r in common]),
            "half_brier": 0.25,
            "market_logloss": mean([logloss(r[name], r["y"]) for r in common]),
            "base_logloss": mean([logloss(r["base"], r["y"]) for r in common]),
            "half_logloss": 0.6931471805599453,
            "logloss_diff_base_minus_market": diff(common),
            "diff_95ci_month_bootstrap": [lo, hi],
            "clipped_market": sum(clipped(r[name]) for r in common),
            "clipped_base": sum(clipped(r["base"]) for r in common),
            "median_spread": sorted(r[name + "_spread"] for r in common)[len(common) // 2],
            "median_quote_age_s": sorted(r[name + "_age_s"] for r in common)[len(common) // 2],
            "market_reliability": [dict(zip(("lo", "hi", "n", "mean_p", "freq"), b))
                                   for b in reliability([(r[name], r["y"]) for r in common])],
        }
    print(json.dumps(report, indent=2))
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, "cpi-test-1.json"), "w") as f:
        json.dump(report, f, indent=1)
    # Per-market rows stay in the git-ignored private research folder.
    with open(os.path.join(DATA, "cpi-test-1-rows.json"), "w") as f:
        json.dump(rows, f)


if __name__ == "__main__":
    main()
