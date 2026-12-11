# YOOedge Images — proof of concept (transform mode)

Question: can a plugin make YOOtheme Pro serve its generated image variants through **Cloudflare
Image Transformations** (`/cdn-cgi/image/…`) instead of generating them with PHP/GD, using only
YOOtheme's event system?

**Answer: yes, on the HTML side.** Verified on 2026-12-11 in the WordPress sandbox
(`page-builder/sandbox`, WordPress 7.1.5, PHP 8.4, YOOtheme Pro 5.0.56).

## How it works

- `bootstrap.php` registers a `url.resolve` listener at **priority 20**. The dispatcher runs the
  highest priority first, so it sees each path before YOOtheme's `LoadImageUrl`, which uses 10.
- `TransformUrl::map()` is a pure function. It parses `image:/<file>?<ops>&cachekey=…` and maps:

  | YOOtheme op | Cloudflare option |
  |---|---|
  | `thumbnail` | `width`, `height`, `fit=cover`, focal point → `gravity` |
  | `crop` | `fit=crop` |
  | `resize` (plain background) | `fit=scale-down` |
  | `flip` | `flip` |
  | `rotate` (90/180/270) | `rotate` |
  | `type` | `format` + `quality` |

  It returns `null` for anything it cannot express: an unknown op, a coloured resize background, an
  odd rotation angle, a remote source, or an unsupported format.
- `ResolveListener` resolves the **original** file through the rest of the chain to get its public
  path, then returns `/cdn-cgi/image/<options>/<path>`. In every other case it calls `$next`, so
  YOOtheme generates the image exactly as before.
- **PoC gate:** it only rewrites when the request carries `X-YOOedge-PoC: 1`. Other users of the
  shared sandbox are unaffected. It is also skipped inside the customizer.

## Results

| Check | Result |
|---|---|
| Unit tests (`php tests/TransformUrlTest.php`, PHP 8.4) | ✅ 14/14: thumbnail + WebP, focal point, orientation flag, fractional rounding, crop, resize, rotate 90/180, and 6 fallback cases |
| Page 541 without the header (native) | 77 image URLs: **60 YOOtheme-generated**, 17 originals |
| Page 541 with the header | 77 image URLs: **60 Cloudflare transforms, 0 YOOtheme-generated**, 17 originals (same as native) |
| srcset widths and AVIF/WebP `<source>` | preserved (`width=768/1024/1366,…,format=webp,quality=85`) |
| Background images (UIkit `data-sources` JSON) | rewritten too |
| WP, in-process (`tests/wp-step2.php`) | ✅ 4/4: edge URL with cache-friendly URLs off **and on**; native URL in the customizer and without the header |
| Joomla 5 article 4 (`tests/joomla-article.sql`), without the header | 9 image URLs: **7 YOOtheme-generated** (`component/ajax?p=cache/…`), 2 originals |
| Joomla 5 article 4, with the header | 9 image URLs: **7 Cloudflare transforms, 0 YOOtheme-generated**, 2 originals |

Example output:

```
/cdn-cgi/image/width=768,height=480,fit=cover,format=webp,quality=85/wp-content/uploads/2026/12/test-image-2.jpg
```

## Real Cloudflare (2026-12-11, zone lvl99.pro)

Temporary tunnel `yooedge-poc` exposing only `/wp-content/uploads/*.{jpg,png,webp,gif}` of the sandbox
(`cloudflare/tunnel.yml.tmpl`); Image Transformations enabled on the zone. `cloudflare/compare.py`
fetches each native GD variant locally and its `/cdn-cgi/image/` twin through the zone, then compares
status, type, dimensions and the mean absolute RGB difference (0–255).

| Set | Result |
|---|---|
| Page 541, 36 unique variants (thumbnail, srcset widths, WebP) | ✅ 36/36: same type and size; max diff **0.76**; Cloudflare bytes −13 % |
| 11 extra ops (`tests/wp-ops-pairs.php`): focal points, crop, rotate, flip, resize | ✅ after 2 fixes: max diff 1.24; `resize` height 187 vs GD 188 (1 px rounding) |

Bugs the live test found (unit tests had encoded the wrong assumption):
- **`thumbnail` 3rd argument is not a mirror.** It swaps W/H to follow the source orientation, and the
  URL already carries the swapped size, so it is now ignored (was `flip=h`).
- **Rotation direction.** GD rotates counter-clockwise, Cloudflare clockwise: GD 90 → Cloudflare 270.

Edge cases (second run, same day; `tests/wp-edge-cases.php`, images made with ImageMagick under
`uploads/yooedge-test/` and removed afterwards — recipe below):

| Case | GD (native) | Cloudflare |
|---|---|---|
| PNG with alpha → PNG / WebP q100 / AVIF | ok | ✅ same size; alpha diff ≤ 0.13; composited on white/black ≤ 0.31 (raw RGB diff is large only under fully transparent pixels) |
| AVIF output 768 and **1600** px wide | ok | ✅ AVIF both (the documented 1,200 px AVIF limit did not trigger a fallback here); diff ≤ 0.88 |
| 8000×6000 JPEG (48 MP) → 1920×1080 WebP/JPEG | ok | ✅ diff ≤ 1.75 |
| 13000×400 JPEG (side > 12,000 px) | ok | ✅ diff 0.98 |
| 11000×10000 JPEG (**110 MP**) | ok | ❌ 403, `cf-resized: err=9413` (over 100 MP) |
| **AVIF original** | ok | ❌ 415, `err=9520` (AVIF input is Enterprise-only) |
| Corrupt file named `.jpg` | 404 | ❌ 415, `err=9412` |
| Same three with `onerror=redirect` | — | 307 → the original file |

Takeaways for the MVP:
- Add `onerror=redirect` to every URL as the safety net (verified for 9412/9413/9520; quota error
  9422 needs 5,000 transforms and is **not** verified, the docs say it behaves the same).
- Do not rely on the redirect for known-unsupported inputs: it would ship a 110 MP original to the
  browser. Fall back to YOOtheme (`$next`) up front for `.avif` sources and for originals over
  100 MP / 100 MB (a local `getimagesize`, which YOOtheme already does and caches).

```bash
# Edge-case images (any dir), then copy to wp-content/uploads/yooedge-test/ in the sandbox
magick -size 800x600 radial-gradient:'#e33'-'#33e' \( -size 800x600 xc:none -fill white -draw 'circle 400,300 400,80' \) -compose CopyOpacity -composite alpha.png
magick -size 8000x6000 plasma:fractal -quality 85 large.jpg
magick -size 11000x10000 gradient:'#246'-'#fc8' -quality 80 huge-110mp.jpg
magick -size 13000x400 gradient:'#2a6'-'#a26' -quality 85 wide-13000.jpg
magick -size 1600x1000 plasma:fractal -quality 60 photo.avif
echo "not an image" > broken.jpg
```

Other observations:
- `format=webp` returns JPEG when the request has no `Accept: image/webp`; browsers reach these URLs
  through `<source type="image/webp">`, so they send it.

## Not covered

- **Real Cloudflare:** quota exhaustion (error 9422) itself; animated GIF/WebP.
- **Cache folder.** No generator URL appears in the HTML, so the browser never calls YOOtheme's image
  route. This follows from the output; disk usage was not measured.
- **Not exercised:**
  - the customizer skip and cache-friendly URLs were tested in-process on WordPress only (both CMSs
    read the same `app.isCustomizer` and `~theme.image_urls` keys, but Joomla was not run)
  - a real customizer session in a browser
  - images that YOOtheme only builds on the client side, if any
- **Not implemented:** R2 mode, cache mode, settings UI, health panel, purge, and removing the PoC
  header gate.

## Run it again

```bash
php yooedge-images/poc/tests/TransformUrlTest.php        # any PHP ≥ 8.1
cd page-builder/sandbox
C=yootheme-lab-wordpress-1
docker cp ../../yooedge-images/poc $C:/var/www/html/wp-content/plugins/yooedge-images-poc
docker exec $C chown -R 33:33 /var/www/html/wp-content/plugins/yooedge-images-poc
docker compose run --rm wp-cli wp plugin activate yooedge-images-poc
curl -s -H 'X-YOOedge-PoC: 1' 'http://127.0.0.1:8080/?page_id=541' | grep -o '/cdn-cgi/image/[^" ]*' | head
docker compose run --rm wp-cli wp plugin deactivate yooedge-images-poc
# Step 2 on WordPress (plugin loaded in-process, nothing activated)
docker compose run --rm -v "$PWD/../../yooedge-images/poc/tests/wp-step2.php:/tmp/t.php:ro" wp-cli wp eval-file /tmp/t.php
```

Joomla (the plugin is `joomla/` + the shared `src/` classes as `lib/`, assembled by `build-joomla.sh`):

```bash
out=$(yooedge-images/poc/build-joomla.sh /tmp/yooedge-build/yooedgeimages)
J=yootheme-lab-joomla-1
docker cp "$out" $J:/var/www/html/plugins/system/yooedgeimages
docker exec $J chown -R www-data:www-data /var/www/html/plugins/system/yooedgeimages
docker exec $J php cli/joomla.php extension:discover
docker exec $J php cli/joomla.php extension:discover:install   # then extension:enable <id>
docker exec -i yootheme-lab-joomla-db-1 mariadb -uapp -papp-local joomla < yooedge-images/poc/tests/joomla-article.sql
curl -s -H 'X-YOOedge-PoC: 1' 'http://127.0.0.1:8090/index.php?option=com_content&view=article&id=4' | grep -o '/cdn-cgi/image/[^" ]*'
docker exec $J php cli/joomla.php extension:disable <id>
```

Gotcha: the first web request right after `discover:install` + `enable` failed with *Class
"…\\YooEdgeImages" not found* although the namespace map and files were correct; a retry seconds later
worked. Probably the web PHP still held the old `autoload_psr4.php` (opcache). On a shared site, enable
and check immediately, ready to disable.
