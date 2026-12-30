# Changelog

All notable changes to this project will be documented in this file.

## [1.1.0] - 2026-12-30

### Security
- Countdown frontend script no longer injects the expired message via
  `innerHTML`; it now uses safe DOM APIs (`textContent`), closing a stored-XSS
  vector reachable through a malicious block attribute.
- IP-whitelist lookups no longer trust client-supplied `X-Forwarded-For`,
  `X-Real-IP`, or `CF-Connecting-IP` headers by default. The server uses the
  direct connection IP unless the operator explicitly enables
  "Trust proxy / CDN headers" (or the new
  `mudrava_coming_soon_trust_proxy_headers` filter) on a genuinely proxied site.
- IP/CIDR whitelist entries are strictly validated (family + mask range). An
  out-of-range mask such as `10.0.0.0/33` is rejected on save instead of
  causing a fatal `ArithmeticError` on every public request. IPv6 CIDR ranges
  are now matched correctly.
- Preview tokens are regenerated server-side with a CSPRNG; the browser no
  longer generates access tokens with `Math.random()`.
- Guarded against array-typed `mudrava_cs_preview` cookie / query input that
  could fatal `hash_equals()` with a `TypeError`.
- `robots.txt` / `favicon.ico` system-request detection now matches exact paths
  instead of substrings, so pages whose slug contains those strings no longer
  bypass Coming Soon.
- GitHub updater accepts package downloads only from GitHub-owned hosts and
  re-activates the plugin only if it was active before the update.
- Added `X-Frame-Options: SAMEORIGIN` to the Coming Soon response.

### Fixed
- "Show Admin Bar Indicator" toggle now persists (key unified to
  `show_admin_bar`; the dead `show_admin_notice` key was removed).
- Countdown target date is stored as unambiguous UTC ISO 8601 (with `Z`) and
  the block editor shows/edits it in local time, fixing timezone drift.
- Launch date is normalized to UTC on save and interpreted in the site
  timezone for legacy naive values.
- Settings app shows a visible error state with retry instead of an eternal
  "Loading…" when the initial settings fetch fails.
- REST requests from the settings app now send the `X-WP-Nonce` header, so
  cookie-authenticated saves are authorized.
- Retry-After unit switching converts the value (24 hours → 1 day) instead of
  silently reusing the number under a new unit.
- 3-digit hex background/overlay colors are expanded to 6 digits so the CSS
  overlay `rgba()` computes correctly.
- `background_position` is validated against a conservative charset, preventing
  CSS injection.
- Uninstall now removes the correct updater transient keys and the page's
  revisions.
- GitHub updater hooks register unconditionally so cron-driven update checks
  see the plugin.
- Coming Soon page content is rendered with the global `$post` bound, so
  shortcodes/filters that rely on `get_the_ID()` work.
- Countdown units no longer wrap into a broken three-across row on narrow
  viewports; the grid is a fixed four columns that switches to two columns
  below 560px.

### Added
- Auto-contrast text color: a readable foreground is chosen from the
  background color's luminance.
- "Trust proxy / CDN headers" toggle in Access tab.
- Shared, unit-tested countdown time utilities (`src/shared/countdown-utils`).
- Block editor: countdown stops ticking once expired; `role="timer"` for
  accessibility; inserter example preview.
- WordPress script translations wired for the settings app (`wp_set_script_translations`).
- RTL stylesheets are now registered for the frontend and settings styles.
- Unsaved-changes guard and status in the settings app.

### Changed
- `ensure_page_exists()` is skipped on frontend requests while the mode is
  disabled (avoids a per-request post lookup).
- Plugin version unified across header, constant, package.json, and block.json.
- Author and credit links now point to `https://mudrava.com/em/`.

## [1.0.0] - 2026-02-08

### Added

- Initial release
- Coming Soon / Maintenance Mode with 503 status and Retry-After header
- Block editor-powered page content via custom post type
- Countdown Timer Gutenberg block (`mudrava/countdown`)
  - Configurable target date, visible units, custom labels, expired message
  - CSS Grid layout with responsive 2-column fallback
  - Vanilla JS frontend hydration
- Settings page (React + @wordpress/components)
  - General tab: enable/disable, SEO, retry-after (hours/days), launch date toggle
  - Access tab: bypass roles, IP whitelist (CIDR support), preview link
  - Advanced tab: background (color, image, size, position, blur, overlay), social links with labels, custom CSS, admin bar toggle
- Background image controls: size, position, blur, overlay colour/opacity
- Social links with platform selection (Facebook, X, Instagram, LinkedIn, YouTube, TikTok, Pinterest, GitHub, Telegram, Custom) and custom labels
- Launch Date with optional toggle — auto-deactivation when date passes
- Responsive typography with `clamp()` for headings and paragraphs
- Credit footer linking to mudrava.com
- Preview token system with secure cookie-based persistence
- Admin bar "Coming Soon: ON" indicator
- Dashboard/plugins admin notice
- Theme template override support
- Auto-updates via GitHub Releases API
- Full i18n support with text domain `wp-coming-soon-by-mudrava`
