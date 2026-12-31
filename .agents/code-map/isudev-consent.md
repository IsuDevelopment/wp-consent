# Code map: isudev-consent

Lightweight cookie consent banner (`packages/plugins/isudev-consent`, Composer `isudev/consent`, namespace
`IsuDev\Consent`, text domain `isudev-consent`). Generic on purpose — nothing Butik-specific, meant to be forked
into a standalone plugin (user plan 2026-09-28) because banner plugins (CookieYes…) top speed reports. PHP + one
plain JS and CSS file, no build step.

## Entry points

| Concern | Files |
| --- | --- |
| Bootstrap | `isudev-consent.php` — header, flat glob of `includes/*.php`, activation → `install_defaults()` (new sites only: embeds blocked, re-open button on) + log table; deactivation clears the cron. `uninstall.php` drops the table and options; `wpml-config.xml` makes typed texts translatable |
| Settings | `includes/settings.php` — option `isudev_consent` (`version`, `days` 30–395, `title`, `message`, `categories` preferences/analytics/marketing, `category_texts` name/desc overrides incl. necessary, `custom_categories` [{id, name, desc}] max 20, validated `gtm_id`), `get_config()`, `default_texts()`, `get_texts()` (settings override translated defaults), `get_categories()` (enabled built-ins + custom as {id, key, name, desc}, filter `isudev_consent_categories`), look (`theme`, `position`, `accent`), `block_embeds`, `float_button`, `gtm_after_consent`. `sanitize()`: `version` only goes up (`ask_again` or an added category) and must stay idempotent, WordPress can call it twice per save. Saving clears page caches (`purge_page_caches()`). Page: `includes/settings-page.php`, Settings → Cookies (`manage_options`) |
| Embeds | `includes/embeds.php` `block_embeds()` on `render_block`, `the_content`, text/HTML widgets: known hosts' `<iframe src>` → `data-consent-src`, `<script src>` → `type="text/plain"`; same HTML for everyone (cacheable). JS draws `.ic-embed` placeholders of the same size. Category: marketing → preferences → first available |
| WP Consent API | `includes/wp-consent-api.php` (opt-in, registered) + `syncConsentApi()` in JS |
| Updates | `includes/update-checker.php`. `is_composer_managed()` ignores the ZIP's own `vendor/`, whose root package is `isudev/consent`; with `isInstalled()` no ZIP install up to 1.4.1 ever updated. Only the `latest_release` strategy with our ZIP attached: tag and branch fallbacks would install the source archive without `vendor/` |
| Head | `includes/frontend.php` `print_head()` @ `wp_head` 0: `dataLayer`/`gtag` stub, Consent Mode v2 defaults (all denied except `security_storage`, `wait_for_update` 500, `ads_data_redaction`), then — if cookie `isudev_consent` has the current `v` — `gtag('consent','update')` from it. `includes/gtm.php` optionally loads validated `GTM-…` at priority 1. With `gtm_after_consent` it only defines `isudevConsentGtm(c)`, called from the stored choice or by consent.js. Must stay before any tag loader |
| Banner | `enqueue()` — `assets/consent.js` (footer, `defer`) + `window.isudevConsentConfig` (cookie, version, days, categories, texts, privacy page URL from `wp_page_for_privacy_policy`, CSS URL, log URL). JS builds the banner only without a valid choice, injects `assets/consent.css` then; `role="dialog"` non-modal, full-width dark bar. Layer 1: Settings · Reject · Accept all (same size, Accept filled = suggested). Layer 2 (Settings): intro, categories with `role="switch"` checkboxes (Necessary "always on"), Reject · Save choices · Allow all. Phones: Accept, Reject, Settings. Closable (×, Escape) only when a valid choice exists. Re-open: `a[href$="#cookie-settings"]` or `[data-consent-open]` (focus moves in, returns on close), or the `.ic-reopen` button when the page has no such link. `?isudev-consent-preview` shows the banner and saves nothing |
| Choice | cookie `isudev_consent` = JSON `{v, t, id (UUID), c: {p, a, m, <custom id>}}`, `SameSite=Lax`, `Secure` on HTTPS, `max-age` = days; `gtag('consent','update')`; dataLayer `consent_update` (on choice) / `consent_ready` (later page views) with `{preferences, analytics, marketing, <custom ids>}`; window events `isudev-consent:ready` / `isudev-consent:change` (`detail: {consent, action, state}`); `window.isudevConsentApi` `get/has/open`; withdrawal → delete known cookies (`TRACES`) + reload; releases, in page order, `<script type="text/plain" data-consent="analytics\|marketing\|preferences\|<custom id>">` |
| Log | `includes/log.php` — table `{prefix}isudev_consent_log` (`consent_id`, `choices` text `preferences=1,…,<custom id>=0`, `action` accept_all/reject_all/custom, `version`, `ip_hash` = HMAC of IPv4 /24 or IPv6 /48 with `wp_salt('nonce')`, `created_at` GMT), schema option `isudev_consent_db`; `POST /wp-json/isudev-consent/v1/log` (public, `sendBeacon`, 120 per 10 min per network, counted in the table; address filter `isudev_consent_client_ip`); daily cron prunes rows > 2 years; CSV: `admin-post.php?action=isudev_consent_export` |
| Translations | Bundled `pl_PL`, `de_DE`, `nb_NO`, `sv_SE`, `pt_PT`, `fr_FR`, `es_ES`, `uk` and `it_IT` PO/MO catalogues in `languages/`; template POT is also there |

## External couplings

- Google Consent Mode v2 command names and storage keys; optional GTM reads `dataLayer` after consent initializes it.
- Theme footer pattern: "Cookie settings" link `#cookie-settings`; stage footer (DB) got "Ustawienia cookies".
- Styles fall back from `--ic-*` to `theme.json` presets (`--wp--preset--color--primary`, `surface`, `contrast`,
  `muted`, `border`, `primary-hover`, font `body`).

## Decisions

- Reject is on the first layer and the same size as Accept (EDPB Cookie Banner Taskforce 2023: no reject on layer 1 = breach for most DPAs). Accept may be the filled/suggested button (user decision 2026-09-28, variant 1 instead of a Reserved-style banner without reject). Closing without a choice is not consent, so there is no ×.
- No server-side cookie check: the HTML stays cacheable (LiteSpeed full-page cache); everything reads the cookie in JS.
- No GTM `noscript` iframe: it cannot receive Consent Mode defaults and would bypass the consent gate for visitors without JavaScript.
- CSS is not enqueued: returning visitors load only the head snippet (~0.8 KB) + the deferred script (~5.5 KB gzip).
- Embeds and the re-open button are on for new sites only (2026-12-31): an update must not change how a client's site looks.
- "Show content" on a placeholder loads one item and stores no consent.
- Withdrawal reloads the page: a running third-party script cannot be stopped otherwise.
- Categories map: preferences → functionality/personalization storage, analytics → analytics_storage,
  marketing → ad_storage, ad_user_data, ad_personalization.

## Verify

- `node tests/banner.js` (header explains the variables; overwrites settings, disposable site only) and `composer check`.
- Not covered: Gravity Forms (commercial), page builders that create frames in JavaScript.

- New visitor (private window) at 390 and 1280: banner bottom (full width, or 460 px corner box when chosen), no CLS, keyboard reachable.
- Reject → cookie set, banner gone, `dataLayer` has `consent update` denied and `consent_update`; reload → no banner,
  no `consent.css` request, `consent_ready`. Footer "Ustawienia cookies" → settings open, focus on the first switch.
- Settings → Cookies shows the 30-day totals; `wp db query "SELECT * FROM wp_isudev_consent_log ORDER BY id DESC LIMIT 3"`.
- Tick "Ask again" and save → every visitor sees the banner again.
