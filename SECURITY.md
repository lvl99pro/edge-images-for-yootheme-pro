# Security policy

Please report vulnerabilities **privately**, never in a public issue.

- Once the repository is published, use its private vulnerability reporting: "Security" tab, then
  "Report a vulnerability".
- Include the affected version, the CMS (WordPress / Joomla), the YOOtheme Pro version, and the
  steps to reproduce.

You will get an acknowledgement within 7 days. Fixes are released as patch versions and credited
unless you ask otherwise.

## Scope notes

- **No credentials, no outbound calls.** The plugin never talks to the Cloudflare API and stores
  no token. It only rewrites image URLs in the HTML; Cloudflare's edge does the work.
- **Origin fallback redirect.** A request for `/cdn-cgi/image/<options>/<path>` that reaches the
  site is redirected (302, `no-store`) to `<path>`. The target is always a same-site absolute path:
  a single leading slash (never `//host`), no `.`/`..` segments (also percent-encoded), no
  backslash, and it must end in an image extension. It is not an open redirect and exposes nothing
  that the web server does not already serve directly.
- **Files read.** Only `getimagesize()`/`filesize()` on originals YOOtheme already references in
  the page; nothing from the request reaches a path.
- **Logs.** One JSON line per origin fallback, with the requested image path only.
