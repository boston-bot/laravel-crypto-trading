"""Shared helpers for the Kalshi historical price tests (research only, floats)."""
import datetime as dt
import json
import math
import os
import random

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
DATA = os.path.join(ROOT, "storage", "app", "private", "research", "kalshi")
SEED = 20261208
CLIP = 0.001


def load(*parts):
    with open(os.path.join(DATA, *parts)) as f:
        return json.load(f)


def ts(iso):
    return int(dt.datetime.fromisoformat(iso.replace("Z", "+00:00")).timestamp())


def field(obj, name):
    """Historical candles use `close`; live candles use `close_dollars`."""
    if obj is None:
        return None
    v = obj.get(name, obj.get(name + "_dollars"))
    return None if v is None else float(v)


def quote_at(candles, t):
    """(bid, ask) from the last candle ending at or before t, or a reason it is unusable."""
    best = None
    for c in candles:
        if c["end_period_ts"] <= t and (best is None or c["end_period_ts"] > best["end_period_ts"]):
            best = c
    if best is None:
        return None, "no_candle"
    bid, ask = field(best.get("yes_bid"), "close"), field(best.get("yes_ask"), "close")
    if bid is None or ask is None:
        return None, "missing_side"
    if bid <= 0 or ask >= 1 or ask <= bid:
        return None, "one_sided_or_crossed"
    return (bid, ask, t - best["end_period_ts"]), None


def brier(p, y):
    return (p - y) ** 2


def logloss(p, y):
    p = min(max(p, CLIP), 1 - CLIP)
    return -math.log(p if y else 1 - p)


def clipped(p):
    return p < CLIP or p > 1 - CLIP


def block_bootstrap(groups, stat, n=2000, seed=SEED):
    """95% interval of stat(list of rows) resampling whole groups (dict key -> rows)."""
    rng = random.Random(seed)
    keys = list(groups)
    vals = []
    for _ in range(n):
        rows = []
        for _ in keys:
            rows.extend(groups[rng.choice(keys)])
        vals.append(stat(rows))
    vals.sort()
    return vals[int(0.025 * n)], vals[int(0.975 * n) - 1]


def reliability(pairs, bins=10):
    """pairs: (p, y). Returns rows of (bin_low, bin_high, n, mean_p, freq)."""
    out = []
    for b in range(bins):
        lo, hi = b / bins, (b + 1) / bins
        sel = [(p, y) for p, y in pairs if lo <= p < hi or (b == bins - 1 and p == 1)]
        if sel:
            out.append((lo, hi, len(sel), sum(p for p, _ in sel) / len(sel), sum(y for _, y in sel) / len(sel)))
    return out


def mean(xs):
    return sum(xs) / len(xs) if xs else float("nan")
