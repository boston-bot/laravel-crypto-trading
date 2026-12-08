"""Round 2: the pre-registered 10-minute long-shot rule (L10) on untouched older markets.

Usage: python3 -I research/kalshi/btc15m_round2.py
Follows "Round 2 pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import collections
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from btc15m_test import exact_quote, fee  # noqa: E402  (same quote exclusions and fee as round 1)
from common import DATA, block_bootstrap, load, mean, ts  # noqa: E402

MINUTES = 10
LOW, HIGH = 0.15, 0.85


def trades_for(markets):
    excluded = collections.Counter()
    trades = []
    for mk in markets:
        path = os.path.join(DATA, "btc15m-candles", mk["ticker"] + ".json")
        if not os.path.exists(path):
            excluded["candles_missing"] += 1
            continue
        close = ts(mk["close_time"])
        q, why = exact_quote(json.load(open(path))["candlesticks"], close - 60 * MINUTES)
        if q is None:
            excluded[why] += 1
            continue
        bid, ask = q
        mid = (bid + ask) / 2
        y = 1 if mk["result"] == "yes" else 0
        if mid <= LOW:  # YES is the long shot: buy NO at 1 - bid
            price, win, tail = 1 - bid, 1 - y, "yes_longshot_buy_no"
        elif mid >= HIGH:  # NO is the long shot: buy YES at the ask
            price, win, tail = ask, y, "no_longshot_buy_yes"
        else:
            continue
        maker_price = 1 - mid if tail == "yes_longshot_buy_no" else mid
        trades.append({"ticker": mk["ticker"], "close": close, "day": mk["close_time"][:10], "tail": tail,
                       "price": price, "win": win, "gross": win - price, "net": win - price - fee(price),
                       "maker_gross": win - maker_price})
    return trades, excluded


def stats(trades):
    if not trades:
        return {"trades": 0}
    by_day = collections.defaultdict(list)
    for t in trades:
        by_day[t["day"]].append(t)
    return {"trades": len(trades), "days": len(by_day), "hit_rate": mean([t["win"] for t in trades]),
            "mean_price": mean([t["price"] for t in trades]), "mean_fee": mean([fee(t["price"]) for t in trades]),
            "mean_gross": mean([t["gross"] for t in trades]), "mean_net": mean([t["net"] for t in trades]),
            "net_95ci_day_bootstrap": block_bootstrap(by_day, lambda rs: mean([r["net"] for r in rs])),
            "maker_sensitivity_mean_gross_at_mid": mean([t["maker_gross"] for t in trades])}


def section(markets):
    trades, excluded = trades_for(markets)
    out = {"markets": len(markets), "exclusions": dict(excluded), "all": stats(trades)}
    for tail in ("yes_longshot_buy_no", "no_longshot_buy_yes"):
        out[tail] = stats([t for t in trades if t["tail"] == tail])
    return out, trades


def main():
    oos = load("btc15m-round2-markets.json")
    oos = [m for m in oos if ts(m["close_time"]) < ts("2026-09-08T00:00:00Z")]
    report = {"rule": "L10", "out_of_sample": None, "halves": {}, "in_sample_round1_window": None}
    report["out_of_sample"], trades = section(oos)
    report["out_of_sample"]["first_close"] = min(m["close_time"] for m in oos)
    report["out_of_sample"]["last_close"] = max(m["close_time"] for m in oos)
    closes = sorted(m["close_time"] for m in oos)
    median = closes[len(closes) // 2]
    report["halves"]["split_at_close"] = median
    report["halves"]["first"] = stats([t for t in trades if t["close"] < ts(median)])
    report["halves"]["second"] = stats([t for t in trades if t["close"] >= ts(median)])
    report["in_sample_round1_window"], _ = section(load("btc15m-markets.json"))

    a = report["out_of_sample"]["all"]
    passed = (a["trades"] > 0 and a["mean_net"] > 0 and a["net_95ci_day_bootstrap"][0] > 0
              and report["halves"]["first"].get("mean_net", -1) > 0
              and report["halves"]["second"].get("mean_net", -1) > 0)
    report["verdict"] = "candidate_for_further_work" if passed else "no_edge_found"
    print(json.dumps(report, indent=2))
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, "btc15m-round2-l10.json"), "w") as f:
        json.dump(report, f, indent=1)
    with open(os.path.join(DATA, "btc15m-round2-l10-rows.json"), "w") as f:
        json.dump(trades, f)


if __name__ == "__main__":
    main()
