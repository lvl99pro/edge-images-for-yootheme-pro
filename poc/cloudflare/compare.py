"""Compare YOOtheme's native GD variants with Cloudflare Image Transformations output.

Usage: python3 -I compare.py NATIVE.html EDGE.html EDGE_HOST OUT_DIR
  NATIVE.html  page rendered without the X-YOOedge-PoC header (GD URLs)
  EDGE.html    same page rendered with the header (/cdn-cgi/image/ URLs)
  EDGE_HOST    e.g. https://yooedge-poc.lvl99.pro
Generated URLs are paired by document order; both renders share the same layout.
Prints one JSON object per pair, then a summary line.
"""

from __future__ import annotations

import html
import os
import io
import json
import re
import sys
import urllib.error
import urllib.request
from pathlib import Path

from PIL import Image, ImageChops, ImageStat

ACCEPT = "image/avif,image/webp,image/*,*/*;q=0.8"
URL = re.compile(r"""(?:https?://[^/"' ]+)?/(?:index\.php\?yootheme=cache/|cdn-cgi/image/|(?:wp-content/uploads|media)/yootheme/cache/)[^"' ]+""")


def urls(path: str) -> list[str]:
    text = html.unescape(Path(path).read_text()).replace("\\/", "/")
    return [u.rstrip(",") for u in URL.findall(text)]


LAST_CF: dict[str, str] = {}


def fetch(url: str) -> tuple[int, str, bytes]:
    req = urllib.request.Request(url, headers={"Accept": ACCEPT, "User-Agent": "yooedge-poc-compare"})
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            LAST_CF["cf_resized"] = r.headers.get("cf-resized", "")
            return r.status, r.headers.get("Content-Type", ""), r.read()
    except urllib.error.HTTPError as e:
        LAST_CF["cf_resized"] = e.headers.get("cf-resized", "")
        return e.code, e.headers.get("Content-Type", ""), b""


def alpha_diff(a: Image.Image, b: Image.Image) -> float | None:
    """Mean absolute alpha difference (0..255), or None when neither image has alpha."""
    has = lambda im: "A" in im.getbands() or "transparency" in im.info  # noqa: E731
    if not (has(a) or has(b)):
        return None
    a, b = a.convert("RGBA"), b.convert("RGBA")
    if a.size != b.size:
        b = b.resize(a.size, Image.Resampling.LANCZOS)
    return round(ImageStat.Stat(ImageChops.difference(a.getchannel("A"), b.getchannel("A"))).mean[0], 2)


def diff(a: Image.Image, b: Image.Image) -> float:
    """Mean absolute RGB difference in 0..255 (0 = identical)."""
    a, b = a.convert("RGB"), b.convert("RGB")
    if a.size != b.size:
        b = b.resize(a.size, Image.Resampling.LANCZOS)
    return round(sum(ImageStat.Stat(ImageChops.difference(a, b)).mean) / 3, 2)


def main() -> int:
    native_html, edge_html, host, out = sys.argv[1:5]
    out_dir = Path(out)
    out_dir.mkdir(parents=True, exist_ok=True)
    n, e = urls(native_html), urls(edge_html)
    if len(n) != len(e):
        print(json.dumps({"error": "url count mismatch", "native": len(n), "edge": len(e)}))
        return 1

    seen: set[str] = set()
    rows = []
    for i, (nu, eu) in enumerate(zip(n, e)):
        if eu in seen:
            continue
        seen.add(eu)
        nu_local = os.environ.get("NATIVE_BASE", "http://127.0.0.1:8080") + re.sub(r"^https?://[^/]+", "", nu)
        ns, nt, nb = fetch(nu_local)
        es, et, eb = fetch(host + eu)
        row = {"i": i, "edge": eu, "native_status": ns, "edge_status": es, "native_type": nt, "edge_type": et,
               "cf_resized": LAST_CF.get("cf_resized", "")[:60]}
        if ns == 200 and es == 200:
            ni, ei = Image.open(io.BytesIO(nb)), Image.open(io.BytesIO(eb))
            row |= {
                "native_size": ni.size, "edge_size": ei.size,
                "native_bytes": len(nb), "edge_bytes": len(eb),
                "same_size": ni.size == ei.size, "mean_diff": diff(ni, ei), "alpha_diff": alpha_diff(ni, ei),
            }
            (out_dir / f"{i:03d}-native.{(ni.format or "bin").lower()}").write_bytes(nb)
            (out_dir / f"{i:03d}-edge.{(ei.format or "bin").lower()}").write_bytes(eb)
        rows.append(row)
        print(json.dumps(row))

    ok = [r for r in rows if r["native_status"] == 200 and r["edge_status"] == 200]
    print(json.dumps({
        "pairs": len(n), "unique": len(rows), "both_200": len(ok),
        "same_size": sum(r["same_size"] for r in ok),
        "type_match": sum(r["native_type"] == r["edge_type"] for r in ok),
        "max_mean_diff": max((r["mean_diff"] for r in ok), default=None),
        "max_alpha_diff": max((r["alpha_diff"] for r in ok if r["alpha_diff"] is not None), default=None),
        "native_bytes": sum(r["native_bytes"] for r in ok), "edge_bytes": sum(r["edge_bytes"] for r in ok),
    }))
    return 0


if __name__ == "__main__":
    sys.exit(main())
