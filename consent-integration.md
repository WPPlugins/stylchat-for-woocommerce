# Consent integration

Configure WooCommerce > Settings > Stylchat AI > Privacy & Consent.

## WP Consent API

The default, Automatic, selects this mode when the WP Consent API is active, uses the CookieYes banner when only CookieYes is active, and otherwise uses the built-in "Load chat assistant" button.

Install WP Consent API and connect your banner to it. The selected category
(marketing, statistics, or preferences) must have an explicit `allow` choice.
Unconfigured API and opt-out defaults do not authorize loading. Acceptance and
withdrawal use the standard `wp_listen_for_consent_change` event. Cookie expiry
and revocation are rechecked on page resume. External mode never uses saved
Stylchat opt-in or shows a second prompt.

## Custom banner

Select Custom banner integration. Your site adapter supplies a synchronous
reader returning exactly `allow`, `deny`, or `pending` for the requested category.
The reader must validate the banner's actual visitor choice, expiry and category;
never return allow just because a banner exists or has closed. Missing, invalid,
expired or unreadable consent must return pending or deny. Stylchat does not
persist external answers.

Register before the loader by defining this function in a first-party script:

```javascript
window.StylchatConsentAdapter = function (category) {
  // Replace with your banner's documented consent getter and expiry checks.
  return 'pending';
};
```

Or register after the loader:

```javascript
window.StylchatConsentBridge.register(function (category) {
  // Read the banner's current choice every time; do not cache an old allow.
  return 'pending';
});
```

After every acceptance, rejection, settings save, expiry or reset, notify:

```javascript
if (window.StylchatConsentBridge) {
  window.StylchatConsentBridge.refresh();
}
// Equivalent after the loader is ready:
document.dispatchEvent(new CustomEvent('stylchat_consent_changed'));
```

Enqueue the adapter with `stylchat-consent-loader` as a WordPress script dependency
for predictable ordering. Do not put arbitrary JavaScript into an admin setting.
Readers are reevaluated before widget initialization and on pageshow/visibility.
A denial of the loading category calls the hosted widget full opt-out API to
remove chat, cancel activity and clear Stylchat storage without reloading. A later
explicit grant reinitializes chat with fresh purpose readers; it does not restore
the old identity or queued calls. A full opt-out already active before loader withdrawal is not reversed.
Older cached widgets without the full opt-out API retain a reload fallback.
The adapter must persist its current choice before notifying the bridge.

## CT Ultimate GDPR / Vuetech

CT Ultimate GDPR is not automatically connected by installing WP Consent API.
A site bridge must map its documented category/level decisions into the selected
WP Consent API category, or implement the custom reader above. Its storefront
uses the `ct-ultimate-gdpr-cookie` cookie and the jQuery event
`consentUpdated.ctUltimateGdpr`. Wire that event plus all rejection/reset actions
to refresh the custom reader. Validate decoded consent, selected categories,
`consent_declined` and `consent_expire_time`; do not equate every positive level
with marketing consent. Confirm level meanings against the site's configuration.
The core plugin does not guess vendor-specific category mappings.

## Built-in mode and upgrades

Built-in mode explicitly selects Stylchat's independent prompt. Use it only when
that is the site's intended consent collection mechanism. It remembers permission
per widget and exposes withdrawal. External banner choices are not consulted in
this mode. Upgrades default to WP Consent API; stores previously using automatic
fallback must connect a banner or explicitly select built-in mode. Purge page and
asset caches when upgrading. The admin setup notice is guidance, not a claim that
the banner is connected: confirm the storefront flow.

## Verification

With a fresh visitor: zero app.stylchat.com/api.stylchat.com requests until the
selected category is explicitly allowed; no second prompt in external modes.
Reject, then allow; ensure exactly one widget load. Withdraw, resume another tab,
expire/delete consent, and reload: no subsequent widget load. Check delayed banner
scripts, blocked browser storage, cached pages and returning visitors. A build or
unit test does not establish that a remote banner is connected.


## Local lifecycle regression checks

Run `node --test tests/consent-loader.test.cjs` for loader contract checks.
For Chrome checks against the actual hosted-widget bundle, set
`STYLCHAT_WIDGET_ROOT` to the app checkout (with built `public/v1` bundles and
its Puppeteer dependency installed), then run
`node --test tests/consent-widget-browser.test.cjs`. `CHROME_PATH` can select
an installed Chrome binary. These tests use a local intercepted browser fixture;
they do not update a WordPress site or establish installed-release acceptance.
