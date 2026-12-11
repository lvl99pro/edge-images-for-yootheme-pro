"""Pilot measurement for Edge Images on the Woolberry copy.

  python3 -I measure.py native PAGES OUT.json          # plugin inactive: fetch every YOOtheme variant
  python3 -I measure.py edge PAGES OUT.json [EDGE_HOST] # plugin in Test mode: header on, optionally
                                                        # fetch each /cdn-cgi/image/ URL via EDGE_HOST
Prints a one-line JSON summary; OUT.json keeps the per-URL detail.
"""

from __future__ import annotations

import html
import json
import re
import subprocess
import sys
import time
import urllib.error
import urllib.request

BASE = "http://localhost:8460"
CONTAINER = "yooedge-pilot-app-1"
CACHE = "/var/www/html/wp-content/uploads/yootheme/cache"
GENERATED = re.compile(r"""(?:https?://[^/"' ]+)?/(?:index\.php\?yootheme=cache/|wp-content/uploads/yootheme/cache/)[^"' ]+""")
EDGE = re.compile(r"""/cdn-cgi/image/[^"' ]+""")
ACCEPT = "image/avif,image/webp,image/*,*/*;q=0.8"


def get(url: str, headers: dict[str, str] | None = None) -> tuple[int, bytes, dict[str, str], float]:
    req = urllib.request.Request(url, headers={"User-Agent": "yooedge-pilot", **(headers or {})})
    t = time.monotonic()
    try:
        with urllib.request.urlopen(req, timeout=120) as r:
            body = r.read()
            return r.status, body, dict(r.headers), time.monotonic() - t
    except urllib.error.HTTPError as e:
        return e.code, b"", dict(e.headers), time.monotonic() - t


def cache_stats() -> dict[str, int]:
    out = subprocess.run(
        ["docker", "exec", CONTAINER, "sh", "-c", f"if [ -d {CACHE} ]; then find {CACHE} -type f | wc -l; du -sb {CACHE} | cut -f1; else echo 0 0; fi"],
        capture_output=True, text=True, check=True,
    ).stdout.split()
    return {"files": int(out[0]), "bytes": int(out[1])}


def urls(page_html: str, pattern: re.Pattern[str]) -> list[str]:
    text = html.unescape(page_html).replace("\\/", "/")
    return [u.rstrip(",") for u in pattern.findall(text)]


def main() -> int:
    mode, pages_file, out = sys.argv[1:4]
    edge_host = sys.argv[4] if len(sys.argv) > 4 else None
    pages = [p.strip() for p in open(pages_file) if p.strip()]
    headers = {"X-Edge-Images": "1"} if mode == "edge" else {}

    before = cache_stats()
    found: dict[str, set[str]] = {"generated": set(), "edge": set()}
    page_times = []
    for path in pages:
        status, body, _, secs = get(BASE + path, headers)
        page_times.append(secs)
        text = body.decode("utf-8", "replace")
        found["generated"].update(urls(text, GENERATED))
        found["edge"].update(urls(text, EDGE))

    detail = []
    if mode == "native":
        for u in sorted(found["generated"]):
            local = BASE + re.sub(r"^https?://[^/]+", "", u)
            status, body, _, secs = get(local, {"Accept": ACCEPT})
            detail.append({"url": u, "status": status, "bytes": len(body), "secs": round(secs, 3)})
    elif edge_host:
        for u in sorted(found["edge"]):
            status, body, h, secs = get(edge_host + u, {"Accept": ACCEPT})
            detail.append({"url": u, "status": status, "bytes": len(body), "secs": round(secs, 3),
                           "type": h.get("Content-Type", ""), "cf_resized": h.get("cf-resized", "")[:40]})
    after = cache_stats()

    ok = [d for d in detail if d["status"] == 200]
    summary = {
        "mode": mode, "pages": len(pages), "page_secs_total": round(sum(page_times), 2),
        "generated_urls": len(found["generated"]), "edge_urls": len(found["edge"]),
        "fetched": len(detail), "fetched_200": len(ok),
        "fetch_secs_total": round(sum(d["secs"] for d in detail), 2),
        "bytes_total": sum(d["bytes"] for d in ok),
        "cache_files_added": after["files"] - before["files"],
        "cache_mb_added": round((after["bytes"] - before["bytes"]) / 1e6, 1),
    }
    if mode == "edge" and edge_host:
        summary["redirected_or_failed"] = [d["url"][:120] + f" -> {d['status']} {d.get('cf_resized', '')}" for d in detail if d["status"] != 200][:10]
    json.dump({"summary": summary, "detail": detail}, open(out, "w"), indent=1)
    print(json.dumps(summary))
    return 0


if __name__ == "__main__":
    sys.exit(main())
