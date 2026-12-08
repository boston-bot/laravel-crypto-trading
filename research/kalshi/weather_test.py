"""Test 3B: archived weather forecasts against daily high-temperature markets.

Usage: python3 -I research/kalshi/weather_test.py
Follows "Round 3 pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import collections
import datetime as dt
import json
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from btc15m_test import fee  # noqa: E402
from common import (DATA, block_bootstrap, brier, clipped, load, logloss, mean,  # noqa: E402
                    quote_at, reliability, ts)
from fetch_round3 import CITIES, MODELS, target_day  # noqa: E402

EDGE = 0.05
DECISIONS = {  # name: (forecast field, local hour, days before target)
    "D1_day_before_1600": ("temperature_2m_previous_day2", 16, 1),
    "D2_same_day_1000": ("temperature_2m_previous_day1", 10, 0),
}


def phi(x):
    return 0.5 * (1 + math.erf(x / math.sqrt(2)))


def forecast_highs(series, field, offset):
    """Target day (LST) -> mean of the models' maximum hourly forecast, or None."""
    per_model = []
    for model in MODELS:
        h = load("forecasts", f"{series}-{model}.json")["hourly"]
        days = collections.defaultdict(list)
        for t, v in zip(h["time"], h[field]):
            if v is None:
                continue
            utc = dt.datetime.fromisoformat(t + ":00+00:00") if len(t) == 16 else dt.datetime.fromisoformat(t)
            local = utc + dt.timedelta(hours=offset)
            days[local.date().isoformat()].append(v)
        per_model.append({d: max(vs) for d, vs in days.items() if len(vs) == 24})
    return {d: mean([m[d] for m in per_model]) for d in per_model[0] if all(d in m for m in per_model)}


def bucket_p(m, mu, s):
    st, lo, hi = m["strike_type"], m["floor_strike"], m["cap_strike"]
    if st == "less":
        return phi((hi - 0.5 - mu) / s)
    if st == "greater":
        return 1 - phi((lo + 0.5 - mu) / s)
    if st == "between":
        return phi((hi + 0.5 - mu) / s) - phi((lo - 0.5 - mu) / s)
    return None


def in_bucket(m, t):
    st, lo, hi = m["strike_type"], m["floor_strike"], m["cap_strike"]
    return {"less": t < hi if hi is not None else None, "greater": t > lo if lo is not None else None,
            "between": lo <= t <= hi if lo is not None and hi is not None else None}.get(st)


def main():
    excluded = collections.Counter()
    rows = {d: [] for d in DECISIONS}
    fit = {}
    mismatch = 0
    for series, (_name, _lat, _lon, offset) in CITIES.items():
        markets = load(f"weather-{series}-markets.json")
        events = collections.defaultdict(list)
        for m in markets:
            for key in ("floor_strike", "cap_strike"):
                m[key] = float(m[key]) if m.get(key) is not None else None
            events[target_day(m)].append(m)
        observed = {}
        for day, ms in events.items():
            vals = {float(v) for v in (str(m.get("expiration_value") or "").strip() for m in ms)
                    if v.replace(".", "", 1).lstrip("-").isdigit()}
            if len(vals) == 1:
                observed[day] = vals.pop()
        for dname, (field, hour, before) in DECISIONS.items():
            highs = forecast_highs(series, field, offset)
            errs = [observed[d] - highs[d] for d in observed if d in highs and d < "2026-01-01"]
            b = mean(errs)
            s = math.sqrt(sum((e - b) ** 2 for e in errs) / (len(errs) - 1))
            fit[f"{series}:{dname}"] = {"fit_days": len(errs), "bias": b, "sd": s,
                                        "first_fit_day": min(d for d in observed if d in highs),
                                        "last_fit_day": max(d for d in observed if d in highs and d < "2026-01-01")}
            for day, ms in events.items():
                if day < "2026-01-01":
                    continue
                if day not in highs:
                    excluded[f"{dname}_forecast_missing"] += len(ms)
                    continue
                if day not in observed:  # blank settlement value: still scored from the result
                    excluded[f"{dname}_observed_value_blank_scored_anyway"] += len(ms)
                mu = highs[day] + b
                decide = (dt.datetime.fromisoformat(day + "T00:00:00+00:00") - dt.timedelta(days=before)
                          + dt.timedelta(hours=hour - offset))
                for m in ms:
                    p = bucket_p(m, mu, s)
                    if p is None:
                        excluded[f"{dname}_strike_type"] += 1
                        continue
                    y = 1 if m["result"] == "yes" else 0
                    if (dname.startswith("D1") and day in observed and in_bucket(m, observed[day]) is not None
                            and in_bucket(m, observed[day]) != bool(y)):
                        mismatch += 1
                    path = os.path.join(DATA, "weather-candles", m["ticker"] + ".json")
                    if not os.path.exists(path):
                        excluded[f"{dname}_candles_missing"] += 1
                        continue
                    q, why = quote_at(json.load(open(path))["candlesticks"], int(decide.timestamp()))
                    if q is None:
                        excluded[f"{dname}_{why}"] += 1
                        continue
                    rows[dname].append({"ticker": m["ticker"], "series": series, "day": day,
                                        "holdout": day >= "2026-07-01", "y": y, "p": p, "bid": q[0], "ask": q[1],
                                        "mid": (q[0] + q[1]) / 2, "age_s": q[2]})

    def scores(rs):
        if not rs:
            return {"markets": 0}
        by_date = collections.defaultdict(list)
        for r in rs:
            by_date[r["day"]].append(r)
        diff = lambda xs: mean([logloss(x["p"], x["y"]) - logloss(x["mid"], x["y"]) for x in xs])  # noqa: E731
        return {"markets": len(rs), "dates": len(by_date),
                "market_logloss": mean([logloss(r["mid"], r["y"]) for r in rs]),
                "model_logloss": mean([logloss(r["p"], r["y"]) for r in rs]),
                "market_brier": mean([brier(r["mid"], r["y"]) for r in rs]),
                "model_brier": mean([brier(r["p"], r["y"]) for r in rs]),
                "model_clipped": sum(clipped(r["p"]) for r in rs),
                "logloss_diff_model_minus_market": diff(rs),
                "diff_95ci_date_bootstrap": block_bootstrap(by_date, diff),
                "median_quote_age_s": sorted(r["age_s"] for r in rs)[len(rs) // 2],
                "market_reliability": [dict(zip(("lo", "hi", "n", "mean_p", "freq"), x))
                                       for x in reliability([(r["mid"], r["y"]) for r in rs])]}

    def rule(rs):
        trades = []
        for r in rs:
            if r["p"] - r["ask"] >= EDGE:
                trades.append({"day": r["day"], "side": "yes", "price": r["ask"],
                               "net": r["y"] - r["ask"] - fee(r["ask"]), "win": r["y"]})
            elif r["bid"] - r["p"] >= EDGE:
                price = 1 - r["bid"]
                trades.append({"day": r["day"], "side": "no", "price": price,
                               "net": (1 - r["y"]) - price - fee(price), "win": 1 - r["y"]})
        if not trades:
            return {"trades": 0}
        by_date = collections.defaultdict(list)
        for t in trades:
            by_date[t["day"]].append(t)
        return {"trades": len(trades), "yes_trades": sum(t["side"] == "yes" for t in trades),
                "hit_rate": mean([t["win"] for t in trades]), "mean_price": mean([t["price"] for t in trades]),
                "mean_fee": mean([fee(t["price"]) for t in trades]),
                "mean_net": mean([t["net"] for t in trades]),
                "net_95ci_date_bootstrap": block_bootstrap(by_date, lambda xs: mean([x["net"] for x in xs])),
                "total_net_one_contract_each": sum(t["net"] for t in trades)}

    report = {"settlement_value_vs_result_mismatches": mismatch, "exclusions": dict(excluded), "fit_2025": fit,
              "decisions": {}}
    for dname, rs in rows.items():
        dev = [r for r in rs if not r["holdout"]]
        hold = [r for r in rs if r["holdout"]]
        rd, rh = rule(dev), rule(hold)
        passed = all(x["trades"] and x["mean_net"] > 0 and x["net_95ci_date_bootstrap"][0] > 0 for x in (rd, rh))
        report["decisions"][dname] = {"development": {"scores": scores(dev), "rule": rd},
                                      "holdout": {"scores": scores(hold), "rule": rh},
                                      "verdict": "paper_candidate" if passed else "no_edge_found"}
    print(json.dumps(report, indent=2))
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, "weather-test-3b.json"), "w") as f:
        json.dump(report, f, indent=1)
    with open(os.path.join(DATA, "weather-test-3b-rows.json"), "w") as f:
        json.dump(rows, f)


if __name__ == "__main__":
    main()
