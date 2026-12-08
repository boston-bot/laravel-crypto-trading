"""Test 3A: BTC 15-minute markets against the hourly KXBTCD ladder (model-free bounds).

Usage: python3 -I research/kalshi/ladder_test.py
Follows "Round 3 pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import collections
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from btc15m_test import exact_quote, fee  # noqa: E402
from common import DATA, block_bootstrap, load, mean, ts  # noqa: E402

LO, HI = ts("2026-11-07T00:00:00Z"), ts("2026-12-07T00:00:00Z")
MIN_PROFIT = 0.01
PASS_SHARE = 0.05


def candles(sub, ticker):
    path = os.path.join(DATA, sub, ticker + ".json")
    return json.load(open(path))["candlesticks"] if os.path.exists(path) else None


def main():
    ladder = collections.defaultdict(list)
    for m in load("ladder-kxbtcd-markets.json"):
        ladder[ts(m["close_time"])].append(m)
    fifteen = [m for m in load("btc15m-markets.json")
               if ts(m["close_time"]) % 3600 == 0 and LO < ts(m["close_time"]) <= HI]
    excluded = collections.Counter()
    hours = []
    for f in fifteen:
        close = ts(f["close_time"])
        k = float(f["floor_strike"])
        rungs = sorted(ladder.get(close, []), key=lambda m: float(m["floor_strike"]))
        below = [m for m in rungs if float(m["floor_strike"]) <= k]
        above = [m for m in rungs if float(m["floor_strike"]) >= k]
        if not below or not above:
            excluded["no_bracketing_strikes"] += 1
            continue
        low, high = below[-1], above[0]
        c15, clow, chigh = (candles("btc15m-candles", f["ticker"]), candles("ladder-candles", low["ticker"]),
                            candles("ladder-candles", high["ticker"]))
        if c15 is None or clow is None or chigh is None:
            excluded["candles_missing"] += 1
            continue
        y15 = 1 if f["result"] == "yes" else 0
        ylow = 1 if low["result"] == "yes" else 0
        yhigh = 1 if high["result"] == "yes" else 0
        value = float(f["expiration_value"]) if f.get("expiration_value") else None
        tie = value is not None and value in (float(low["floor_strike"]), float(high["floor_strike"]))
        checked = 0
        first = None
        for minutes in range(14, 0, -1):
            t = close - 60 * minutes
            q15, _ = exact_quote(c15, t)
            qlow, _ = exact_quote(clow, t)
            qhigh, _ = exact_quote(chigh, t)
            if q15 is None:
                continue
            bid15, ask15 = q15
            options = []
            if qhigh is not None:  # A: buy 15-minute YES, buy ladder(K_high) NO
                bid_h = qhigh[0]
                cost = ask15 + (1 - bid_h)
                fees = fee(ask15) + fee(1 - bid_h)
                options.append(("A", 1 - cost - fees, y15 + (1 - yhigh) - cost - fees, bid_h - ask15))
            if qlow is not None:  # B: buy 15-minute NO, buy ladder(K_low) YES
                ask_l = qlow[1]
                cost = (1 - bid15) + ask_l
                fees = fee(1 - bid15) + fee(ask_l)
                options.append(("B", 1 - cost - fees, (1 - y15) + ylow - cost - fees, bid15 - ask_l))
            if options:
                checked += 1
            for side, guaranteed, realized, gap in options:
                if guaranteed > 0 and first is None:
                    first = {"side": side, "minutes_before": minutes, "guaranteed": guaranteed,
                             "realized": realized, "gross_gap": gap}
        if checked == 0:
            excluded["no_simultaneous_quotes"] += 1
            continue
        hours.append({"ticker": f["ticker"], "day": f["close_time"][:10], "k": k,
                      "k_low": float(low["floor_strike"]), "k_high": float(high["floor_strike"]),
                      "minutes_checked": checked, "tie_at_strike": tie, "first": first})

    with_opp = [h for h in hours if h["first"]]
    big = [h for h in with_opp if h["first"]["guaranteed"] >= MIN_PROFIT]
    by_day = collections.defaultdict(list)
    for h in with_opp:
        by_day[h["day"]].append(h)
    report = {
        "fifteen_minute_markets_on_the_hour": len(fifteen), "hours_evaluated": len(hours),
        "exclusions": dict(excluded), "ties_at_strike": sum(h["tie_at_strike"] for h in hours),
        "median_strike_gap_low_high": sorted(h["k_high"] - h["k_low"] for h in hours)[len(hours) // 2] if hours else None,
        "hours_with_any_opportunity": len(with_opp),
        "hours_with_opportunity_ge_1c": len(big),
        "share_hours_ge_1c": len(big) / len(hours) if hours else None,
        "first_opportunity": {
            "by_side": dict(collections.Counter(h["first"]["side"] for h in with_opp)),
            "mean_guaranteed": mean([h["first"]["guaranteed"] for h in with_opp]),
            "max_guaranteed": max((h["first"]["guaranteed"] for h in with_opp), default=None),
            "mean_realized": mean([h["first"]["realized"] for h in with_opp]),
            "realized_95ci_day_bootstrap": block_bootstrap(by_day, lambda rs: mean([r["first"]["realized"] for r in rs]))
            if with_opp else None,
            "minutes_before_close": dict(collections.Counter(h["first"]["minutes_before"] for h in with_opp)),
        },
    }
    report["verdict"] = ("forward_capture_justified" if hours and report["share_hours_ge_1c"] >= PASS_SHARE
                         else "no_exploitable_inconsistency")
    print(json.dumps(report, indent=2))
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, "ladder-test-3a.json"), "w") as f:
        json.dump(report, f, indent=1)
    with open(os.path.join(DATA, "ladder-test-3a-rows.json"), "w") as f:
        json.dump(hours, f)


if __name__ == "__main__":
    main()
