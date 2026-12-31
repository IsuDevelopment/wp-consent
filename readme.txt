=== IsuDev Consent ===
Contributors: isudev
Tags: cookies, consent, privacy, google consent mode, gdpr
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.5.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Lightweight cookie consent banner for WordPress with Google Consent Mode v2, equal Accept/Reject controls, configurable categories and a pseudonymous consent log.

== Description ==

IsuDev Consent has no external scripts and is designed to remain compatible with full-page caching. It prints Consent Mode defaults before later tag loaders, updates the state from the first-party consent cookie, and only loads the banner CSS when the visitor needs to make a choice.

Settings are available under **Settings → Cookies**. The banner supports preferences, analytics and marketing categories, a configurable policy version, consent lifetime, a privacy-policy link and an optional validated Google Tag Manager container ID. GTM loads after the Consent Mode defaults; its no-JavaScript iframe is intentionally omitted because it cannot receive those defaults.

The name and description of every built-in category (including Necessary) can be overridden; an empty field keeps the translated default. Custom categories (ID, name, description) can be added below the built-in ones. They are stored in the consent cookie and log under their ID, appear in the data layer `consent` object and release `data-consent="<ID>"` snippets, but do not change Google Consent Mode. Adding one raises the policy version, so every visitor is asked again. The `isudev_consent_categories` filter receives the final list (e.g. to translate custom names with a multilingual plugin).

Third-party snippets can be delayed with `script type="text/plain"` and `data-consent="analytics"`, `marketing`, `preferences` or a custom category ID. The plugin emits `consent_update` and `consent_ready` data layer events for GTM integrations.

= JavaScript events and API =

The banner script fires two events on `window`. `event.detail` contains `consent` (an object of booleans: `preferences`, `analytics`, `marketing` and every custom category ID), `action` (`accept_all`, `reject_all` or `custom`; `null` for `ready`) and `state` (the raw cookie value).

* `isudev-consent:ready` – a returning visitor's stored choice was applied on page load.
* `isudev-consent:change` – the visitor made or changed a choice in the banner.

`window.isudevConsentApi` offers:

* `get()` – the current consent object as above, or `null` when no valid choice exists yet.
* `has( 'analytics' )` – whether a category (built-in or custom ID) is allowed.
* `open()` – open the banner on the settings layer.

The raw cookie state is also available as `window.isudevConsent` (`{ v, t, id, c }`). The banner script is deferred, so listen early, then check `get()` in case the event already fired:

`window.addEventListener( 'isudev-consent:change', ( e ) => { if ( e.detail.consent.analytics ) { /* load */ } } );`

= Embedded content =

With **Load them only after consent** switched on, frames and embed scripts of YouTube, Vimeo, Google Maps, Facebook, Instagram, TikTok, X, Spotify, SoundCloud and Dailymotion in blocks, post content and text widgets wait for marketing consent. The visitor sees a box of the same size with a button that loads that one item. Frames added by a page builder's own JavaScript are not covered. Change the list with the `isudev_consent_embed_services` filter (`domain => name`). To hold back any other frame, write `<iframe data-consent="marketing" data-consent-src="…" data-consent-service="Name">`.

= Withdrawing consent =

When a visitor switches a category off, the known cookies of common tools (Google Analytics, Hotjar, Clarity, Matomo, Meta, Google Ads, TikTok, Bing, Pinterest) are deleted and the page reloads, so scripts that were already running stop.

= WP Consent API =

If the WP Consent API plugin is active, the choice is passed on to it, so plugins that support it (Site Kit, WooCommerce and others) follow the banner.

When enabled in **Settings → Cookies**, the Gravity Forms DataLayer bridge emits a `gform_submit` event after successful submissions, including AJAX forms. It includes `form_id`, `form_name`, `form_type`, `form_status`, `page_location`, `page_path` and `page_title`. The optional reCAPTCHA setting changes the Gravity Forms script host to `recaptcha.net`.

Packaged installs update from GitHub releases through Plugin Update Checker. Source checkouts containing `.git` and Composer-managed installs do not self-update. Define `ISUDEV_CONSENT_DISABLE_SELF_UPDATES` or use the `isudev_consent_self_updates_enabled` filter to disable self-updates.

== Installation ==

Download `isudev-consent.zip` from the GitHub releases page and install it as a plugin, or require it with Composer:

`composer require isudev/consent`

== Changelog ==

= 1.5.0 =
* Fixed updates: installs from the release ZIP never offered a new version. Update to 1.5.0 by uploading the ZIP once; later versions arrive by themselves.
* Fixed updates falling back to GitHub's incomplete source archive when a release has no ZIP attached.
* Fixed withdrawing consent: known cookies are deleted and the page reloads, so running scripts stop.
* Fixed the consent log losing entries on busy sites and behind proxies such as Cloudflare (limit of 20 per 10 minutes per network).
* Fixed the privacy policy link being unreadable on themes that set a link colour, and buttons of both layers showing on themes that style `button`.
* Fixed the settings opened by a visitor with no way to close them without choosing again (× and Escape).
* Fixed the default message mentioning ads when marketing is switched off, and the banner showing when there is nothing to ask for.
* Fixed inline snippets running before the external file placed above them.
* Added blocking of embedded videos, maps and social posts until consent (on for new sites, off for existing ones).
* Added a small "Cookie settings" button for pages without a #cookie-settings link (on for new sites, off for existing ones).
* Added banner position, light and dark colours, button colour and a preview.
* Added loading Google Tag Manager only after consent.
* Added the consent ID in the banner settings and a CSV download of the log.
* Added support for the WP Consent API, WPML and Polylang.
* Simplified the settings page: grouped sections, "Ask again" instead of a version number, page caches cleared on save.
* Deleting the plugin now removes its settings and consent log. Download the CSV first if you need the proof.

= 1.4.1 =
* Fixed the settings switch knob, which never rendered: pseudo-elements inside `:where()` made browsers drop those rules.
* Added `--ic-switch-bg`, `--ic-switch-knob`, `--ic-switch-checked-bg` and `--ic-switch-checked-knob` design tokens.

= 1.4.0 =
* Added name and description overrides for each built-in cookie category.
* Added custom cookie categories with their own `data-consent` ID, cookie, data layer and log entries.
* Added `isudev-consent:ready` / `isudev-consent:change` window events and the `window.isudevConsentApi` helper (`get`, `has`, `open`).
* Added the `isudev_consent_categories` filter.

= 1.3.0 =
* Added an optional, validated Google Tag Manager container loader that runs after Consent Mode defaults.
* Added bundled Polish, German, Norwegian Bokmål, Swedish, Portuguese, French, Spanish, Ukrainian and Italian translations.
* Fixed packaged translation loading.

= 1.2.1 =
* Lowered banner selector specificity to zero for theme overrides.
* Added button background, text, border and hover design tokens.

= 1.2.0 =
* Added optional Gravity Forms `gform_submit` DataLayer events with page context.
* Added optional Gravity Forms reCAPTCHA loading from `recaptcha.net`.
* Modernized PHP array syntax across the plugin.

= 1.1.0 =
* Prepared the plugin as an installable standalone release.
* Added GitHub release updates for packaged installs.
* Added release version checks and clean ZIP packaging.
* Fixed the policy-version value emitted in the inline Consent Mode bootstrap.

= 1.0.0 =
* Initial standalone consent banner with Consent Mode v2, categories and pseudonymous consent logging.
