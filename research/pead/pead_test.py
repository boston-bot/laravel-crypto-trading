"""EH-003: post-earnings announcement drift in small and mid caps.

Usage (from the repository root or a worktree):
  python3 -I research/pead/pead_test.py coverage   # before any outcome is joined
  python3 -I research/pead/pead_test.py dev        # day 0 before 2024-01-01
  python3 -I research/pead/pead_test.py holdout    # once; refuses if pead-holdout.json exists

Follows the pre-registration in docs/mcp-trading/EDGE-HYPOTHESIS-REGISTER.md (EH-003).
Inputs come from research/pead/fetch.py (storage/app/private/research/pead/, MANIFEST.json).
Research only: floats, nothing here feeds a signal, size or order. Per-event rows stay in
the private storage; the committed results hold aggregates only.
"""
import array
import collections
import datetime as dt
import json
import math
import os
import random
import re
import sys
import zipfile
from zoneinfo import ZoneInfo

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import DATA, RESULTS, load_json, load_manifest, norm_ticker, save_json  # noqa: E402
import universe  # noqa: E402

SEED = 20261212
RESAMPLES = 2000
SPLIT = "2024-01-01"
NY = ZoneInfo("America/New_York")
OPEN_MIN, CLOSE_MIN = 9 * 60 + 30, 16 * 60
DEDUP_SESSIONS = 20
WARMUP_SESSIONS = 252
RANK_WINDOW = 252
RANK_MIN_EVENTS = 300
ENTRY, EXIT = 2, 61
ALT_EXITS = (21, 41)
MIN_PRICE = 5.0
CAP_LO, CAP_MID, CAP_HI = 100e6, 1e9, 5e9
MIN_DOLLAR_VOLUME = 1e6
VOLUME_SESSIONS = 60
COST_PER_SIDE = {"1B-5B": 0.0010 + 0.0005, "100M-1B": 0.0025 + 0.0005}
THRESHOLD_SPREAD = 0.010
THRESHOLD_LONG = 0.005
MDE_CLUSTER_FACTOR = 2.0
MDE_Z = 1.96
UNDERPOWERED_ABOVE = 0.025
NAN = float("nan")

# Implementation conventions where the entry's text leaves a mechanical choice. Each is
# recorded in every result file; see the dated notes in the register entry.
CONVENTIONS = {
    "acceptance_time_zone": "acceptanceDateTime is UTC (verified: after-17:30 Eastern acceptances carry the next filingDate); converted to America/New_York for the day-0 rule",
    "session_calendar": "sessions are the dates with an SPY SIP daily bar in the download window",
    "primary_symbol_per_cik": "a CIK with several listed Alpaca symbols (units, warrants, rights, preferreds, second classes, ETNs) is represented by the first of its tickers in company_tickers.json order, then submissions `tickers` order; only primary symbols form the universe and the equal-weighted benchmark",
    "event_form": "form exactly '8-K' (8-K/A excluded); items split on ',' include '2.02'",
    "dedup": "per CIK, events sorted by day 0 then acceptance time; an event whose day 0 is fewer than 20 sessions after the last kept event's day 0 is dropped; applied before the formation filters; filings before the bar window are not seen",
    "formation_prices": "the $5 and market-cap filters use the unadjusted (raw) SIP close of day +1; returns and EAR use split-adjusted closes",
    "shares_outstanding": "dei:EntityCommonStockSharesOutstanding facts filed strictly before day +1's date; the latest filed date, then the latest period end; ties take the last listed",
    "dollar_volume": "median of raw close x raw volume over the 60 sessions ending at day +1 inclusive; fewer than 60 bars in that span excludes the event",
    "ear_and_benchmark": "equal-weighted benchmark over sessions a..b = mean of adj(b)/adj(a)-1 over universe primary symbols that pass all three formation filters at session a (research lead answer 1, 2026-12-13) and have bars on both a and b; EAR uses a = day -1, holding uses a = entry (day +2); no trimming or winsorizing",
    "ranking_pool": "events passing the formation filters whose day +1 lies in the 252 sessions ending at this event's day +1 (inclusive, same-day events included); quintile = min(5, floor(5 x share of pool EARs strictly below this EAR) + 1); scored only if day 0 is at or after session 252 and the pool holds at least 300 events",
    "exit": "close of day +61, or the last split-adjusted bar on or before day +61 (an early exit if that is not day +61); the benchmark uses the same entry and exit sessions",
    "missing_bars": "an event without a bar on day -1, day +1 or day +2 is excluded and counted; an event whose EAR benchmark set is empty (day -1 in the first 59 sessions, before any stock has 60 bars of volume history) has an unknown EAR and is excluded and counted",
    "costs": "per side by market-cap bucket at formation ($1B-$5B: 15 bp; $100M-$1B: 30 bp), charged at entry and exit; Q5 net = excess - 2c; Q1 short net = -excess - 2c; Q5-Q1 = mean(Q5 net) + mean(Q1 short net)",
    "bootstrap": "calendar months of day 0 resampled with replacement (as many draws as months), 2,000 resamples, random.Random(20261212) per statistic, interval = sorted values at int(0.025n) and int(0.975n)-1",
    "mde": "1.96 x 2 (month clustering) x sd x sqrt(1/n_Q5 + 1/n_Q1), sd = development-period standard deviation of 60-session excess returns over the answer-1 benchmark stock-dates (start session in development, window inside the data)",
    "halves": "descriptive: each period split at the calendar midpoint between its first and last scored day 0",
}


# --------------------------------------------------------------------------- data

def load_bars(folder, symbols, n, sidx):
    """symbol -> (close array, volume array) aligned to the session index, NaN when missing."""
    want = set(symbols)
    out = {}
    d = os.path.join(DATA, folder)
    for name in sorted(os.listdir(d)):
        if not name.startswith("batch-"):
            continue
        with open(os.path.join(d, name)) as f:
            batch = json.load(f)
        for sym, rows in batch["bars"].items():
            if sym not in want:
                continue
            c = array.array("d", [NAN]) * n
            v = array.array("d", [NAN]) * n
            for r in rows:
                i = sidx.get(r["t"][:10])
                if i is not None:
                    c[i] = float(r["c"])
                    v[i] = float(r["v"])
            out[sym] = (c, v)
    return out


def sessions_from_spy():
    for name in sorted(os.listdir(os.path.join(DATA, "bars"))):
        with open(os.path.join(DATA, "bars", name)) as f:
            b = json.load(f)
        if "SPY" in b["bars"]:
            return [r["t"][:10] for r in b["bars"]["SPY"]]
    raise SystemExit("SPY bars missing")


def primary_symbols(u):
    order = collections.defaultdict(list)
    for r in load_json("company_tickers.json").values():
        order[str(r["cik_str"])].append(norm_ticker(r["ticker"]))
    index = load_json("sec-index.json")
    by = collections.defaultdict(set)
    for r in u["rows"]:
        for c in r["operating_ciks"]:
            by[c].add(r["symbol"])
    out, multi = {}, 0
    for c, syms in by.items():
        if len(syms) > 1:
            multi += 1
        seq = order[c] + [norm_ticker(t) for t in index[c]["tickers"]]
        names = {norm_ticker(s): s for s in syms}
        pick = next((names[t] for t in seq if t in names), None) or sorted(syms)[0]
        out[c] = pick
    return out, multi


def raw_events(ciks, index):
    """cik -> list of (acceptance in New York time, accession) for 8-K filings with Item 2.02."""
    out = {}
    check = collections.Counter()
    with zipfile.ZipFile(os.path.join(DATA, "submissions.zip")) as z:
        for c in ciks:
            d = json.load(z.open("CIK%010d.json" % int(c)))
            blocks = [d["filings"]["recent"]] + [json.load(z.open(f)) for f in index[c]["files"]]
            evs = []
            for r in blocks:
                for i, form in enumerate(r["form"]):
                    if form != "8-K" or "2.02" not in [x.strip() for x in (r["items"][i] or "").split(",")]:
                        continue
                    a = dt.datetime.fromisoformat(r["acceptanceDateTime"][i].replace("Z", "+00:00")).astimezone(NY)
                    late = a.hour * 60 + a.minute >= 17 * 60 + 30
                    same = r["filingDate"][i] == a.date().isoformat()
                    check[("after_1730_et" if late else "before_1730_et") + ("_same_filing_date" if same else "_other_filing_date")] += 1
                    evs.append((a, r["accessionNumber"][i]))
            out[c] = sorted(evs)
    return out, dict(check)


def shares_facts(ciks):
    """cik -> list of (filed, end, val) sorted, from dei:EntityCommonStockSharesOutstanding."""
    out = {}
    with zipfile.ZipFile(os.path.join(DATA, "companyfacts.zip")) as z:
        names = set(z.namelist())
        for c in ciks:
            n = "CIK%010d.json" % int(c)
            if n not in names:
                continue
            d = json.load(z.open(n))
            x = d.get("facts", {}).get("dei", {}).get("EntityCommonStockSharesOutstanding")
            if not x:
                continue
            facts = [(f["filed"], f["end"], i, float(f["val"])) for i, f in enumerate(x["units"].get("shares", []))]
            out[c] = sorted(facts)
    return out


def shares_before(facts, day):
    best = None
    for f in facts:
        if f[0] < day:
            best = f
        else:
            break
    return None if best is None else best[3]


# --------------------------------------------------------------------------- core

class Study:
    def __init__(self):
        self.sessions = sessions_from_spy()
        self.n = len(self.sessions)
        self.sidx = {d: i for i, d in enumerate(self.sessions)}
        self.u = universe.build()
        self.primary, self.multi_symbol_ciks = primary_symbols(self.u)
        self.symbols = sorted(set(self.primary.values()))
        self.adj = load_bars("bars", self.symbols + ["SPY"], self.n, self.sidx)
        self.raw = load_bars("bars-raw", self.symbols, self.n, self.sidx)
        self.univ = [s for s in self.symbols if s in self.adj and s in self.raw]
        self.sym_cik = {v: k for k, v in self.primary.items()}
        self.shares = shares_facts(sorted(self.primary))
        self.elig = self.benchmark_sets()
        self._ew = {}

    def benchmark_sets(self):
        """Research lead answer 1 (2026-12-13): per session a, the universe primary symbols
        passing all three formation filters at a (raw close >= $5; market cap $100M-$5B from
        the latest shares fact filed strictly before a's date times the raw close; median raw
        dollar volume over the 60 sessions ending at a >= $1M, all 60 bars required).
        Returns a list (per session) of (symbol, split-adjusted close array)."""
        elig = [[] for _ in range(self.n)]
        for sym in self.univ:
            rc, rv = self.raw[sym]
            facts = self.shares.get(self.sym_cik[sym], [])
            valid = [0] * (self.n + 1)
            for i in range(self.n):
                valid[i + 1] = valid[i] + (1 if rc[i] == rc[i] and rv[i] == rv[i] else 0)
            ptr, sh = 0, None
            adj = self.adj[sym][0]
            for a in range(self.n):
                day = self.sessions[a]
                while ptr < len(facts) and facts[ptr][0] < day:
                    sh = facts[ptr][3]
                    ptr += 1
                price = rc[a]
                if not (price == price and price >= MIN_PRICE) or not sh:
                    continue
                cap = sh * price
                if cap < CAP_LO or cap > CAP_HI:
                    continue
                if a < VOLUME_SESSIONS - 1 or valid[a + 1] - valid[a + 1 - VOLUME_SESSIONS] < VOLUME_SESSIONS:
                    continue
                dv = sorted(rc[i] * rv[i] for i in range(a - VOLUME_SESSIONS + 1, a + 1))
                if (dv[29] + dv[30]) / 2 < MIN_DOLLAR_VOLUME:
                    continue
                elig[a].append((sym, adj))
        return elig

    def ew(self, a, b):
        key = (a, b)
        if key not in self._ew:
            tot, k = 0.0, 0
            for _, c in self.elig[a]:
                x, y = c[a], c[b]
                if x == x and y == y and x > 0:
                    tot += y / x - 1
                    k += 1
            self._ew[key] = (tot / k if k else NAN, k)
        return self._ew[key][0]

    def next_session(self, date_str, inclusive):
        lo, hi = 0, self.n
        while lo < hi:
            mid = (lo + hi) // 2
            if self.sessions[mid] < date_str or (not inclusive and self.sessions[mid] == date_str):
                lo = mid + 1
            else:
                hi = mid
        return lo if lo < self.n else None

    def day0(self, a):
        d = a.date().isoformat()
        mins = a.hour * 60 + a.minute
        if d in self.sidx:
            if mins < OPEN_MIN:
                return self.sidx[d], "pre_open"
            if mins >= CLOSE_MIN:
                return self.next_session(d, inclusive=False), "after_close"
            return self.sidx[d], "intraday"
        return self.next_session(d, inclusive=True), "non_session_day"

    def build_events(self):
        index = load_json("sec-index.json")
        ciks = sorted(self.primary)
        raw, self.acceptance_check = raw_events(ciks, index)
        shares = self.shares
        ex = collections.Counter()
        counts = collections.Counter()
        timing = collections.Counter()
        events = []
        first_day = self.sessions[0]
        for c in ciks:
            sym = self.primary[c]
            kept = []
            for a, accn in raw[c]:
                if a.date().isoformat() < first_day:
                    continue
                counts["filings_in_window"] += 1
                s, how = self.day0(a)
                if s is None:
                    ex["day0_after_last_session"] += 1
                    continue
                if kept and s - kept[-1]["s"] < DEDUP_SESSIONS:
                    ex["dedup_within_20_sessions"] += 1
                    continue
                kept.append({"cik": c, "symbol": sym, "accn": accn, "accepted_et": a.isoformat(), "s": s, "timing": how})
            counts["after_dedup"] += len(kept)
            ad = self.adj.get(sym)
            rw = self.raw.get(sym)
            for e in kept:
                s = e["s"]
                if s < 1 or s + ENTRY >= self.n:
                    ex["window_edge_no_day_minus1_or_day_plus2"] += 1
                    continue
                if ad is None or rw is None:
                    ex["no_bars_for_symbol"] += 1
                    continue
                c0, c1, c2 = ad[0][s - 1], ad[0][s + 1], ad[0][s + ENTRY]
                if not (c0 == c0 and c1 == c1):
                    ex["no_bar_day_minus1_or_plus1"] += 1
                    continue
                if not c2 == c2:
                    ex["no_bar_day_plus2_entry"] += 1
                    continue
                f = s + 1
                raw_close = rw[0][f]
                if not raw_close == raw_close:
                    ex["no_raw_bar_day_plus1"] += 1
                    continue
                if raw_close < MIN_PRICE:
                    ex["price_below_5"] += 1
                    continue
                sh = shares_before(shares.get(c, []), self.sessions[f])
                if not sh:
                    ex["no_shares_outstanding_before_day_plus1"] += 1
                    continue
                cap = sh * raw_close
                if cap < CAP_LO or cap > CAP_HI:
                    ex["market_cap_outside_100M_5B"] += 1
                    continue
                dv = [rw[0][i] * rw[1][i] for i in range(f - VOLUME_SESSIONS + 1, f + 1)
                      if i >= 0 and rw[0][i] == rw[0][i] and rw[1][i] == rw[1][i]]
                if len(dv) < VOLUME_SESSIONS:
                    ex["fewer_than_60_volume_sessions"] += 1
                    continue
                dv.sort()
                med = (dv[29] + dv[30]) / 2
                if med < MIN_DOLLAR_VOLUME:
                    ex["median_dollar_volume_below_1M"] += 1
                    continue
                ear = (c1 / c0 - 1) - self.ew(s - 1, s + 1)
                if not ear == ear:
                    # No benchmark stock passes the formation filters at day -1 (the first 59
                    # sessions lack 60 bars of volume history): the EAR is unknown, not zero.
                    ex["ear_unknown_empty_benchmark_at_day_minus1"] += 1
                    continue
                e.update(day0=self.sessions[s], formation=f, cap=cap, bucket="1B-5B" if cap >= CAP_MID else "100M-1B",
                         dollar_volume=med, ear=ear)
                timing[e["timing"]] += 1
                events.append(e)
        counts["passed_filters"] = len(events)
        # Ranking against the trailing 252 sessions of filtered events.
        by_f = collections.defaultdict(list)
        for e in events:
            by_f[e["formation"]].append(e["ear"])
        for e in events:
            pool = []
            for f in range(max(0, e["formation"] - RANK_WINDOW + 1), e["formation"] + 1):
                pool.extend(by_f.get(f, ()))
            e["pool"] = len(pool)
            if e["s"] < WARMUP_SESSIONS or len(pool) < RANK_MIN_EVENTS:
                e["q"] = None
                continue
            below = sum(1 for x in pool if x < e["ear"])
            e["q"] = min(5, int(5 * below / len(pool)) + 1)
        self.events = events
        self.exclusions = dict(ex)
        self.counts = dict(counts)
        self.timing = dict(timing)
        return events

    def period_events(self, period):
        sel = []
        for e in self.events:
            if e["q"] is None:
                continue
            if period == "dev" and e["day0"] < SPLIT:
                sel.append(e)
            elif period == "holdout" and e["day0"] >= SPLIT and e["s"] + EXIT < self.n:
                sel.append(e)
        return sel

    def mde_sd(self):
        """Development sd of 60-session excess returns over the answer-1 benchmark stock-dates
        (start session in development), plus descriptive counts of benchmark stock-dates with a
        60-session split-adjusted return above +300%, for development and holdout starts."""
        split = self.next_session(SPLIT, inclusive=True)
        tot = tot2 = 0.0
        k = 0
        big = {"dev": collections.Counter(), "holdout": collections.Counter()}
        dates = {"dev": 0, "holdout": 0}
        ew_means = []
        for a in range(0, self.n - 60):
            b = a + 60
            per = "dev" if a < split else "holdout"
            bench = self.ew(a, b)
            if per == "dev" and bench == bench:
                ew_means.append(bench)
            for sym, c in self.elig[a]:
                x, y = c[a], c[b]
                if x == x and y == y and x > 0:
                    dates[per] += 1
                    if y / x - 1 > 3:
                        big[per][sym] += 1
                    if per == "dev":
                        r = y / x - 1 - bench
                        tot += r
                        tot2 += r * r
                        k += 1
        m = tot / k
        diag = {"benchmark_stock_dates": dates,
                "ew_benchmark_60_session_mean_min_max_dev": [mean(ew_means), min(ew_means), max(ew_means)]}
        for per in big:
            diag[f"stock_dates_above_300pct_{per}"] = sum(big[per].values())
            diag[f"symbols_above_300pct_{per}"] = dict(sorted(big[per].items()))
        return math.sqrt(tot2 / k - m * m), k, m, diag

    def outcome(self, e, horizon):
        sym = e["symbol"]
        c = self.adj[sym][0]
        a, target = e["s"] + ENTRY, e["s"] + horizon
        b = None
        for i in range(min(target, self.n - 1), a - 1, -1):
            if c[i] == c[i]:
                b = i
                break
        r = c[b] / c[a] - 1
        spy = self.adj["SPY"][0]
        # Descriptive (answer 1): a single-session split-adjusted move above +300% or below -80%
        # between day -1 and the exit, comparing consecutive available closes.
        extreme, prev = False, None
        for i in range(e["s"] - 1, b + 1):
            if c[i] == c[i]:
                if prev is not None and prev > 0 and (c[i] / prev > 4.0 or c[i] / prev < 0.2):
                    extreme = True
                prev = c[i]
        return {"ret": r, "bench": self.ew(a, b), "excess": r - self.ew(a, b), "spy": spy[b] / spy[a] - 1,
                "early": b < target, "exit_session": b, "extreme_print": extreme}


# --------------------------------------------------------------------------- statistics

def mean(xs):
    return sum(xs) / len(xs) if xs else NAN


def month_bootstrap(rows, stat_fn):
    """rows: list of (month, leg, value). stat_fn(sum5, n5, sum1, n1) -> float."""
    groups = collections.defaultdict(lambda: [0.0, 0, 0.0, 0])
    for m, leg, v in rows:
        g = groups[m]
        if leg == 5:
            g[0] += v
            g[1] += 1
        else:
            g[2] += v
            g[3] += 1
    keys = sorted(groups)
    rng = random.Random(SEED)
    vals = []
    for _ in range(RESAMPLES):
        s5 = n5 = s1 = n1 = 0
        for _ in keys:
            g = groups[rng.choice(keys)]
            s5 += g[0]
            n5 += g[1]
            s1 += g[2]
            n1 += g[3]
        vals.append(stat_fn(s5, n5, s1, n1))
    vals = [v for v in vals if v == v]
    vals.sort()
    n = len(vals)
    return [vals[int(0.025 * n)], vals[int(0.975 * n) - 1]] if n else [NAN, NAN]


def spread_stat(s5, n5, s1, n1):
    return s5 / n5 + s1 / n1 if n5 and n1 else NAN


def long_stat(s5, n5, s1, n1):
    return s5 / n5 if n5 else NAN


def table(events, outcomes, cost_mult=1.0, key="excess"):
    """Q5-Q1 and Q5 means after costs with month-bootstrap intervals."""
    rows = []
    q5, q1 = [], []
    for e in events:
        if e["q"] not in (1, 5):
            continue
        o = outcomes[id(e)]
        c = 2 * COST_PER_SIDE[e["bucket"]] * cost_mult
        m = e["day0"][:7]
        if e["q"] == 5:
            v = o[key] - c
            q5.append(v)
            rows.append((m, 5, v))
        else:
            v = -o[key] - c
            q1.append(v)
            rows.append((m, 1, v))
    out = {"n_q5": len(q5), "n_q1": len(q1), "months": len({r[0] for r in rows})}
    out["q5_minus_q1"] = {"mean": mean(q5) + mean(q1) if q5 and q1 else NAN,
                          "ci95": month_bootstrap(rows, spread_stat) if q5 and q1 else [NAN, NAN]}
    out["q5"] = {"mean": mean(q5), "ci95": month_bootstrap([r for r in rows if r[1] == 5], long_stat) if q5 else [NAN, NAN],
                 "hit_rate": mean([1.0 if v > 0 else 0.0 for v in q5])}
    out["q1_short"] = {"mean": mean(q1), "hit_rate": mean([1.0 if v > 0 else 0.0 for v in q1])}
    return out


def verdicts(t):
    sp, lg = t["q5_minus_q1"], t["q5"]
    return {"primary": bool(sp["ci95"][0] > 0 and sp["mean"] >= THRESHOLD_SPREAD),
            "tradability": bool(lg["ci95"][0] > 0 and lg["mean"] >= THRESHOLD_LONG)}


# --------------------------------------------------------------------------- modes

def now():
    return dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


def sample_coverage(st, symbols, folder=None):
    out = []
    for sym in symbols:
        if folder:
            bars = load_bars(folder, [sym], st.n, st.sidx).get(sym)
        else:
            bars = st.adj.get(sym)
        idx = [i for i in range(st.n) if bars and bars[0][i] == bars[0][i]]
        if not idx:
            out.append({"symbol": sym, "bars": 0})
            continue
        span = idx[-1] - idx[0] + 1
        out.append({"symbol": sym, "bars": len(idx), "first": st.sessions[idx[0]], "last": st.sessions[idx[-1]],
                    "share_of_sessions_in_span": round(len(idx) / span, 4)})
    return {"symbols": len(out), "with_any_bars": sum(1 for x in out if x["bars"]),
            "share_with_bars": sum(1 for x in out if x["bars"]) / len(out) if out else NAN, "detail": out}


def coverage(st):
    rows = st.u["rows"]
    active_syms = {r["symbol"] for r in rows if r["status"] == "active"}
    inactive_mapped = sorted({r["symbol"] for r in rows if r["status"] == "inactive" and r["operating_ciks"]})
    rng = random.Random(SEED)
    sample_u = sorted(rng.sample(inactive_mapped, min(20, len(inactive_mapped))))
    samp_path = os.path.join(DATA, "inactive-sample", "sample.json")
    all_sample = None
    if os.path.exists(samp_path):
        with open(samp_path) as f:
            meta = json.load(f)
        all_sample = sample_coverage(st, meta["symbols"], folder="inactive-sample")
        all_sample["pool"] = meta["pool"]
    sd, k, sd_mean, diag = st.mde_sd()
    periods = {}
    for p in ("dev", "holdout"):
        ev = st.period_events(p)
        qc = collections.Counter(e["q"] for e in ev)
        n5, n1 = qc.get(5, 0), qc.get(1, 0)
        mde = MDE_Z * MDE_CLUSTER_FACTOR * sd * math.sqrt(1 / n5 + 1 / n1) if n5 and n1 else NAN
        periods[p] = {"scored_events": len(ev), "per_quintile": {str(q): qc.get(q, 0) for q in range(1, 6)},
                      "months": len({e["day0"][:7] for e in ev}),
                      "first_day0": min((e["day0"] for e in ev), default=None),
                      "last_day0": max((e["day0"] for e in ev), default=None),
                      "by_bucket": dict(collections.Counter(e["bucket"] for e in ev)),
                      "intraday_acceptances": sum(1 for e in ev if e["timing"] == "intraday"),
                      "mde_points": mde * 100, "underpowered": bool(mde > UNDERPOWERED_ABOVE),
                      "estimate_per_quintile": [3000, 4000] if p == "dev" else [2500, 3500],
                      "below_half_of_estimate": bool(min(n5, n1) < (1500 if p == "dev" else 1250))}
    pat = re.compile(r"\b(warrants?|units?|rights?|preferred|pref|depositary|notes?)\b", re.I)
    names = collections.defaultdict(set)
    for a in load_json("alpaca-assets.json"):
        if a.get("symbol") in st.primary.values() and a.get("name"):
            names[a["symbol"]].add(a["name"])
    flagged = sorted({sym: sorted(nm) for sym in st.symbols for nm in [names.get(sym, set())]
                      if any(pat.search(x) for x in nm)}.items())
    warm = sum(1 for e in st.events if e["q"] is None)
    holdout_beyond = sum(1 for e in st.events if e["q"] is not None and e["day0"] >= SPLIT and e["s"] + EXIT >= st.n)
    return {
        "hypothesis": "EH-003", "mode": "coverage", "computed_utc": now(),
        "manifest": {k2: {kk: v[kk] for kk in ("bytes", "sha256", "retrieved_utc")} for k2, v in load_manifest()["files"].items()
                     if not k2.startswith(("bars/", "bars-raw/", "inactive-sample/"))},
        "bar_batches": {f: sum(1 for k2 in load_manifest()["files"] if k2.startswith(f + "/")) for f in ("bars", "bars-raw", "inactive-sample")},
        "sessions": {"first": st.sessions[0], "last": st.sessions[-1], "count": st.n},
        "universe": {"alpaca": st.u["stats"],
                     "inactive_share_with_operating_cik": st.u["stats"]["inactive"]["with_operating_cik"] / st.u["stats"]["inactive"]["symbols"],
                     "inactive_share_without_any_cik": st.u["stats"]["inactive"]["without_cik"] / st.u["stats"]["inactive"]["symbols"],
                     "inactive_mapped_symbols_whose_ticker_is_also_an_active_asset": sum(1 for s in inactive_mapped if s in active_syms),
                     "inactive_mapped_symbols": len(inactive_mapped),
                     "operating_ciks": len(st.primary), "ciks_with_several_symbols": st.multi_symbol_ciks,
                     "primary_symbols": len(st.symbols), "primary_symbols_with_bars": len(st.univ),
                     "primary_symbols_named_like_non_common": {
                         "rule": "Alpaca asset name contains, as a whole word, case-insensitive: Warrant(s), Unit(s), Right(s), Preferred, Pref, Depositary, Note(s) (research lead answer 3, descriptive)",
                         "count": len(flagged), "symbols": dict(flagged)},
                     "benchmark_set_size_per_session_min_median_max": sorted(len(x) for x in st.elig)[0:1] + [sorted(len(x) for x in st.elig)[st.n // 2], max(len(x) for x in st.elig)]},
        "inactive_bar_coverage": {"sample_of_universe_inactive_symbols": sample_coverage(st, sample_u),
                                  "sample_of_all_inactive_listed_symbols": all_sample},
        "acceptance_time_check": st.acceptance_check,
        "event_counts": {"steps": st.counts, "exclusions": st.exclusions, "timing_of_filtered_events": st.timing,
                         "warmup_or_pool_under_300": warm, "holdout_day61_beyond_data": holdout_beyond,
                         "periods": periods},
        "mde": {"sd_60_session_excess_dev": sd, "mean_60_session_excess_dev": sd_mean, "stock_dates": k,
                "formula": CONVENTIONS["mde"], "benchmark_diagnostic": diag,
                "underpowered_threshold_points": UNDERPOWERED_ABOVE * 100},
        "conventions": CONVENTIONS,
    }


def evaluate(st, period):
    ev = st.period_events(period)
    outcomes = {id(e): st.outcome(e, EXIT) for e in ev}
    alt = {h: {id(e): st.outcome(e, h) for e in ev} for h in ALT_EXITS}
    main = table(ev, outcomes)
    res = {"main": main, "verdict_this_period": verdicts(main)}
    res["quintile_means_after_costs_long"] = {
        str(q): mean([outcomes[id(e)]["excess"] - 2 * COST_PER_SIDE[e["bucket"]] for e in ev if e["q"] == q]) for q in range(1, 6)}
    res["quintile_counts"] = {str(q): sum(1 for e in ev if e["q"] == q) for q in range(1, 6)}
    # Regime reports (descriptive).
    first, last = min(e["day0"] for e in ev), max(e["day0"] for e in ev)
    mid = (dt.date.fromisoformat(first) + (dt.date.fromisoformat(last) - dt.date.fromisoformat(first)) / 2).isoformat()
    res["by_half"] = {"midpoint": mid, "first": table([e for e in ev if e["day0"] < mid], outcomes),
                      "second": table([e for e in ev if e["day0"] >= mid], outcomes)}
    res["by_year"] = {y: table([e for e in ev if e["day0"][:4] == y], outcomes) for y in sorted({e["day0"][:4] for e in ev})}
    res["by_bucket"] = {b: table([e for e in ev if e["bucket"] == b], outcomes) for b in COST_PER_SIDE}
    res["doubled_costs"] = table(ev, outcomes, cost_mult=2.0)
    res["exit_day21"] = table(ev, alt[21])
    res["exit_day41"] = table(ev, alt[41])
    q5 = [e for e in ev if e["q"] == 5]
    spy_rows = [(e["day0"][:7], 5, outcomes[id(e)]["ret"] - outcomes[id(e)]["spy"] - 2 * COST_PER_SIDE[e["bucket"]]) for e in q5]
    res["q5_excess_over_spy_after_costs"] = {"mean": mean([r[2] for r in spy_rows]), "ci95": month_bootstrap(spy_rows, long_stat),
                                             "n": len(spy_rows)}
    res["q5_excess_over_ew_before_costs"] = mean([outcomes[id(e)]["excess"] for e in q5])
    res["counts"] = {"scored_events": len(ev), "intraday_acceptances": sum(1 for e in ev if e["timing"] == "intraday"),
                     "intraday_acceptances_q1_q5": sum(1 for e in ev if e["timing"] == "intraday" and e["q"] in (1, 5)),
                     "early_exits": sum(1 for e in ev if outcomes[id(e)]["early"]),
                     "early_exits_q1_q5": sum(1 for e in ev if outcomes[id(e)]["early"] and e["q"] in (1, 5)),
                     "months": len({e["day0"][:7] for e in ev}), "first_day0": first, "last_day0": last}
    ext = [e for e in ev if outcomes[id(e)]["extreme_print"]]
    res["extreme_single_session_prints"] = {
        "rule": "split-adjusted close-to-close move above +300% or below -80% between day -1 and the day +61 exit; descriptive, all events stay in the verdict",
        "events": len(ext), "events_q1_q5": sum(1 for e in ext if e["q"] in (1, 5)),
        "detail": sorted([{"symbol": e["symbol"], "day0": e["day0"], "q": e["q"]} for e in ext], key=lambda x: (x["day0"], x["symbol"]))}
    rows = [dict({k: e[k] for k in ("cik", "symbol", "accn", "accepted_et", "timing", "day0", "cap", "bucket",
                                    "dollar_volume", "ear", "pool", "q")}, **{k: outcomes[id(e)][k] for k in ("ret", "bench", "excess", "spy", "early")})
            for e in ev]
    return res, rows


def main():
    mode = sys.argv[1] if len(sys.argv) > 1 else ""
    if mode not in ("coverage", "dev", "holdout"):
        raise SystemExit("usage: pead_test.py coverage|dev|holdout")
    os.makedirs(RESULTS, exist_ok=True)
    out_path = os.path.join(RESULTS, f"pead-{mode}.json")
    dev_path = os.path.join(RESULTS, "pead-dev.json")
    if mode == "holdout":
        if not os.path.exists(dev_path):
            raise SystemExit("run dev first and write it down before the holdout")
        if os.path.exists(out_path):
            raise SystemExit(f"{out_path} exists: the holdout is computed once")
    st = Study()
    st.build_events()
    if mode == "coverage":
        report = coverage(st)
        save_json(out_path, report, indent=1)
        save_json(os.path.join(DATA, "pead-events-formation.json"),
                  [{k: e.get(k) for k in ("cik", "symbol", "accn", "accepted_et", "timing", "day0", "cap", "bucket", "ear", "pool", "q")}
                   for e in st.events])
        summary = {k: report[k] for k in ("sessions", "universe", "acceptance_time_check", "mde")}
        summary["event_counts"] = report["event_counts"]
        summary["inactive_bar_coverage"] = {k: (v and {kk: v[kk] for kk in v if kk != "detail"})
                                            for k, v in report["inactive_bar_coverage"].items()}
        print(json.dumps(summary, indent=1))
        return
    res, rows = evaluate(st, mode)
    report = {"hypothesis": "EH-003", "period": mode, "computed_utc": now(),
              "definition": "dev: day 0 before 2024-01-01; holdout: day 0 from 2024-01-01 with day +61 inside the data",
              "sessions": {"first": st.sessions[0], "last": st.sessions[-1], "count": st.n},
              "thresholds": {"q5_minus_q1_points": THRESHOLD_SPREAD * 100, "q5_points": THRESHOLD_LONG * 100},
              "cost_per_side": COST_PER_SIDE, "seed": SEED, "resamples": RESAMPLES,
              "exclusions": st.exclusions, "event_steps": st.counts, "conventions": CONVENTIONS, "results": res}
    if mode == "holdout":
        with open(dev_path) as f:
            dev = json.load(f)
        d, h = dev["results"]["verdict_this_period"], res["verdict_this_period"]
        report["verdict"] = {"primary_pass": bool(d["primary"] and h["primary"]),
                             "tradability_pass": bool(d["tradability"] and h["tradability"]),
                             "development": d, "holdout": h}
    save_json(out_path, report, indent=1)
    save_json(os.path.join(DATA, f"pead-{mode}-rows.json"), rows)
    m = res["main"]
    print(json.dumps({"period": mode, "counts": res["counts"], "main": m, "verdict_this_period": res["verdict_this_period"],
                      "verdict": report.get("verdict")}, indent=1))


if __name__ == "__main__":
    main()
