"""EH-003 universe: Alpaca US-exchange us_equity assets (active and inactive) mapped to an
SEC CIK whose EDGAR entityType is `operating`.

The ticker-to-CIK map is the union of the SEC's current company_tickers.json and the
`tickers` field of every registrant's primary submissions file (sec-index.json, built by
`fetch.py index`). Alpaca's '.' share-class separator is compared as the SEC's '-'.
"""
import collections
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from common import EXCHANGES, load_json, norm_ticker  # noqa: E402


def ticker_map():
    """normalized ticker -> {cik: [sources]}"""
    out = collections.defaultdict(lambda: collections.defaultdict(list))
    for r in load_json("company_tickers.json").values():
        out[norm_ticker(r["ticker"])][str(r["cik_str"])].append("company_tickers")
    for cik, d in load_json("sec-index.json").items():
        for t in d["tickers"]:
            if t:
                out[norm_ticker(t)][cik].append("submissions")
    return out


def build():
    assets = [a for a in load_json("alpaca-assets.json")
              if a.get("class") == "us_equity" and a.get("exchange") in EXCHANGES]
    index = load_json("sec-index.json")
    tmap = ticker_map()
    rows = []
    for a in assets:
        ciks = tmap.get(norm_ticker(a["symbol"]), {})
        operating = sorted(c for c in ciks if (index.get(c) or {}).get("entityType") == "operating")
        rows.append({"symbol": a["symbol"], "status": a["status"], "exchange": a["exchange"],
                     "name": a.get("name"), "ciks": sorted(ciks), "operating_ciks": operating})
    stats = {"assets_on_listed_exchanges": len(assets)}
    for st in ("active", "inactive"):
        sel = [r for r in rows if r["status"] == st]
        stats[st] = {"symbols": len(sel),
                     "with_any_cik": sum(1 for r in sel if r["ciks"]),
                     "with_operating_cik": sum(1 for r in sel if r["operating_ciks"]),
                     "without_cik": sum(1 for r in sel if not r["ciks"])}
    mapped = [r for r in rows if r["operating_ciks"]]
    return {"rows": rows, "stats": stats, "symbols": sorted({r["symbol"] for r in mapped})}
