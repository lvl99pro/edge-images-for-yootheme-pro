# Edge Images for YOOtheme Pro

Serves YOOtheme Pro's resized images (thumbnails, srcset widths, WebP/AVIF) through
**Cloudflare Image Transformations** instead of generating them with GD on your server. For
WordPress and Joomla. Code name: YOOedge. Not affiliated with YOOtheme GmbH.

**Why:** YOOtheme writes ~6 variants per original into its cache folder (measured: 749 originals →
4,507 files, 497 MB), generates them on the first visit, and its hashed URLs clash with page
caches and CDNs. With this plugin the browser asks Cloudflare for
`/cdn-cgi/image/width=768,height=480,fit=cover,format=webp,quality=85,onerror=redirect/<original>`
and the server never generates a variant. Research: `../docs/research/2026-12-11-edge-images.md`.

## Status — MVP 0.1.0-dev (2026-12-11)

| Scope | State |
|---|---|
| Transform mode (Cloudflare Image Transformations) | ✅ |
| Setting in the YOOtheme customizer: Settings → Advanced → **Edge Images** = Off / Test / On | ✅ |
| Guards: `onerror=redirect`, originals that Cloudflare cannot read stay with YOOtheme, origin fallback | ✅ |
| WordPress + Joomla packages (`bin/build.sh`) | ✅ |
| Zone check shown under the setting (M1) | ✅ — real zone answer verified 2026-12-11 (lvl99.pro): `200 application/json` `{"width":1,"height":1,"original":{…}}` → "OK" |
| Pilot on the Woolberry starter (`pilot/README.md`) | ✅ 2,593/2,593 URLs converted, cache +0 (vs +230 MB, 558 s GD); 402/402 delivered by Cloudflare |
| R2 mode, cache mode, purge, health panel | later |

## How it works

1. `url.resolve` listener at priority 20 (YOOtheme's own image listener runs at 10). Every
   YOOtheme image URL is `image:/<file>?<ops>&cachekey=…`; `TransformUrl` maps the ops:

   | YOOtheme | Cloudflare |
   |---|---|
   | `thumbnail=W,H,flip,x,y` | `width,height,fit=cover,gravity` (`flip` only swaps W/H for orientation; the URL already holds the final size) |
   | `crop=W,H,x,y` | `width,height,fit=crop,gravity` |
   | `resize=W,H,crop` | `width,height,fit=scale-down` (a colour background falls back) |
   | `rotate=90/180/270` | `rotate=270/180/90` (GD turns counter-clockwise, Cloudflare clockwise) |
   | `flip=h,v` | `flip=h/v/hv` |
   | `type=webp|avif|jpeg|png,q` | `format`, `quality` (WebP: q−5 below 100, see `pilot/README.md`) |

   Anything else (remote images, other angles, unknown ops) → YOOtheme unchanged.
2. **Mode** (`~theme.edge_images`): *Off* (default) · *Test* — only requests with the
   `X-Edge-Images` header (compare on the live site with a browser header extension) · *On*.
   Never inside the customizer preview.
3. **Guards**
   - `onerror=redirect` on every URL: if Cloudflare fails (quota, origin error), it answers 307
     to the original.
   - `SourceGuard`: AVIF/SVG originals (AVIF input is Enterprise-only), over 100 MP or 100 MB, or
     unreadable → YOOtheme generates as before (the redirect would ship the full original).
   - `OriginFallback`: a `/cdn-cgi/image/…` request that reaches the site means Cloudflare is not
     transforming (off for the zone, or the site is not proxied). The plugin redirects to the
     original and logs `{"level":"WARN","plugin":"edge-images","event":"origin_fallback",…}`.
     Joomla needs URL rewriting on for this; WordPress in a subfolder is not covered.

4. **Zone check** (advisory, never blocks the setting). When the customizer opens, the server
   requests `https://<site>/cdn-cgi/image/width=1,format=json/<YOOtheme placeholder image>`.
   Only a zone with Transformations on answers 200 + JSON. The result is shown at the end of the
   field description ("Zone check: OK …" / "not working — <reason>") and stored in YOOtheme's
   storage (`edge_images.zone_check`): a success is reused for 1 hour, a failure is re-checked on
   every customizer load and logged as `zone_check_failed`. The site URL comes from the CMS
   (`home_url('/')`, `Uri::root()`), because YOOtheme only keeps the base path. Needs the PHP curl
   extension; 3-second timeout; no redirects followed.

## Requirements

- YOOtheme Pro 5.0 (tested 5.0.56/5.0.58), PHP 8.1+, WordPress 6.4+ or Joomla 5.
- The site proxied by Cloudflare with **Images → Transformations → Enable for zone**.
  Free plan: 5,000 unique transformations/month (format/quality do not count), then $0.50/1,000.
- With **Test** mode and a page cache: exclude requests with `X-Edge-Images`, or the cached page
  may serve either version.

## Develop

```bash
composer install           # dev tools only; versions locked (same as dark-mode)
composer check             # pint + phpstan level 8 + pest
bin/build.sh all 0.1.0-dev # dist/edge-images-for-yootheme-pro-{wordpress,joomla}-0.1.0-dev.zip
tests/sandbox/run.sh       # integration test on the shared sandbox (see the script header)
```

Live Cloudflare comparison (needs a zone and a temporary tunnel): `poc/cloudflare/` and
`poc/README.md`. `poc/` is the proof of concept and is not packaged.
