# IsuDev Consent

Lightweight cookie consent for WordPress: Google Consent Mode v2, equal Accept/Reject, categories (preferences,
analytics, marketing), a pseudonymous consent log, no external scripts. Returning visitors load ~0.8 KB inline in
`<head>` and ~2.8 KB (gzip) deferred JS; the CSS loads only while the banner is shown. Page-cache safe.

- Settings → Cookies: texts, categories, policy version (raise to ask again), lifetime, GTM container ID and 30-day totals.
- Categories: override the name/description of each built-in category (empty = translated default) and add custom
  categories (ID, name, description). Custom ones live in the cookie, log and dataLayer `consent` object under their
  ID and release `data-consent="<ID>"` snippets; they do not touch Consent Mode. Raise the policy version after adding
  one. Filter `isudev_consent_categories` gets the final list (e.g. for multilingual names).
- Re-open the banner: a link to `#cookie-settings` or any element with `data-consent-open`.
- Load a third-party snippet only after consent: `<script type="text/plain" data-consent="analytics">…</script>`
  (`preferences`, `analytics`, `marketing` or a custom category ID).
- JavaScript hooks on `window`:
  - `isudev-consent:ready` — stored choice applied on page load; `isudev-consent:change` — visitor saved a choice.
    `event.detail` = `{ consent: { preferences, analytics, marketing, …custom IDs: bool }, action, state }`
    (`action`: `accept_all` / `reject_all` / `custom`, `null` on ready; `state`: raw cookie `{ v, t, id, c }`).
  - `window.isudevConsentApi.get()` (consent object or `null` before a choice), `.has('analytics')`, `.open()`.
  - `window.isudevConsent` — the raw cookie state. The script is deferred: add the listener early and also check
    `get()` in case `ready` already fired.

  ```js
  const run = ( consent ) => consent?.analytics && loadMyTracker();
  window.addEventListener( 'isudev-consent:change', ( e ) => run( e.detail.consent ) );
  window.addEventListener( 'isudev-consent:ready', ( e ) => run( e.detail.consent ) );
  run( window.isudevConsentApi?.get() );
  ```
- GTM: enter a validated container ID (`GTM-…`) in Settings → Cookies. Its loader runs after the plugin's Consent
  Mode snippet; use `consent_update` / `consent_ready` dataLayer events or the built-in consent checks in tags.
  The no-JavaScript GTM iframe is deliberately omitted because it cannot receive Consent Mode defaults.
- Styling: the plugin selectors have zero specificity. Override tokens with a selector such as
  `:root :where(.ic-banner)`. Secondary buttons use `--ic-btn-secondary-bg`, `--ic-btn-secondary-color`,
  `--ic-btn-secondary-border` and matching `--ic-btn-secondary-hover-*` tokens. Primary buttons use the matching
  `--ic-btn-primary-*` tokens. Settings switches use `--ic-switch-bg` and `--ic-switch-knob` (off) and
  `--ic-switch-checked-bg` / `--ic-switch-checked-knob` (on, default to the primary button colours).

Details and the rationale: `.agents/code-map/isudev-consent.md` in the repository.
