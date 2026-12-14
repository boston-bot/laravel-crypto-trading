"""EH-001: Cleveland Fed CPI nowcast versus Kalshi monthly CPI prices.

Usage:
  python3 -I research/kalshi/cpi_nowcast_test.py dev       # development months, fits sigma
  python3 -I research/kalshi/cpi_nowcast_test.py holdout   # once, reads sigma from the dev result

Follows the pre-registration in docs/mcp-trading/EDGE-HYPOTHESIS-REGISTER.md (EH-001).
Research only: floats, nothing here feeds a signal, size or order.
"""
import collections
import datetime as dt
import json
import math
import os
import re
import sys
from zoneinfo import ZoneInfo

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import (DATA, block_bootstrap, brier, clipped, load, logloss, mean, quote_at,  # noqa: E402
                    reliability, ts)

SEED = 20261212
HORIZONS = {"24h": 24 * 3600, "1h": 3600}
SPLIT = ts("2025-06-01T00:00:00Z")
SIGMA_FLOOR = 0.05
ROUNDING_OFFSET = 0.05        # V > k on a one-decimal V means unrounded change >= k + 0.05 (half-up assumed)
PUBLICATION_HOUR_ET = 10       # "every business day around 10:00 a.m. Eastern time" (Cleveland Fed FAQ)
TRADE_MARGIN = 0.10
FEE_RATE = 0.07
NY = ZoneInfo("America/New_York")
MONTHS = {m: i for i, m in enumerate(["JAN", "FEB", "MAR", "APR", "MAY", "JUN", "JUL", "AUG", "SEP", "OCT", "NOV", "DEC"], 1)}
NOWCAST_DIR = os.path.join(DATA, "..", "cleveland-fed-nowcast")
RESULTS = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")


def phi(x):
    return 0.5 * (1 + math.erf(x / math.sqrt(2)))


def value(text):
    return float(str(text).strip().rstrip("%"))


def event_month(event_ticker):
    m = re.fullmatch(r"(?:KX)?CPI-(\d{2})([A-Z]{3})", event_ticker)
    return 2000 + int(m.group(1)), MONTHS[m.group(2)]


def load_nowcasts():
    """(year, month) -> sorted list of dated headline CPI month-over-month nowcasts, plus the actual."""
    with open(os.path.join(NOWCAST_DIR, "nowcast_month.json")) as f:
        charts = json.load(f)
    out, actuals = {}, {}
    for c in charts:
        y, m = (int(x) for x in c["chart"]["subcaption"].split("-"))
        labels = [x["label"] for x in c["categories"][0]["category"] if "/" in x["label"]]
        series = {s["seriesname"]: s["data"] for s in c["dataset"]}
        cpi = series["CPI Inflation"]
        if len(cpi) != len(labels):
            raise SystemExit(f"chart {y}-{m}: {len(cpi)} values for {len(labels)} dates")
        rows, year, prev_month = [], y, None
        for lab, item in zip(labels, cpi):
            mm, dd = (int(x) for x in lab.split("/"))
            if prev_month is not None and mm < prev_month:
                year += 1
            prev_month = mm
            if item.get("value") in ("", None):
                continue
            published = dt.datetime(year, mm, dd, PUBLICATION_HOUR_ET, 0, tzinfo=NY)
            rows.append({"date": published.date().isoformat(), "available_ts": int(published.timestamp()),
                         "value": float(item["value"])})
        if rows and int(rows[0]["date"][5:7]) != m:
            raise SystemExit(f"chart {y}-{m}: first nowcast dated {rows[0]['date']}")
        out[(y, m)] = rows
        act = [x for x in series["Actual CPI Inflation"] if x.get("value") not in ("", None)]
        if act:
            parts = act[0]["tooltext"].split("{br}")
            actuals[(y, m)] = {"release_label": parts[1], "value": float(act[0]["value"])}
    return out, actuals


def vintage(rows, t):
    best = None
    for r in rows:
        if r["available_ts"] <= t and (best is None or r["available_ts"] > best["available_ts"]):
            best = r
    return best


def fee_multiplier():
    """Series fee settings from the stored public series listing (2026-12-10); None if unreadable."""
    try:
        for s in load("series-all-2026-12-10.json"):
            if s.get("ticker") == "KXCPI":
                return s.get("fee_type"), float(s.get("fee_multiplier"))
    except Exception:  # noqa: BLE001
        pass
    return None, None


def build_rows(period, nowcasts):
    markets = [m for m in load("cpi-markets.json") if m.get("result") in ("yes", "no")]
    events = collections.defaultdict(list)
    for m in markets:
        events[m["event_ticker"]].append(m)
    settled = {}
    for ev, ms in events.items():
        vals = {value(m["expiration_value"]) for m in ms if m.get("expiration_value") not in (None, "")}
        if len(vals) == 1:
            settled[ev] = {"value": vals.pop(), "close": min(ts(m["close_time"]) for m in ms)}
    excluded = collections.Counter()
    rows = []
    for m in markets:
        close = ts(m["close_time"])
        in_period = close < SPLIT if period == "dev" else close >= SPLIT
        if not in_period:
            continue
        if m.get("strike_type") != "greater" or m.get("floor_strike") is None:
            excluded["strike_type_not_greater"] += 1
            continue
        ym = event_month(m["event_ticker"])
        row = {"ticker": m["ticker"], "event": m["event_ticker"], "k": float(m["floor_strike"]),
               "y": 1 if m["result"] == "yes" else 0, "close": close,
               "settled_value": settled.get(m["event_ticker"], {}).get("value")}
        candles = load("cpi-candles", m["ticker"] + ".json")["candlesticks"]
        for name, h in HORIZONS.items():
            t = close - h
            q, why = quote_at(candles, t)
            if q is None:
                excluded[f"{name}_quote_{why}"] += 1
                row[name] = None
            else:
                row[name] = {"bid": q[0], "ask": q[1], "mid": (q[0] + q[1]) / 2, "age_s": q[2]}
            if ym not in nowcasts:
                excluded[f"{name}_nowcast_no_chart"] += 1
                row[name + "_nowcast"] = None
            else:
                v = vintage(nowcasts[ym], t)
                if v is None:
                    excluded[f"{name}_nowcast_no_vintage_before_decision"] += 1
                row[name + "_nowcast"] = None if v is None else dict(v, age_s=t - v["available_ts"])
        rows.append(row)
    return rows, settled, dict(excluded)


def fit_sigma(rows, settled, nowcasts):
    """Sample std of (settled value - 24h-vintage nowcast) over the period's events, floored."""
    residuals = {}
    for ev, s in settled.items():
        if not any(r["event"] == ev for r in rows):
            continue
        ym = event_month(ev)
        v = vintage(nowcasts.get(ym, []), s["close"] - HORIZONS["24h"])
        if v is not None:
            residuals[ev] = s["value"] - v["value"]
    xs = list(residuals.values())
    mu = mean(xs)
    sd = math.sqrt(sum((x - mu) ** 2 for x in xs) / (len(xs) - 1)) if len(xs) > 1 else float("nan")
    return {"events": len(xs), "mean_residual": mu, "sample_std": sd, "floor": SIGMA_FLOOR,
            "sigma": max(sd, SIGMA_FLOOR), "residuals": residuals}


def score(rows, sigma, dev_primary_pass, fee):
    out = {}
    for name in HORIZONS:
        common = []
        for r in rows:
            q, v = r[name], r[name + "_nowcast"]
            if q is None or v is None:
                continue
            p_model = 1 - phi((r["k"] + ROUNDING_OFFSET - v["value"]) / sigma)
            common.append(dict(r, horizon=name, p_market=q["mid"], p_model=p_model,
                               p_blend=0.5 * p_model + 0.5 * q["mid"], mu=v["value"]))
        by_month = collections.defaultdict(list)
        for r in common:
            by_month[r["event"]].append(r)

        def diff(key):
            return lambda rs: mean([logloss(r["p_market"], r["y"]) - logloss(r[key], r["y"]) for r in rs])

        h = {"markets": len(common), "months": len(by_month), "events": sorted(by_month),
             "median_quote_age_s": sorted(r[name]["age_s"] for r in common)[len(common) // 2] if common else None,
             "median_nowcast_age_s": sorted(r[name + "_nowcast"]["age_s"] for r in common)[len(common) // 2] if common else None}
        for key in ("p_market", "p_model", "p_blend"):
            h[key] = {"logloss": mean([logloss(r[key], r["y"]) for r in common]),
                      "brier": mean([brier(r[key], r["y"]) for r in common]),
                      "clipped": sum(clipped(r[key]) for r in common),
                      "reliability": [dict(zip(("lo", "hi", "n", "mean_p", "freq"), b))
                                      for b in reliability([(r[key], r["y"]) for r in common])]}
        h["coin_flip"] = {"logloss": 0.6931471805599453, "brier": 0.25}
        for key, label in (("p_model", "market_minus_model"), ("p_blend", "market_minus_blend")):
            d = diff(key)(common) if common else float("nan")
            lo, hi = block_bootstrap(by_month, diff(key), seed=SEED) if by_month else (float("nan"), float("nan"))
            h[label] = {"logloss_diff": d, "ci95_month_bootstrap": [lo, hi], "beats_market": bool(d > 0 and lo > 0)}
        h["disagreements_over_0_2"] = [
            {"ticker": r["ticker"], "k": r["k"], "nowcast": r["mu"], "p_model": round(r["p_model"], 4),
             "p_market": r["p_market"], "y": r["y"]}
            for r in common if abs(r["p_model"] - r["p_market"]) > 0.2]
        out[name] = h
        out[name + "_rows"] = common
    primary = out["1h"]["market_minus_model"]["beats_market"]
    secondary = out["1h"]["market_minus_blend"]["beats_market"]
    gate = primary if dev_primary_pass is None else dev_primary_pass
    out["trading_rule"] = trade(out["1h_rows"], fee) if gate else {"scored": False, "reason": "development primary rule not passed"}
    out["primary_model_beats_market_1h"] = primary
    out["secondary_blend_beats_market_1h"] = secondary
    for name in HORIZONS:
        del out[name + "_rows"]
    return out


def trade(rows, fee):
    fee_type, mult = fee
    conditional = mult is None
    mult = 1.0 if conditional else mult
    trades = []
    for r in rows:
        q = r["1h"]
        if r["p_model"] - q["ask"] >= TRADE_MARGIN:
            side, price, win = "yes", q["ask"], r["y"] == 1
        elif (1 - r["p_model"]) - (1 - q["bid"]) >= TRADE_MARGIN:
            side, price, win = "no", 1 - q["bid"], r["y"] == 0
        else:
            continue
        f = FEE_RATE * mult * price * (1 - price)
        trades.append({"ticker": r["ticker"], "event": r["event"], "side": side, "price": price,
                       "fee": f, "win": win, "net": (1 - price - f) if win else (-price - f)})
    by_month = collections.defaultdict(list)
    for t in trades:
        by_month[t["event"]].append(t)
    net = lambda ts_: mean([t["net"] for t in ts_])  # noqa: E731
    lo, hi = block_bootstrap(by_month, net, seed=SEED) if by_month else (float("nan"), float("nan"))
    return {"scored": True, "fee_type": fee_type, "fee_multiplier": mult, "fee_conditional_on_default_multiplier": conditional,
            "trades": len(trades), "months": len(by_month), "hit_rate": mean([1 if t["win"] else 0 for t in trades]),
            "mean_net_per_contract": net(trades) if trades else None, "ci95_month_bootstrap": [lo, hi],
            "rows": trades}


def main():
    period = sys.argv[1] if len(sys.argv) > 1 else ""
    if period not in ("dev", "holdout"):
        raise SystemExit("usage: cpi_nowcast_test.py dev|holdout")
    os.makedirs(RESULTS, exist_ok=True)
    dev_path = os.path.join(RESULTS, "cpi-nowcast-dev.json")
    out_path = os.path.join(RESULTS, f"cpi-nowcast-{period}.json")
    if period == "holdout":
        if not os.path.exists(dev_path):
            raise SystemExit("run dev first: sigma and the trading-rule gate come from the development result")
        if os.path.exists(out_path):
            raise SystemExit(f"{out_path} exists: the holdout is computed once")
    nowcasts, actuals = load_nowcasts()
    rows, settled, excluded = build_rows(period, nowcasts)
    if period == "dev":
        sig = fit_sigma(rows, settled, nowcasts)
        dev_primary = None
    else:
        with open(dev_path) as f:
            dev = json.load(f)
        sig = {k: v for k, v in dev["sigma"].items() if k != "residuals"}
        sig["source"] = "development result"
        dev_primary = dev["scores"]["primary_model_beats_market_1h"]
    fee = fee_multiplier()
    scores = score(rows, sig["sigma"], dev_primary, fee)
    # Descriptive: Kalshi's settled one-decimal value against the Cleveland Fed's own actual.
    actual_check = []
    for ev, s in settled.items():
        if not any(r["event"] == ev for r in rows):
            continue
        a = actuals.get(event_month(ev))
        if a:
            actual_check.append({"event": ev, "kalshi_value": s["value"], "cleveland_actual": a["value"],
                                 "cleveland_release_label": a["release_label"],
                                 "one_decimal_matches": round(a["value"] + 1e-9, 1) == s["value"]})
    report = {"hypothesis": "EH-001", "period": period, "split_utc": "2025-06-01T00:00:00Z",
              "computed_utc": dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ"),
              "nowcast_file": json.load(open(os.path.join(NOWCAST_DIR, "MANIFEST.json"))),
              "settled_markets_in_period": len(rows) + excluded.get("strike_type_not_greater", 0),
              "greater_markets": len(rows), "events": len({r["event"] for r in rows}),
              "exclusions": excluded, "sigma": sig, "rounding_offset": ROUNDING_OFFSET,
              "publication_hour_eastern": PUBLICATION_HOUR_ET, "seed": SEED, "scores": scores,
              "settled_value_vs_cleveland_actual": actual_check}
    with open(out_path, "w") as f:
        json.dump(report, f, indent=1)
    with open(os.path.join(DATA, f"cpi-nowcast-{period}-rows.json"), "w") as f:
        json.dump(rows, f)
    summary = {k: report[k] for k in ("period", "greater_markets", "events", "exclusions")}
    summary["sigma"] = {k: v for k, v in sig.items() if k != "residuals"}
    for name in HORIZONS:
        h = scores[name]
        summary[name] = {"markets": h["markets"], "months": h["months"],
                         "logloss": {k: round(h[k]["logloss"], 4) for k in ("p_market", "p_model", "p_blend")},
                         "brier": {k: round(h[k]["brier"], 4) for k in ("p_market", "p_model", "p_blend")},
                         "market_minus_model": h["market_minus_model"], "market_minus_blend": h["market_minus_blend"],
                         "median_quote_age_s": h["median_quote_age_s"], "median_nowcast_age_s": h["median_nowcast_age_s"],
                         "disagreements": len(h["disagreements_over_0_2"])}
    summary["primary_1h"] = scores["primary_model_beats_market_1h"]
    summary["secondary_1h"] = scores["secondary_blend_beats_market_1h"]
    summary["trading_rule"] = {k: v for k, v in scores["trading_rule"].items() if k != "rows"}
    summary["actual_mismatches"] = [a for a in actual_check if not a["one_decimal_matches"]]
    print(json.dumps(summary, indent=2))


if __name__ == "__main__":
    main()
