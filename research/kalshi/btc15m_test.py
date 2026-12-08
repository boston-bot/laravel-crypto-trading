"""Test 2: BTC 15-minute markets: calibration, a fixed volatility model and one rule.

Usage: python3 -I research/kalshi/btc15m_test.py
Follows the pre-registration in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import collections
import glob
import json
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import (DATA, block_bootstrap, brier, clipped, load, logloss, mean,  # noqa: E402
                    reliability, ts)

SPLIT = ts("2026-11-07T00:00:00Z")
DECISIONS = (10, 5, 1)
RULE_MINUTE = 5
EDGE = 0.05
TAKER = 0.07
FEE_MULTIPLIER = 1.0  # KXBTC15M series fee_multiplier, quadratic fee type (series read 2026-12-08)


def phi(x):
    return 0.5 * (1 + math.erf(x / math.sqrt(2)))


def coinbase_closes():
    closes = {}
    for f in glob.glob(os.path.join(DATA, "coinbase-btc-usd-1m", "*.json")):
        for t, _lo, _hi, _op, close, _vol in json.load(open(f)):
            closes[int(t)] = float(close)  # keyed by bucket start
    return closes


def exact_quote(candles, t):
    """(bid, ask) from the 1-minute candle ending exactly at t."""
    for c in candles:
        if c["end_period_ts"] == t:
            bid = c.get("yes_bid", {}) or {}
            ask = c.get("yes_ask", {}) or {}
            b = bid.get("close", bid.get("close_dollars"))
            a = ask.get("close", ask.get("close_dollars"))
            if b is None or a is None:
                return None, "missing_side"
            b, a = float(b), float(a)
            if b <= 0 or a >= 1 or a <= b:
                return None, "one_sided_or_crossed"
            return (b, a), None
    return None, "no_candle_at_minute"


def model(closes, d, minutes, k):
    s = closes.get(d - 60)
    seq = [closes.get(d - 60 - 60 * i) for i in range(61)]
    if s is None or any(x is None for x in seq):
        return None
    rets = [math.log(seq[i] / seq[i + 1]) for i in range(60)]
    mu = mean(rets)
    sigma = math.sqrt(sum((r - mu) ** 2 for r in rets) / (len(rets) - 1))
    var = sigma ** 2 * (minutes - 2 / 3)
    if var <= 0:
        return None
    return phi(math.log(s / k) / math.sqrt(var))


def fee(price):
    return TAKER * FEE_MULTIPLIER * price * (1 - price)


def summarize(rows, name):
    out = {"markets": len(rows)}
    if not rows:
        return out
    by_day = collections.defaultdict(list)
    for r in rows:
        by_day[r["day"]].append(r)
    for f in ("mid", "model"):
        out[f + "_brier"] = mean([brier(r[f], r["y"]) for r in rows])
        out[f + "_logloss"] = mean([logloss(r[f], r["y"]) for r in rows])
        out[f + "_clipped"] = sum(clipped(r[f]) for r in rows)
    out["half_logloss"] = math.log(2)
    diff = lambda rs: mean([logloss(r["model"], r["y"]) - logloss(r["mid"], r["y"]) for r in rs])  # noqa: E731
    out["logloss_diff_model_minus_market"] = diff(rows)
    out["diff_95ci_day_bootstrap"] = block_bootstrap(by_day, diff)
    out["days"] = len(by_day)
    out["market_reliability"] = [dict(zip(("lo", "hi", "n", "mean_p", "freq"), b))
                                 for b in reliability([(r["mid"], r["y"]) for r in rows])]
    low = [r for r in rows if r["mid"] <= 0.15]
    high = [r for r in rows if r["mid"] >= 0.85]
    out["longshot_le_0.15"] = {"n": len(low), "mean_mid": mean([r["mid"] for r in low]),
                               "freq": mean([r["y"] for r in low])}
    out["favorite_ge_0.85"] = {"n": len(high), "mean_mid": mean([r["mid"] for r in high]),
                               "freq": mean([r["y"] for r in high])}
    return out


def rule(rows):
    trades = []
    for r in rows:
        p, bid, ask, y = r["model"], r["bid"], r["ask"], r["y"]
        if p - ask >= EDGE:
            trades.append({"day": r["day"], "side": "yes", "price": ask, "pnl": y - ask - fee(ask), "win": y})
        elif bid - p >= EDGE:
            price = 1 - bid
            trades.append({"day": r["day"], "side": "no", "price": price, "pnl": (1 - y) - price - fee(price),
                           "win": 1 - y})
    out = {"trades": len(trades)}
    if trades:
        by_day = collections.defaultdict(list)
        for t in trades:
            by_day[t["day"]].append(t)
        out.update({"yes_trades": sum(t["side"] == "yes" for t in trades),
                    "hit_rate": mean([t["win"] for t in trades]),
                    "mean_price": mean([t["price"] for t in trades]),
                    "mean_fee": mean([fee(t["price"]) for t in trades]),
                    "mean_net_pnl_per_contract": mean([t["pnl"] for t in trades]),
                    "mean_gross_pnl_per_contract": mean([t["pnl"] + fee(t["price"]) for t in trades]),
                    "net_95ci_day_bootstrap": block_bootstrap(by_day, lambda ts_: mean([t["pnl"] for t in ts_])),
                    "total_net_per_contract_each": sum(t["pnl"] for t in trades)})
    return out


def main():
    markets = load("btc15m-markets.json")
    closes = coinbase_closes()
    excluded = collections.Counter()
    rows = {m: [] for m in DECISIONS}
    for mk in markets:
        path = os.path.join(DATA, "btc15m-candles", mk["ticker"] + ".json")
        if not os.path.exists(path):
            excluded["candles_missing"] += 1
            continue
        candles = json.load(open(path))["candlesticks"]
        close = ts(mk["close_time"])
        if mk.get("floor_strike") is None:
            excluded["no_strike"] += 1
            continue
        k = float(mk["floor_strike"])
        y = 1 if mk["result"] == "yes" else 0
        for minutes in DECISIONS:
            d = close - 60 * minutes
            q, why = exact_quote(candles, d)
            if q is None:
                excluded[f"{minutes}m_{why}"] += 1
                continue
            p = model(closes, d, minutes, k)
            if p is None:
                excluded[f"{minutes}m_coinbase_gap"] += 1
                continue
            rows[minutes].append({"ticker": mk["ticker"], "day": mk["close_time"][:10], "holdout": close >= SPLIT,
                                  "y": y, "bid": q[0], "ask": q[1], "mid": (q[0] + q[1]) / 2, "model": p})

    report = {"markets": len(markets), "yes_rate": mean([1 if m["result"] == "yes" else 0 for m in markets]),
              "first_close": min(m["close_time"] for m in markets), "last_close": max(m["close_time"] for m in markets),
              "exclusions": dict(excluded), "decisions": {}, "rule": {}}
    for minutes in DECISIONS:
        report["decisions"][f"{minutes}m"] = {
            "development": summarize([r for r in rows[minutes] if not r["holdout"]], "dev"),
            "holdout": summarize([r for r in rows[minutes] if r["holdout"]], "hold"),
        }
    rr = rows[RULE_MINUTE]
    report["rule"] = {"development": rule([r for r in rr if not r["holdout"]]),
                      "holdout": rule([r for r in rr if r["holdout"]])}
    dev, hold = report["rule"]["development"], report["rule"]["holdout"]
    passed = all(x.get("trades") and x["net_95ci_day_bootstrap"][0] > 0 for x in (dev, hold))
    report["rule"]["verdict"] = "candidate_for_further_work" if passed else "no_edge_found"
    print(json.dumps(report, indent=2))
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, "btc15m-test-2.json"), "w") as f:
        json.dump(report, f, indent=1)
    # Per-market rows stay in the git-ignored private research folder.
    with open(os.path.join(DATA, "btc15m-test-2-rows.json"), "w") as f:
        json.dump(rows, f)


if __name__ == "__main__":
    main()
