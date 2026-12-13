"""Shared helpers for EH-003 (post-earnings announcement drift). Research only, floats.

Nothing here feeds a signal, size or order. Credentials are read from the main
checkout's .env at run time and are never printed, logged or written anywhere.
"""
import hashlib
import json
import os
import zipfile

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))
# A worktree under .claude/worktrees/<name> shares the main checkout's private storage and .env.
MAIN = ROOT.split(os.sep + ".claude" + os.sep + "worktrees" + os.sep)[0]
DATA = os.path.join(MAIN, "storage", "app", "private", "research", "pead")
ENV_FILE = os.path.join(MAIN, ".env")
RESULTS = os.path.join(HERE, "results")
MANIFEST = os.path.join(DATA, "MANIFEST.json")

EXCHANGES = {"NYSE", "NASDAQ", "AMEX", "ARCA", "BATS", "NYSEARCA"}
BAR_START = "2020-05-18"          # 2,400 days before the 2026-12-13 download
BAR_END = "2026-12-11"            # last completed session before the download


def env(name):
    """Value of name from the main checkout's .env (never printed). None when absent or empty."""
    with open(ENV_FILE) as f:
        for line in f:
            line = line.strip()
            if not line or line.startswith("#") or "=" not in line:
                continue
            k, v = line.split("=", 1)
            if k.strip() == name:
                v = v.strip()
                if len(v) >= 2 and v[0] == v[-1] and v[0] in "\"'":
                    v = v[1:-1]
                return v or None
    return None


def sha256(path):
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def load_manifest():
    if os.path.exists(MANIFEST):
        with open(MANIFEST) as f:
            return json.load(f)
    return {"files": {}}


def save_json(path, data, indent=None):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    tmp = path + ".tmp"
    with open(tmp, "w") as f:
        json.dump(data, f, indent=indent)
    os.replace(tmp, path)


def load_json(*parts):
    with open(os.path.join(DATA, *parts)) as f:
        return json.load(f)


def norm_ticker(sym):
    """Alpaca writes share classes with '.', the SEC with '-' (BRK.B / BRK-B)."""
    return sym.upper().replace(".", "-").replace("/", "-")


def submissions_zip():
    return zipfile.ZipFile(os.path.join(DATA, "submissions.zip"))


def companyfacts_zip():
    return zipfile.ZipFile(os.path.join(DATA, "companyfacts.zip"))
