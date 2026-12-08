"""Pre-registered evaluation of the forward L10 paper capture.

Usage (repository root):
    php artisan kalshi:btc15m-paper export
    python3 -I research/kalshi/forward_l10_eval.py

Follows "Forward paper pre-registration" in docs/mcp-trading/KALSHI-HISTORICAL-PRICE-TESTS.md.
Before the evaluation date it prints running figures and refuses to give a verdict.
"""
import collections
import datetime as dt
import json
import os
import sys
from decimal import Decimal

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import DATA, block_bootstrap, mean  # noqa: E402

DAYS, TRADES = 60, 1000


def main():
    rows = json.load(open(os.path.join(DATA, "forward-l10-export.json")))
    statuses = collections.Counter(r["status"] for r in rows)
    settled = [r for r in rows if r["status"] == "trade" and r["net_per_contract"] is not None]
    first = min((r["close_at"] for r in rows), default=None)
    days = (dt.datetime.now(dt.timezone.utc).date() - dt.date.fromisoformat(first[:10])).days if first else 0
    by_day = collections.defaultdict(list)
    for r in settled:
        by_day[r["close_at"][:10]].append(r)
    # Exact decimals for the means; the bootstrap is a resampling statistic, not a money decision.
    exact = lambda key: str(sum(Decimal(r[key]) for r in settled if r[key] is not None)  # noqa: E731
                            / max(1, sum(r[key] is not None for r in settled)))
    report = {"first_close": first, "days_since_first_capture": days, "statuses": dict(statuses),
              "settled_trades": len(settled), "hit_rate": mean([int(r["win"]) for r in settled]) if settled else None,
              "mean_net_per_contract": exact("net_per_contract") if settled else None,
              "mean_net_10_per_contract": exact("net_10_per_contract") if settled else None,
              "by_side": {s: {"trades": sum(r["side"] == s for r in settled),
                              "mean_net": mean([float(r["net_per_contract"]) for r in settled if r["side"] == s])
                              if any(r["side"] == s for r in settled) else None} for s in ("no", "yes")},
              "evaluation_due": days >= DAYS and len(settled) >= TRADES}
    if report["evaluation_due"]:
        ci = block_bootstrap(by_day, lambda xs: mean([float(x["net_per_contract"]) for x in xs]))
        report["net_95ci_day_bootstrap"] = ci
        passed = (Decimal(report["mean_net_per_contract"]) > 0 and ci[0] > 0
                  and Decimal(report["mean_net_10_per_contract"]) > 0)
        report["verdict"] = "pass_take_pilot_question_to_owner" if passed else "fail_end_l10"
    else:
        report["verdict"] = "not_due"
    print(json.dumps(report, indent=2))


if __name__ == "__main__":
    main()
