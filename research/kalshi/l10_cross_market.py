"""L10 long-shot rule on fast-settling Kalshi series other than KXBTC15M.

Usage (repository root):
    python3 -I research/kalshi/l10_cross_market.py discover        # list sub-daily series and count settled markets
    python3 -I research/kalshi/l10_cross_market.py fetch SERIES... # 1-minute candles around the decision time
    python3 -I research/kalshi/l10_cross_market.py score SERIES... # pre-registered scoring, writes results JSON

Public, credential-free GETs only, cached under storage/app/private/research/kalshi/.
Follows "Cross-market pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
"""
import collections
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import fetch  # noqa: E402
from btc15m_test import exact_quote, fee  # noqa: E402  (same quote exclusions and fee as rounds 1 and 2)
from common import DATA, block_bootstrap, load, mean, ts  # noqa: E402
from fetch import KALSHI, OUT, save  # noqa: E402

# Throttle (2026-12-10 16:52 UTC, owner's operator request): the live L10 paper capture on the same machine shares
# this public API address and was rate-limited during the bulk download. At most 2 requests per second, and no
# request during seconds 0-20 of any minute divisible by 5, when the capture makes its three reads.
fetch.MIN_INTERVAL = 0.5
QUIET_SECONDS = 20
_unthrottled_get = fetch.get


def quiet_wait():
    import time
    while True:
        now = time.time()
        if int(now // 60) % 5 == 0 and (now % 60) < QUIET_SECONDS:
            time.sleep(QUIET_SECONDS - (now % 60) + 0.05)
        else:
            return


def get(url, params=None, attempts=6):
    with fetch._lock:
        quiet_wait()
    return _unthrottled_get(url, params, attempts)


fetch.get = get  # fetch.candles() and fetch.markets() go through the same throttle

SERIES_FILE = "series-all-2026-12-10.json"
FREQUENCIES = ("fifteen_min", "hourly")
MAX_PAGES = 40  # per endpoint per series; a capped count is reported as such
LOW, HIGH = 0.15, 0.85
LIFE_FRACTION = 2 / 3  # decision when two thirds of open->close has elapsed (10 of 15 minutes)
MIN_MARKETS = 2000
# Pre-registered sample (2026-12-10 16:32 UTC): series -> most recent N settled markets by close time (None = all).
TESTED = {"KXETH15M": 10000, "KXSOL15M": 10000, "KXXRP15M": 10000, "KXDOGE15M": 10000,
          "KXGOLD15M": None, "KXWTI15M": None, "KXEURUSD15M": None}
KEEP = ("ticker", "event_ticker", "open_time", "close_time", "settlement_ts", "strike_type", "floor_strike",
        "cap_strike", "result")


def slim(m):
    return {k: m.get(k) for k in KEEP}


def listing_path(series):
    return os.path.join(OUT, "xm-markets", series + ".json")


def list_markets(series):
    """Settled markets of a series from both endpoints, slimmed, capped at MAX_PAGES pages each."""
    path = listing_path(series)
    if os.path.exists(path):
        return json.load(open(path))
    out, capped = {}, False
    for ep in ("historical/markets", "markets"):
        cur, pages = None, 0
        while True:
            q = {"series_ticker": series, "limit": 1000}
            if ep == "markets":
                q["status"] = "settled"
            if cur:
                q["cursor"] = cur
            d = get(f"{KALSHI}/{ep}", q)
            pages += 1
            for m in d.get("markets", []):
                if m.get("result") in ("yes", "no"):
                    out[m["ticker"]] = slim(m)
            cur = d.get("cursor")
            if not cur or not d.get("markets"):
                break
            if pages >= MAX_PAGES:
                capped = True
                break
    data = {"series": series, "capped": capped, "markets": list(out.values())}
    save(path, data)
    return data


def cmd_discover():
    allseries = load(SERIES_FILE)["series"]
    cands = [s for s in allseries if s.get("frequency") in FREQUENCIES and "TEST" not in s["ticker"]]
    rows = []
    for s in sorted(cands, key=lambda s: (s["frequency"], s["ticker"])):
        d = list_markets(s["ticker"])
        ms = d["markets"]
        lives = collections.Counter(ts(m["close_time"]) - ts(m["open_time"]) for m in ms)
        closes = sorted(m["close_time"] for m in ms)
        row = {"series": s["ticker"], "title": s.get("title"), "category": s.get("category"),
               "frequency": s["frequency"], "fee_type": s.get("fee_type"), "fee_multiplier": s.get("fee_multiplier"),
               "settled_markets": len(ms), "count_capped": d["capped"],
               "first_close": closes[0] if closes else None, "last_close": closes[-1] if closes else None,
               "life_seconds_mode": lives.most_common(1)[0][0] if lives else None,
               "life_values": len(lives), "markets_per_event": round(len(ms) / len({m["event_ticker"] for m in ms}), 2) if ms else None}
        rows.append(row)
        print(f"{row['frequency']:12} {row['series']:18} {row['fee_type']:10} x{row['fee_multiplier']} "
              f"n={row['settled_markets']}{'+' if row['count_capped'] else ''} life={row['life_seconds_mode']} "
              f"per_event={row['markets_per_event']} {row['first_close']}..{row['last_close']}", flush=True)
    save(os.path.join(OUT, "l10-cross-market-series.json"), rows)


def sample(series):
    """The pre-registered sample of a tested series: the TESTED[series] most recent settled markets."""
    ms = sorted(list_markets(series)["markets"], key=lambda m: ts(m["close_time"]))
    cap = TESTED[series]
    return ms[-cap:] if cap else ms


def decision_ts(m):
    """Open plus two thirds of the market's life (10 of 15 minutes, 40 of 60), to the second."""
    o, c = ts(m["open_time"]), ts(m["close_time"])
    return o + round(LIFE_FRACTION * (c - o))


def candle_path(series, ticker):
    return os.path.join(OUT, "xm-candles", series, ticker + ".json")


def batches(ms, max_candles=10000):
    """Greedy runs of consecutive markets whose shared window x count stays under the batch endpoint's cap."""
    run = []
    for m in ms:
        trial = run + [m]
        lo = min(decision_ts(x) for x in trial) - 180
        hi = max(decision_ts(x) for x in trial) + 60
        if run and ((hi - lo) // 60) * len(trial) > max_candles:
            yield run
            run = [m]
        else:
            run = trial
    if run:
        yield run


def cmd_fetch(*series_list):
    """Post-cutoff markets: /markets/candlesticks in batches. Pre-cutoff: one historical request each."""
    import concurrent.futures as cf
    cut = fetch.cutoff()
    for series in series_list or TESTED:
        ms = [m for m in sample(series) if (decision_ts(m) % 60) == 0]
        ms = [m for m in ms if not os.path.exists(candle_path(series, m["ticker"]))]
        old = [m for m in ms if ts(m.get("settlement_ts") or m["close_time"]) < cut]
        new = sorted((m for m in ms if ts(m.get("settlement_ts") or m["close_time"]) >= cut),
                     key=lambda m: ts(m["close_time"]))
        runs = list(batches(new))
        print(f"{series}: {len(ms)} to fetch: {len(old)} historical singles, {len(new)} in {len(runs)} batches", flush=True)

        def one(run):
            lo = min(decision_ts(x) for x in run) - 180
            hi = max(decision_ts(x) for x in run) + 60
            try:
                d = get(f"{KALSHI}/markets/candlesticks", {"market_tickers": ",".join(m["ticker"] for m in run),
                                                           "start_ts": lo, "end_ts": hi, "period_interval": 1})
            except Exception as e:  # noqa: BLE001  (missing data stays missing)
                return [f"{run[0]['ticker']}..{run[-1]['ticker']}: {e}"]
            got = {m["market_ticker"]: m["candlesticks"] for m in d.get("markets", [])}
            for m in run:
                if m["ticker"] in got:
                    save(candle_path(series, m["ticker"]), {"ticker": m["ticker"], "candlesticks": got[m["ticker"]]})
            return [f"{m['ticker']}: absent from batch response" for m in run if m["ticker"] not in got]

        errors, done = [], 0
        with cf.ThreadPoolExecutor(2) as ex:
            for errs in ex.map(one, runs):
                errors.extend(errs)
                done += 1
                if done % 50 == 0:
                    print(f"  batches {done}/{len(runs)} ({len(errors)} errors)", flush=True)
        if errors:
            save(os.path.join(OUT, "xm-candles", series + "-batch-errors.json"), errors)
        print(f"  batches done; {len(errors)} errors", flush=True)
        fetch.fetch_candles(series, old, os.path.join("xm-candles", series),
                            lambda m: (decision_ts(m) - 180, decision_ts(m) + 60), 1, workers=3)


def trades_for(series, markets):
    excluded = collections.Counter()
    trades = []
    for mk in markets:
        t = decision_ts(mk)
        if t % 60:
            excluded["decision_not_on_minute"] += 1
            continue
        path = candle_path(series, mk["ticker"])
        if not os.path.exists(path):
            excluded["candles_missing"] += 1
            continue
        q, why = exact_quote(json.load(open(path))["candlesticks"], t)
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
        trades.append({"ticker": mk["ticker"], "close": ts(mk["close_time"]), "day": mk["close_time"][:10],
                       "tail": tail, "price": price, "win": win, "gross": win - price,
                       "net": win - price - fee(price), "maker_gross": win - maker_price})
    return trades, excluded


def passes(st):
    return st.get("trades", 0) > 0 and st["mean_net"] > 0 and st["net_95ci_day_bootstrap"][0] > 0


def score_series(series, markets, trades, excluded):
    from btc15m_round2 import stats  # same statistics as round 2
    closes = sorted(m["close_time"] for m in markets)
    median = closes[len(closes) // 2]
    first = [t for t in trades if t["close"] < ts(median)]
    second = [t for t in trades if t["close"] >= ts(median)]
    out = {"markets": len(markets), "first_close": closes[0], "last_close": closes[-1],
           "exclusions": dict(excluded), "all": stats(trades),
           "halves": {"split_at_close": median, "first": stats(first), "second": stats(second)}}
    for tail in ("yes_longshot_buy_no", "no_longshot_buy_yes"):
        out[tail] = stats([t for t in trades if t["tail"] == tail])
    out["passed"] = passes(out["halves"]["first"]) and passes(out["halves"]["second"])
    by_month = collections.defaultdict(list)
    for t in trades:
        by_month[t["day"][:7]].append(t["net"])
    out["net_by_month"] = {k: round(mean(v), 4) for k, v in sorted(by_month.items())}
    by_price = collections.defaultdict(list)
    for t in trades:
        by_price[f"{int(t['price'] * 100) // 2 * 2:02d}"].append(t["net"])
    out["net_by_price_2c_bin"] = {k: [len(v), round(mean(v), 4)] for k, v in sorted(by_price.items())}
    return out


def cmd_score(*series_list):
    series_list = list(series_list or TESTED)
    report = {"rule": "L10", "cut_offs": [LOW, HIGH], "life_fraction": "2/3", "fee": "0.07 x multiplier x P x (1-P)",
              "pass_rule": "mean net > 0 and day-block bootstrap 95% CI low > 0 in both chronological halves",
              "sample_caps": TESTED,
              "discovery": [r for r in load("l10-cross-market-series.json") if r["settled_markets"] >= MIN_MARKETS],
              "series": {}}
    for series in series_list:
        ms = sample(series)
        trades, excluded = trades_for(series, ms)
        report["series"][series] = score_series(series, ms, trades, excluded)
        a = report["series"][series]["all"]
        print(f"{series}: markets={len(ms)} trades={a.get('trades')} mean_net={a.get('mean_net')} "
              f"ci={a.get('net_95ci_day_bootstrap')} passed={report['series'][series]['passed']}", flush=True)
        with open(os.path.join(DATA, f"l10-cross-market-rows-{series}.json"), "w") as f:
            json.dump(trades, f)
    # Reference: KXBTC15M round 2 sample under this (stricter) pass rule, descriptive only.
    from btc15m_round2 import trades_for as btc_trades_for
    btc = [m for m in load("btc15m-round2-markets.json") if ts(m["close_time"]) < ts("2026-09-08T00:00:00Z")]
    bt, bx = btc_trades_for(btc)
    report["reference_KXBTC15M_round2"] = score_series("KXBTC15M", btc, bt, bx)
    from btc15m_round2 import stats
    pooled = [t for s_ in series_list for t in json.load(open(os.path.join(DATA, f"l10-cross-market-rows-{s_}.json")))]
    report["pooled_secondary"] = {"all": stats(pooled)}
    for tail in ("yes_longshot_buy_no", "no_longshot_buy_yes"):
        report["pooled_secondary"][tail] = stats([t for t in pooled if t["tail"] == tail])
    tested = series_list
    npass = sum(1 for s in tested if report["series"][s]["passed"])
    report["aggregate"] = {"series_tested": len(tested), "series_passed": npass,
                           "passed_at_least_half": npass * 2 >= len(tested) and len(tested) > 0}
    out = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results")
    os.makedirs(out, exist_ok=True)
    with open(os.path.join(out, "l10-cross-market.json"), "w") as f:
        json.dump(report, f, indent=1)
    print(json.dumps(report["aggregate"]))


def cmd_render():
    """Markdown tables for the results section of the doc, from the results JSON."""
    r = json.load(open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "results", "l10-cross-market.json")))

    def row(label, st):
        if not st.get("trades"):
            return f"| {label} | 0 | | | | | | |"
        lo, hi = st["net_95ci_day_bootstrap"]
        return (f"| {label} | {st['trades']:,} | {st['days']} | {st['hit_rate'] * 100:.1f}% | {st['mean_price']:.3f} | "
                f"{st['mean_fee']:.4f} | {st['mean_net']:+.4f} | {lo:+.4f} to {hi:+.4f} |")

    head = ("| Sample | Trades | Days | Hit rate | Mean price | Mean fee | Net per contract | 95% day interval |\n"
            "|---|---|---|---|---|---|---|---|")
    print("### Per-series verdicts\n")
    print("| Series | Markets | Excluded | Trades | Net per contract | First half net (95% interval) | Second half net (95% interval) | Verdict |")
    print("|---|---|---|---|---|---|---|---|")
    items = list(r["series"].items()) + [("KXBTC15M (round 2 sample, reference)", r["reference_KXBTC15M_round2"])]
    for name, sr in items:
        a, f, g = sr["all"], sr["halves"]["first"], sr["halves"]["second"]
        ex = sum(sr["exclusions"].values())
        def half(h):
            return f"{h['mean_net']:+.4f} ({h['net_95ci_day_bootstrap'][0]:+.4f} to {h['net_95ci_day_bootstrap'][1]:+.4f})" if h.get("trades") else "no trades"
        print(f"| {name} | {sr['markets']:,} | {ex} | {a.get('trades', 0):,} | {a.get('mean_net', float('nan')):+.4f} | "
              f"{half(f)} | {half(g)} | {'**pass**' if sr['passed'] else 'fail'} |")
    for name, sr in items:
        print(f"\n### {name}\n")
        print(f"Sample closes {sr['first_close']} to {sr['last_close']}; split at {sr['halves']['split_at_close']}. "
              f"Exclusions: {sr['exclusions']}.\n")
        print(head)
        print(row("Whole sample", sr["all"]))
        print(row("First half (development)", sr["halves"]["first"]))
        print(row("Second half (holdout)", sr["halves"]["second"]))
        print(row("Tail: YES long shot, buy NO", sr["yes_longshot_buy_no"]))
        print(row("Tail: NO long shot, buy YES", sr["no_longshot_buy_yes"]))
        print(f"\nMaker sensitivity (fill at mid, no fee): {sr['all'].get('maker_sensitivity_mean_gross_at_mid', float('nan')):+.4f}. "
              "Net by month: " + ", ".join(f"{k} {v:+.4f}" for k, v in sr["net_by_month"].items()) + ".")
    print("\n### Net per contract by 2-cent price bin (trades in brackets)\n")
    print("| Price | " + " | ".join(n.split(" ")[0] for n, _ in items) + " |")
    print("|---|" + "---|" * len(items))
    for b in ("86", "88", "90", "92", "94", "96", "98"):
        cells = []
        for _, sr in items:
            v = sr["net_by_price_2c_bin"].get(b)
            cells.append(f"{v[1]:+.4f} ({v[0]:,})" if v else "")
        print(f"| 0.{b}–0.{int(b) + 1} | " + " | ".join(cells) + " |")
    print("\n### Trade rate and tails by series\n")
    print("| Series | Trades / markets | Hit rate | Mean price | Buy-NO tail net (95%) | Buy-YES tail net (95%) |")
    print("|---|---|---|---|---|---|")
    for n, sr in items:
        a, bn, by = sr["all"], sr["yes_longshot_buy_no"], sr["no_longshot_buy_yes"]
        def ci(st):
            return f"{st['mean_net']:+.4f} ({st['net_95ci_day_bootstrap'][0]:+.4f} to {st['net_95ci_day_bootstrap'][1]:+.4f})"
        print(f"| {n.split(' ')[0]} | {a['trades']:,} / {sr['markets']:,} = {a['trades'] / sr['markets'] * 100:.0f}% | "
              f"{a['hit_rate'] * 100:.1f}% | {a['mean_price']:.3f} | {ci(bn)} | {ci(by)} |")
    print("\n### Pooled over the seven series (descriptive)\n")
    print(head)
    ps = r["pooled_secondary"]
    print(row("All seven series", ps["all"]))
    print(row("Tail: YES long shot, buy NO", ps["yes_longshot_buy_no"]))
    print(row("Tail: NO long shot, buy YES", ps["no_longshot_buy_yes"]))
    print("\nAggregate:", r["aggregate"])


if __name__ == "__main__":
    {"discover": cmd_discover, "fetch": cmd_fetch, "score": cmd_score, "render": cmd_render}[sys.argv[1]](*sys.argv[2:])
