"""Model-free consistency scan inside Kalshi events: one-of-N sums, ladder monotonicity, range = ladder difference.

Usage (repository root):
    python3 -I research/kalshi/consistency_arb.py sample   # print the fixed sample and request budget (no price read)
    python3 -I research/kalshi/consistency_arb.py fetch    # 1-minute candles for every leg, batch endpoint, cached
    python3 -I research/kalshi/consistency_arb.py score    # pre-registered scoring -> results/consistency-arb.json
    python3 -I research/kalshi/consistency_arb.py render   # markdown tables for the doc

Public, credential-free GETs only, cached under storage/app/private/research/kalshi/arb-candles/.
Follows "Consistency pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
Reuses the cross-market throttle (2 requests/s, quiet 20 s at every fifth minute).
"""
import bisect
import collections
import concurrent.futures as cf
import json
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import l10_cross_market as xm  # noqa: E402  (installs the throttle on fetch.get at import)
from common import DATA, load, mean, ts  # noqa: E402
from fetch import KALSHI, OUT, save  # noqa: E402

CUTOFF = ts("2026-10-11T00:00:00Z")
TAKER = 0.07
MIN_PROFIT = 0.01
PASS_SHARE = 0.05
LEAD = "KXCRYPTOLEAD15M"
LADDERS = {"KXBTCD": ("KXBTC", 188), "KXETHD": ("KXETH", 300)}
PRIMARY = {"fifteen": (10, 5), "hourly": (40, 20)}  # minutes before close
ALL_MINUTES = {"fifteen": range(14, 0, -1), "hourly": range(59, 0, -1)}
MAX_TICKERS, MAX_CANDLES = 100, 10000
RESULTS = os.path.join(os.path.dirname(os.path.abspath(__file__)), "results", "consistency-arb.json")


def fee_multiplier(series):
    rows = {r["series"]: r for r in load("l10-cross-market-series.json")}
    return float(rows[series]["fee_multiplier"])


def fee(price, mult):
    return TAKER * mult * price * (1 - price)


def events_of(series):
    by = collections.defaultdict(list)
    for m in xm.list_markets(series)["markets"]:
        by[m["event_ticker"]].append(m)
    return by


def sample():
    """The pre-registered sample: {kind: [event dicts]} chosen from cached listings only."""
    out = {"lead": [], "hourly": []}
    for e, legs in events_of(LEAD).items():
        close = ts(legs[0]["close_time"])
        if close >= CUTOFF and len(legs) == 5 and sum(m["result"] == "yes" for m in legs) == 1:
            out["lead"].append({"event": e, "series": LEAD, "close": close, "legs": sorted(legs, key=lambda m: m["ticker"])})
    out["lead"].sort(key=lambda x: x["close"])
    for ladder, (rng, n) in LADDERS.items():
        a, b = events_of(ladder), events_of(rng)
        ha = {ts(v[0]["close_time"]): v for v in a.values() if len(v) == n and ts(v[0]["close_time"]) >= CUTOFF}
        hb = {ts(v[0]["close_time"]): v for v in b.values() if len(v) == n and ts(v[0]["close_time"]) >= CUTOFF}
        for close in sorted(set(ha) & set(hb)):
            out["hourly"].append({"event": ha[close][0]["event_ticker"], "ladder": ladder, "range": rng, "close": close,
                                  "ladder_legs": sorted(ha[close], key=lambda m: float(m["floor_strike"])),
                                  "range_legs": hb[close]})
    return out


def cache_path(kind, series, event):
    return os.path.join(OUT, "arb-candles", series, event + ".json")


def lead_batches(events):
    """Consecutive Coin Race events sharing one batch call: window minutes x tickers <= MAX_CANDLES."""
    run = []
    for ev in events:
        trial = run + [ev]
        lo = min(x["close"] for x in trial) - 900 - 120
        hi = max(x["close"] for x in trial)
        if run and (((hi - lo) // 60) * 5 * len(trial) > MAX_CANDLES or 5 * len(trial) > MAX_TICKERS):
            yield run
            run = [ev]
        else:
            run = trial
    if run:
        yield run


def batch_get(tickers, lo, hi):
    d = xm.get(f"{KALSHI}/markets/candlesticks", {"market_tickers": ",".join(tickers), "start_ts": lo, "end_ts": hi,
                                                   "period_interval": 1})
    return {m["market_ticker"]: m["candlesticks"] for m in d.get("markets", [])}


def cmd_sample():
    s = sample()
    print(f"{LEAD}: {len(s['lead'])} events, {len(list(lead_batches(s['lead'])))} batch calls")
    for ladder, (rng, n) in LADDERS.items():
        hs = [h for h in s["hourly"] if h["ladder"] == ladder]
        per = -(-n // MAX_TICKERS)
        print(f"{ladder}+{rng}: {len(hs)} hours x {2 * per} calls = {len(hs) * 2 * per}")


def cmd_fetch():
    s = sample()
    jobs = []
    for run in lead_batches(s["lead"]):
        todo = [ev for ev in run if not os.path.exists(cache_path("lead", LEAD, ev["event"]))]
        if todo:
            lo = min(x["close"] for x in run) - 900 - 120
            hi = max(x["close"] for x in run)
            jobs.append(("lead", todo, lo, hi))
    for h in s["hourly"]:
        for series, legs in ((h["ladder"], h["ladder_legs"]), (h["range"], h["range_legs"])):
            if not os.path.exists(cache_path("hourly", series, h["event"])):
                jobs.append(("hourly", (series, h["event"], legs), h["close"] - 62 * 60, h["close"]))
    print(f"{len(jobs)} jobs", flush=True)

    def one(job):
        kind, payload, lo, hi = job
        try:
            if kind == "lead":
                got = batch_get([m["ticker"] for ev in payload for m in ev["legs"]], lo, hi)
                for ev in payload:
                    save(cache_path(kind, LEAD, ev["event"]),
                         {m["ticker"]: got.get(m["ticker"]) for m in ev["legs"]})
                return 1, [m["ticker"] for ev in payload for m in ev["legs"] if m["ticker"] not in got]
            series, event, legs = payload
            tickers = [m["ticker"] for m in legs]
            got = {}
            for i in range(0, len(tickers), MAX_TICKERS):
                got.update(batch_get(tickers[i:i + MAX_TICKERS], lo, hi))
            save(cache_path(kind, series, event), {t: got.get(t) for t in tickers})
            return -(-len(tickers) // MAX_TICKERS), [t for t in tickers if t not in got]
        except Exception as e:  # noqa: BLE001  (missing data stays missing)
            return 0, [f"{kind} {str(payload)[:80]}: {e}"]

    requests, missing, done = 0, [], 0
    with cf.ThreadPoolExecutor(2) as ex:
        for n, miss in ex.map(one, jobs):
            requests += n
            missing.extend(miss)
            done += 1
            if done % 50 == 0:
                print(f"  jobs {done}/{len(jobs)}, requests {requests}, missing {len(missing)}", flush=True)
    save(os.path.join(OUT, "arb-candles", "missing.json"), missing)
    print(f"done: {requests} requests, {len(missing)} tickers missing or failed", flush=True)


def num(obj, name):
    if obj is None:
        return None
    v = obj.get(name, obj.get(name + "_dollars", obj.get(name + "_fp")))
    return None if v is None else float(v)


def quotes(cands):
    """ticker candles -> {end_ts: (bid, ask, open_interest, volume)} or None if no candles."""
    if not cands:
        return None
    out = {}
    for c in cands:
        bid, ask = num(c.get("yes_bid"), "close"), num(c.get("yes_ask"), "close")
        oi = c.get("open_interest", c.get("open_interest_fp"))
        vol = c.get("volume", c.get("volume_fp"))
        out[int(c["end_period_ts"])] = (bid, ask, float(oi) if oi is not None else None, float(vol) if vol is not None else None)
    return out


CARRY_FORWARD = False  # descriptive sensitivity only: use the last candle at or before t instead of the exact minute


def leg(q, t):
    """Usable quote at t or a reason: both sides present, bid <= ask."""
    if q is None:
        return None, "no_candles"
    c = q.get(t)
    if c is None and CARRY_FORWARD:
        keys = q.get("_sorted")
        if keys is None:
            keys = q["_sorted"] = sorted(k for k in q if isinstance(k, int))
        i = bisect.bisect_right(keys, t)
        c = q[keys[i - 1]] if i else None
    if c is None:
        return None, "no_candle_at_minute"
    bid, ask = c[0], c[1]
    if bid is None or ask is None:
        return None, "missing_side"
    if bid > ask:
        return None, "crossed"
    return c, None


class Tally:
    """Per identity and series: sets at primary minutes, qualifying violations, all-minute durations."""

    def __init__(self):
        self.events = 0
        self.primary = {}  # minute -> counters
        self.sets = []  # (event, minute, profit, min_oi, min_vol, realized_ok, tag) for evaluated sets at primary minutes
        self.unevaluable = collections.Counter()
        self.durations = []  # consecutive-minute runs of qualifying violations (all-minutes scan)
        self.violation_minutes = collections.Counter()  # event -> minutes with >= 1 qualifying set
        self.any_minute_events = set()
        self.best_per_event = []  # best profit of any set over all minutes, per event (how far from arbitrage)
        self.all_minute_qualifying = []  # (event, minute, profit, tag) over all minutes

    def add_primary(self, event, minute, results):
        p = self.primary.setdefault(minute, collections.Counter())
        p["events"] += 1
        evaluated = [r for r in results if r[0] is not None]
        for r in results:
            if r[0] is None:
                self.unevaluable[f"{minute}:{r[1]}"] += 1
        p["sets_checked"] += len(evaluated)
        p["sets_unevaluable"] += len(results) - len(evaluated)
        if evaluated:
            p["events_evaluable"] += 1
        q = [r for r in evaluated if r[0] >= MIN_PROFIT]
        sub = [r for r in evaluated if 0 < r[0] < MIN_PROFIT]
        p["qualifying_sets"] += len(q)
        p["positive_subcent_sets"] += len(sub)
        if q:
            p["events_with_qualifying"] += 1
        for profit, why, oi, vol, ok, tag in evaluated:
            self.sets.append((event, minute, profit, oi, vol, ok, tag))

    def add_all_minutes(self, event, per_set_flags):
        """per_set_flags: {set_key: {minute: qualifying bool}} over the all-minutes scan."""
        minutes_hit = set()
        for key, flags in per_set_flags.items():
            run = 0
            for m in sorted(flags, reverse=True):  # from far before close to just before close
                if flags[m]:
                    run += 1
                    minutes_hit.add(m)
                else:
                    if run:
                        self.durations.append(run)
                    run = 0
            if run:
                self.durations.append(run)
        if minutes_hit:
            self.violation_minutes[event] = len(minutes_hit)
            self.any_minute_events.add(event)

    def report(self):
        out = {"events": self.events, "primary_minutes": {}, "unevaluable_reasons": dict(self.unevaluable)}
        for minute, p in sorted(self.primary.items(), reverse=True):
            q = [s for s in self.sets if s[1] == minute and s[2] >= MIN_PROFIT]
            ev = p["events_evaluable"]
            out["primary_minutes"][str(minute)] = {
                **dict(p),
                "share_events_with_qualifying": (p["events_with_qualifying"] / ev) if ev else None,
                "share_sets_qualifying": (p["qualifying_sets"] / p["sets_checked"]) if p["sets_checked"] else None,
                "qualifying_profit_cents": pct([s[2] * 100 for s in q]),
                "realized_payoff_mismatches": sum(1 for s in q if not s[5]),
            }
        evaluated = [s for s in self.sets]
        q = [s for s in evaluated if s[2] >= MIN_PROFIT]
        ois = sorted(s[3] for s in evaluated if s[3] is not None)
        p25 = ois[len(ois) // 4] if ois else None
        out["thin_books"] = {
            "sets_evaluated_both_minutes": len(evaluated),
            "min_open_interest_p25_all_sets": p25,
            "median_min_open_interest_all_sets": ois[len(ois) // 2] if ois else None,
            "median_min_open_interest_qualifying": (sorted(s[3] for s in q if s[3] is not None) or [None])[len(q) // 2] if q else None,
            "share_qualifying_below_p25": (sum(1 for s in q if s[3] is not None and s[3] < p25) / len(q)) if q and p25 is not None else None,
            "median_min_volume_all_sets": pct([s[4] for s in evaluated if s[4] is not None]).get("median"),
            "median_min_volume_qualifying": pct([s[4] for s in q if s[4] is not None]).get("median"),
        }
        share = max((v["share_events_with_qualifying"] or 0) for v in out["primary_minutes"].values()) if out["primary_minutes"] else 0
        bests = sorted(self.best_per_event)
        out["all_minutes"] = {
            "events_with_any_qualifying_minute": len(self.any_minute_events),
            "qualifying_set_minutes": len(self.all_minute_qualifying),
            "qualifying_set_minutes_by_tag": dict(collections.Counter(x[3] for x in self.all_minute_qualifying)),
            "qualifying_profit_cents_all_minutes": pct([x[2] * 100 for x in self.all_minute_qualifying]),
            "best_profit_per_event_cents": {"n": len(bests), "median": bests[len(bests) // 2] * 100 if bests else None,
                                            "p90": bests[int(0.9 * len(bests))] * 100 if bests else None,
                                            "p99": bests[int(0.99 * len(bests))] * 100 if bests else None,
                                            "max": bests[-1] * 100 if bests else None},
            "violation_minutes_per_event": pct(list(self.violation_minutes.values())),
            "qualifying_run_length_minutes": pct(self.durations),
            "runs": len(self.durations),
        }
        out["max_share_events_with_qualifying_at_primary"] = share
        out["verdict"] = "exploitable_inconsistency" if share >= PASS_SHARE else "no_exploitable_inconsistency"
        return out


def pct(xs):
    if not xs:
        return {"n": 0}
    xs = sorted(xs)
    n = len(xs)
    return {"n": n, "median": xs[n // 2], "p90": xs[min(n - 1, int(0.9 * n))], "max": xs[-1], "mean": mean(xs)}


def lead_sets(legs, qs, t, mult):
    """One-of-N at minute t: [(profit, reason, min_oi, min_vol, realized_ok, tag)] for buy-all-YES and buy-all-NO."""
    got = []
    for m in legs:
        c, why = leg(qs[m["ticker"]], t)
        if c is None:
            return [(None, why, None, None, None, "yes_sum"), (None, why, None, None, None, "no_sum")]
        got.append((c, 1 if m["result"] == "yes" else 0))
    oi = min((c[2] for c, _ in got if c[2] is not None), default=None)
    vol = min((c[3] for c, _ in got if c[3] is not None), default=None)
    n = len(got)
    asks = [c[1] for c, _ in got]
    bids = [c[0] for c, _ in got]
    ys = sum(y for _, y in got)
    p_yes = 1 - sum(asks) - sum(fee(a, mult) for a in asks)
    p_no = sum(bids) - 1 - sum(fee(1 - b, mult) for b in bids)
    return [(p_yes, None, oi, vol, ys == 1, "yes_sum"), (p_no, None, oi, vol, (n - ys) == n - 1, "no_sum")]


def ladder_sets(legs, qs, t, mult, any_pair=False):
    """Adjacent-strike monotonicity at minute t; with any_pair, each strike against the best bid above it."""
    out = []
    quoted = []
    for m in legs:
        c, why = leg(qs[m["ticker"]], t)
        quoted.append((m, c, why))
    if any_pair:
        best = None  # running max bid over higher strikes, scanning from the top
        for m, c, why in reversed(quoted):
            if c is not None and best is not None:
                bid_hi, oi_hi, vol_hi, y_hi = best
                profit = bid_hi - c[1] - fee(c[1], mult) - fee(1 - bid_hi, mult)
                y = 1 if m["result"] == "yes" else 0
                out.append((profit, None, min_none(c[2], oi_hi), min_none(c[3], vol_hi), y + (1 - y_hi) >= 1, "any_pair"))
            if c is not None and (best is None or c[0] > best[0]):
                best = (c[0], c[2], c[3], 1 if m["result"] == "yes" else 0)
        return out
    for (m1, c1, w1), (m2, c2, w2) in zip(quoted, quoted[1:]):
        if c1 is None or c2 is None:
            out.append((None, w1 or w2, None, None, None, "adjacent"))
            continue
        profit = c2[0] - c1[1] - fee(c1[1], mult) - fee(1 - c2[0], mult)
        y1, y2 = (1 if m1["result"] == "yes" else 0), (1 if m2["result"] == "yes" else 0)
        out.append((profit, None, min_none(c1[2], c2[2]), min_none(c1[3], c2[3]), y1 + (1 - y2) >= 1, "adjacent"))
    return out


def min_none(*xs):
    xs = [x for x in xs if x is not None]
    return min(xs) if xs else None


def match_ranges(ladder_legs, range_legs):
    """[(between market, lower ladder market, upper ladder market)] and tail pairs [(tail, ladder end, kind)]."""
    by_strike = {round(float(m["floor_strike"]), 2): m for m in ladder_legs}
    triples, tails = [], []
    for b in range_legs:
        if b["strike_type"] == "between":
            lo, hi = by_strike.get(round(float(b["floor_strike"]) - 0.01, 2)), by_strike.get(round(float(b["cap_strike"]), 2))
            if lo is not None and hi is not None:
                triples.append((b, lo, hi))
        elif b["strike_type"] == "less":
            a = by_strike.get(round(float(b["cap_strike"]) - 0.01, 2))
            if a is not None:
                tails.append((b, a, "less_is_no_of_lowest"))
        elif b["strike_type"] == "greater":
            a = by_strike.get(round(float(b["floor_strike"]), 2))
            if a is not None:
                tails.append((b, a, "greater_duplicates_highest"))
    return triples, tails


def range_sets(triples, qs, t, mult):
    out = []
    for b, lo, hi in triples:
        cb, wb = leg(qs[b["ticker"]], t)
        cl, wl = leg(qs[lo["ticker"]], t)
        ch, wh = leg(qs[hi["ticker"]], t)
        if cb is None or cl is None or ch is None:
            why = wb or wl or wh
            out += [(None, why, None, None, None, "set1"), (None, why, None, None, None, "set2")]
            continue
        yb, yl, yh = (1 if b["result"] == "yes" else 0), (1 if lo["result"] == "yes" else 0), (1 if hi["result"] == "yes" else 0)
        oi, vol = min_none(cb[2], cl[2], ch[2]), min_none(cb[3], cl[3], ch[3])
        # set 1: B YES + A_hi YES + A_lo NO, pays 1
        p1 = cl[0] - ch[1] - cb[1] - fee(cb[1], mult) - fee(ch[1], mult) - fee(1 - cl[0], mult)
        out.append((p1, None, oi, vol, yb + yh + (1 - yl) == 1, "set1"))
        # set 2: B NO + A_lo YES + A_hi NO, pays 2
        p2 = cb[0] + ch[0] - cl[1] - fee(1 - cb[0], mult) - fee(cl[1], mult) - fee(1 - ch[0], mult)
        out.append((p2, None, oi, vol, (1 - yb) + yl + (1 - yh) == 2, "set2"))
    return out


def tail_sets(tails, qs, t, mult):
    out = []
    for b, a, kind in tails:
        cb, wb = leg(qs[b["ticker"]], t)
        ca, wa = leg(qs[a["ticker"]], t)
        if cb is None or ca is None:
            out.append((None, wb or wa, None, None, None, kind))
            continue
        yb, ya = (1 if b["result"] == "yes" else 0), (1 if a["result"] == "yes" else 0)
        oi, vol = min_none(cb[2], ca[2]), min_none(cb[3], ca[3])
        if kind == "less_is_no_of_lowest":  # B YES + A YES pays 1; B NO + A NO pays 1
            out.append((1 - cb[1] - ca[1] - fee(cb[1], mult) - fee(ca[1], mult), None, oi, vol, yb + ya == 1, kind))
            out.append((cb[0] + ca[0] - 1 - fee(1 - cb[0], mult) - fee(1 - ca[0], mult), None, oi, vol, (1 - yb) + (1 - ya) == 1, kind))
        else:  # duplicates: B YES + A NO pays 1; B NO + A YES pays 1
            out.append((ca[0] - cb[1] - fee(cb[1], mult) - fee(1 - ca[0], mult), None, oi, vol, yb + (1 - ya) == 1, kind))
            out.append((cb[0] - ca[1] - fee(ca[1], mult) - fee(1 - cb[0], mult), None, oi, vol, (1 - yb) + ya == 1, kind))
    return out


def scan(tally, event, close, kind, sets_at):
    """Primary minutes into the tally; all minutes into per-set qualifying flags."""
    tally.events += 1
    for minute in PRIMARY[kind]:
        tally.add_primary(event, minute, sets_at(close - 60 * minute))
    flags = collections.defaultdict(dict)
    best = None
    for minute in ALL_MINUTES[kind]:
        for i, r in enumerate(sets_at(close - 60 * minute)):
            ok = r[0] is not None and r[0] >= MIN_PROFIT
            flags[(r[5], i)][minute] = ok
            if ok:
                tally.all_minute_qualifying.append((event, minute, r[0], r[5]))
            if r[0] is not None and (best is None or r[0] > best):
                best = r[0]
    if best is not None:
        tally.best_per_event.append(best)
    tally.add_all_minutes(event, flags)


def load_cache(kind, series, event):
    path = cache_path(kind, series, event)
    if not os.path.exists(path):
        return None
    return {t: quotes(c) for t, c in json.load(open(path)).items()}


def cmd_score():
    s = sample()
    tallies = collections.defaultdict(Tally)
    missing_files = collections.Counter()
    rows = []  # qualifying violations at primary minutes, for the cache dir
    mult = fee_multiplier(LEAD)
    global CARRY_FORWARD
    for ev in s["lead"]:
        qs = load_cache("lead", LEAD, ev["event"])
        if qs is None:
            missing_files[LEAD] += 1
            continue
        for CARRY_FORWARD, suffix in ((False, ""), (True, "_carry_forward_descriptive")):
            scan(tallies[("one_of_n" + suffix, LEAD)], ev["event"], ev["close"], "fifteen",
                 lambda t: lead_sets(ev["legs"], qs, t, mult))
    for h in s["hourly"]:
        ql, qr = load_cache("hourly", h["ladder"], h["event"]), load_cache("hourly", h["range"], h["event"])
        if ql is None or qr is None:
            missing_files[h["ladder"]] += ql is None
            missing_files[h["range"]] += qr is None
            continue
        qs = {**ql, **qr}
        ml, mr = fee_multiplier(h["ladder"]), fee_multiplier(h["range"])
        triples, tails = match_ranges(h["ladder_legs"], h["range_legs"])
        for CARRY_FORWARD, suffix in ((False, ""), (True, "_carry_forward_descriptive")):
            scan(tallies[("ladder_adjacent" + suffix, h["ladder"])], h["event"], h["close"], "hourly",
                 lambda t: ladder_sets(h["ladder_legs"], qs, t, ml))
            scan(tallies[("range_vs_ladder" + suffix, h["range"])], h["event"], h["close"], "hourly",
                 lambda t: range_sets(triples, qs, t, max(ml, mr)))
        CARRY_FORWARD = False
        scan(tallies[("ladder_any_pair_descriptive", h["ladder"])], h["event"], h["close"], "hourly",
             lambda t: ladder_sets(h["ladder_legs"], qs, t, ml, any_pair=True))
        scan(tallies[("range_tails_descriptive", h["range"])], h["event"], h["close"], "hourly",
             lambda t: tail_sets(tails, qs, t, max(ml, mr)))
    report = {"recorded": "see doc section 'Consistency pre-registration' (2026-12-12)",
              "min_profit_per_set": MIN_PROFIT, "pass_share_of_events": PASS_SHARE, "fee": "0.07 x multiplier x P x (1-P) per leg",
              "primary_minutes_before_close": PRIMARY, "sample": {
                  LEAD: {"events": len(s["lead"]), "first_close": iso(s["lead"][0]["close"]), "last_close": iso(s["lead"][-1]["close"])},
                  **{lad: {"hours": len([h for h in s["hourly"] if h["ladder"] == lad]),
                           "first_close": iso(min(h["close"] for h in s["hourly"] if h["ladder"] == lad)),
                           "last_close": iso(max(h["close"] for h in s["hourly"] if h["ladder"] == lad))} for lad in LADDERS}},
              "missing_cache_files": dict(missing_files), "identities": {}}
    for (identity, series), t in sorted(tallies.items()):
        r = t.report()
        report["identities"][f"{identity}:{series}"] = r
        for e, minute, profit, oi, vol, ok, tag in t.sets:
            if profit >= MIN_PROFIT and "descriptive" not in identity:
                rows.append({"identity": identity, "series": series, "event": e, "minute": minute, "profit": profit,
                             "min_open_interest": oi, "min_volume": vol, "realized_ok": ok, "tag": tag})
        print(f"{identity:32} {series:16} events={r['events']} verdict={r['verdict']} max_share={r['max_share_events_with_qualifying_at_primary']:.4f}",
              flush=True)
    primary = {k: v for k, v in report["identities"].items() if "descriptive" not in k}
    report["aggregate"] = {
        "identities_scored": len(primary),
        "identities_passing": sum(1 for v in primary.values() if v["verdict"] == "exploitable_inconsistency"),
        "research_question_any_exploitable": any(v["verdict"] == "exploitable_inconsistency" for v in primary.values()),
    }
    os.makedirs(os.path.dirname(RESULTS), exist_ok=True)
    with open(RESULTS, "w") as f:
        json.dump(report, f, indent=1)
    with open(os.path.join(DATA, "consistency-arb-rows.json"), "w") as f:
        json.dump(rows, f)
    print(json.dumps(report["aggregate"]))


def iso(t):
    import datetime as dt
    return dt.datetime.fromtimestamp(t, dt.timezone.utc).strftime("%Y-%m-%dT%H:%MZ")


def cmd_render():
    r = json.load(open(RESULTS))
    print("| Identity | Series | Events | Minute | Evaluable events | Sets checked | Qualifying sets | Events with a qualifying set | Sub-cent positive sets | Qualifying size (cents: median / max) | Verdict |")
    print("|---|---|---|---|---|---|---|---|---|---|---|")
    for key, v in r["identities"].items():
        identity, series = key.split(":")
        for minute, p in v["primary_minutes"].items():
            size = p["qualifying_profit_cents"]
            sz = f"{size['median']:.2f} / {size['max']:.2f}" if size.get("n") else "–"
            share = p["share_events_with_qualifying"]
            print(f"| {identity} | {series} | {v['events']:,} | T-{minute} | {p.get('events_evaluable', 0):,} | {p.get('sets_checked', 0):,} | "
                  f"{p.get('qualifying_sets', 0):,} | {p.get('events_with_qualifying', 0):,} ({share * 100:.2f}%) | {p.get('positive_subcent_sets', 0):,} | {sz} | "
                  f"{'**exploitable**' if v['verdict'] == 'exploitable_inconsistency' else 'none'} |" if share is not None else
                  f"| {identity} | {series} | {v['events']:,} | T-{minute} | 0 | 0 | 0 | 0 | 0 | – | none |")
    print("\n| Identity | Series | Events with any qualifying minute | Violation-minutes per event (median / max) | Run length, minutes (median / max) | Runs | Min open interest, all sets (median) | Min open interest, qualifying (median) | Qualifying below p25 (expected 25%) | Unevaluable reasons |")
    print("|---|---|---|---|---|---|---|---|---|---|")
    for key, v in r["identities"].items():
        identity, series = key.split(":")
        a, tb = v["all_minutes"], v["thin_books"]
        vm, rl = a["violation_minutes_per_event"], a["qualifying_run_length_minutes"]
        f = lambda d: f"{d['median']:.0f} / {d['max']:.0f}" if d.get("n") else "–"  # noqa: E731
        g = lambda x, fmt: (fmt % x) if x is not None else "–"  # noqa: E731
        agg = collections.Counter()
        for k2, c in v["unevaluable_reasons"].items():
            agg[k2.split(":")[1]] += c
        reasons = ", ".join(f"{k2} {c:,}" for k2, c in sorted(agg.items())) or "none"
        print(f"| {identity} | {series} | {a['events_with_any_qualifying_minute']:,} of {v['events']:,} | {f(vm)} | {f(rl)} | {a['runs']:,} | "
              f"{g(tb['median_min_open_interest_all_sets'], '%.0f')} | {g(tb['median_min_open_interest_qualifying'], '%.0f')} | "
              f"{g(tb['share_qualifying_below_p25'] * 100 if tb['share_qualifying_below_p25'] is not None else None, '%.0f%%')} | {reasons} |")
    print("\nAggregate:", r["aggregate"], "\nMissing cache files:", r["missing_cache_files"])


if __name__ == "__main__":
    {"sample": cmd_sample, "fetch": cmd_fetch, "score": cmd_score, "render": cmd_render}[sys.argv[1]](*sys.argv[2:])
