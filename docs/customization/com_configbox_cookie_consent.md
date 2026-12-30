---
sidebar_label: "Cookie consent"
description: "Connect your cookie banner to CBX: one window event tells the storefront what the visitor agreed to, and Google Analytics, Google Maps and other sites' videos wait for it."
---

# Customization — Cookie consent (connecting your cookie banner)

> **Audience:** web developers of a store · **Code:** `assets/javascript/consent.js` (`configbox/consent`),
> `assets/javascript/consentbridges.js`, `assets/javascript/tracking.js`, `assets/javascript/partnerLocator.js`,
> `views/partnerlocator/tmpl/map_consent.php`, `helpers/tracking.php` · **Setting:** *Wait for cookie
> consent* (`consent_required`, Settings > Data protection) · **Spec:** `tests/specs/frontend/cookie-consent.spec.ts`

CBX has **no cookie banner of its own**. Your website has one (a consent management platform, *CMP*:
Cookiebot, Complianz, Klaro, Usercentrics, Joomla's or WordPress's own, a hand-made one). It asks the visitor;
CBX listens. Everything on the storefront that tracks visitors or loads content from another company's server
waits for the matching **category**:

| Category | What waits for it in CBX |
|---|---|
| `statistics` | Everything that points to a person in [conversion tracking](com_configbox_conversion_tracking.md): the user ID in the `dataLayer`, and user, session and client ID in the store's own record - and with them every event the server would report to Google |
| `external_media` | Google Maps on the dealer locator (a "Load map" stand-in shows instead); product videos and embedded pages already load only on the visitor's click, and that click grants the category for the page |
| `marketing` | Google's `ad_user_data` and `ad_personalization` in what the server reports; your own scripts |

Any other name works too, for your own scripts.

**The switch.** *Wait for cookie consent* (`consent_required`) is **on for a new install and off for a store
that was running before** (migration 3.8.390): a running store has its banner configured, and statistics
going quiet overnight because nobody told the banner about CBX's categories would look like a fault. While it
is off, every category counts as granted and nothing waits - exactly the behaviour before this feature. The
page learns the setting from the app config (`server.config.consentRequired`); the back office never waits.

## 1. Telling CBX what the visitor agreed to

**Nothing to do for many banners.** While *Wait for cookie consent* is on, `configbox/consentbridges` listens to

- **Google consent mode v2**: `gtag('consent', 'update', {...})`. `analytics_storage` becomes `statistics`,
  `ad_storage` becomes `marketing`. Read from `window.dataLayer` and from the data layer named in the settings of
  Conversion tracking;
- the **WP Consent API** on WordPress (`statistics`, `marketing`).

Neither knows `external_media`: that still needs one of the ways below. So does a banner that sets consent inside
Tag Manager only, because the page's `dataLayer` then shows nothing.

Three ways; use whichever your banner makes easy. All of them can be used together.

**a) The window event `cbx:consent`** - any time, as often as the choice changes. `true` grants, `false` takes
back; categories not named stay as they are.

```js
window.dispatchEvent(new CustomEvent('cbx:consent', {
	detail: { statistics: true, marketing: false, external_media: true }
}));
```

**b) The global `window.cbxConsent`** - for a banner that has an answer before CBX's scripts run (a returning
visitor). Read once when `configbox/consent` starts.

```html
<script>window.cbxConsent = { statistics: true, external_media: true };</script>
```

**c) The attribute `data-cbx-consent-grant`** - a click on any element with it grants the categories it names
(space-separated). CBX's own "Load map" button and the video play buttons use it; so can your own buttons.

```html
<button type="button" data-cbx-consent-grant="external_media">Show the video</button>
```

### Examples for common banners

Map the banner's own categories onto CBX's. Put the snippet into your website's footer (or your template),
after the banner's script.

**Cookiebot**

```js
function cbxFromCookiebot() {
	window.dispatchEvent(new CustomEvent('cbx:consent', { detail: {
		statistics: Cookiebot.consent.statistics,
		marketing: Cookiebot.consent.marketing,
		external_media: Cookiebot.consent.marketing
	}}));
}
window.addEventListener('CookiebotOnConsentReady', cbxFromCookiebot);
```

**Complianz** (WordPress)

```js
document.addEventListener('cmplz_status_change', function () {
	window.dispatchEvent(new CustomEvent('cbx:consent', { detail: {
		statistics: cmplz_has_consent('statistics'),
		marketing: cmplz_has_consent('marketing'),
		external_media: cmplz_has_consent('marketing')
	}}));
});
```

**Klaro** - in the Klaro config, one service per category with a callback:

```js
{ name: 'cbx-statistics', purposes: ['statistics'],
  callback: function (consent) {
	window.dispatchEvent(new CustomEvent('cbx:consent', { detail: { statistics: consent } }));
  } }
```

**Any other banner** (Joomla's or WordPress's own consent tools, Usercentrics, a hand-made one): find the
banner's "consent changed" hook or event in its documentation and dispatch `cbx:consent` from it as above.

## 2. Asking in your own scripts

`configbox/consent` is an ES module: `import consent from 'configbox/consent';` in a script of yours, `cbrequire` in
a template (see [Assets & JavaScript](com_configbox_assets_and_amd.md)).

| Member | What it does |
|---|---|
| `granted(category)` | A Promise that resolves (with the category) once it is granted - at once when it already is, or when the store does not wait for consent |
| `isGranted(category)` | `true` / `false`, now |
| `grant(categories)` | Grants one category (`'statistics'`), several (`'statistics marketing'`) or an array |
| `grant(categories, {always: true})` | Grants and keeps the grant for the site, across visits (`localStorage` `cbxConsentAlways`) |
| `isKept(category)` | Whether the visitor kept the category for the site |
| `revoke(categories)` | Takes them back, a grant kept for the site included |
| `isRequired()` | Whether the store waits for consent at all |
| `getState()` | A copy of the categories decided so far |
| `CATEGORIES` | `['statistics', 'marketing', 'external_media']` |

After every change the module dispatches **`cbx:consent-changed`** on `document` (bubbling), with
`detail.granted` = the whole map.

```js
cbrequire(['configbox/consent'], function (consent) {
	consent.granted('marketing').then(function () {
		// load your marketing pixel here
	});
});
```

**What is remembered.** Grants are kept for the browser tab in `sessionStorage` (key `cbxConsent`), so a banner
that speaks only on its first page is not needed again on every page. Storing the visitor's choice is what a
consent tool may do without asking; the value identifies nobody and never leaves the browser. Your banner stays
in charge: `false` in a `cbx:consent` event takes a grant back at once. Note that a script that already ran
(Google Maps once loaded) is not unloaded by a revocation - the next page load respects it.

**Kept for the site: "Always load maps on this site".** Under *Load map* the visitor can tick *Always load maps on
this site*. That grant is kept across visits in `localStorage` (key **`cbxConsentAlways`**, `{"external_media": true}`)
and applies before anything else on every later page. It is the visitor's own choice for this one category, so a
consent tool may keep it like its own record; it identifies nobody and never leaves the browser. **Your banner still
wins:** `false` for the category - a `cbx:consent` event, `window.cbxConsent`, or `revoke()` - deletes the kept grant
too. While a kept grant loaded the map, a note on the map says *Maps load on this site without asking.* with
*Ask me again*, which takes it back (maps wait again from the next page).

Hooks for your own markup: a ticked `<input data-cbx-consent-remember>` in the same `[data-cbx-consent-box]` as a
`data-cbx-consent-grant` button keeps that grant (else the button's parent is searched); any element with
`data-cbx-consent-forget="external_media"` takes categories back on click, kept ones included - put such a button in
your privacy policy page or footer if you want one there. In scripts: `grant(categories, {always: true})` and
`isKept(category)`.

## 3. What each gate does

- **Events in the browser** (`configbox/tracking`). Events always reach the `dataLayer`; which tag may fire is decided
  by Tag Manager's own consent checks. The user ID is left out until `statistics` is granted.
- **The store's own record.** Without `statistics` an event is kept without user, session and client ID, page and order.
  The server learns the answer from the cookie `cbx_consent` (`s1m0`: statistics yes, marketing no).
- **Events the server reports.** Sent only for a visitor who granted `statistics`; the event's row says why one was
  not sent.
- **Google Maps** (dealer locator, map provider *Google Maps*). While `external_media` is not granted the map
  area shows the template part **`map_consent`** (`views/partnerlocator/tmpl/map_consent.php`, override it as
  `templates/partnerlocator/map_consent.php`; keep the class `cb-locator-map-consent` and the
  `data-cbx-consent-grant` button; the card inside names the provider, says that loading sends the IP address and
  links the privacy policy, `$this->privacyPolicyUrl`) and `maps.googleapis.com` is not contacted. The search and the list work
  without the map. Pressing *Load map*, or the banner granting `external_media`, loads Google Maps. The built-in
  map (provider *built-in*) loads nothing from other sites and never waits.
- **Product videos and embedded pages** (`views/productmedia`). Unchanged: the still image comes from your own
  server, the player loads only on the visitor's click (`youtube-nocookie.com` for YouTube), and that click
  grants `external_media` for the page. The note under the play button (`.cb-gallery-play-note`, outside the
  button) says where the video plays from and links the privacy policy (`.cb-gallery-play-policy`,
  `$this->privacyPolicyUrl` of `productmedia`); it hides once the player loads.

Texts of the stand-in: `LOCATOR_MAP_CONSENT_TEXT`, `LOCATOR_MAP_CONSENT_BUTTON`, `LOCATOR_MAP_CONSENT_NOTE`,
`LOCATOR_MAP_CONSENT_ALWAYS`, `LOCATOR_MAP_CONSENT_KEPT`, `LOCATOR_MAP_CONSENT_ASK_AGAIN`, `LOCATOR_MAP_CONSENT_FORGOTTEN`
([language overrides](com_configbox_language_overrides.md)). Styles: `.cb-locator-map-consent` and its
children in `partner-locator.css`, with the locator's `--cb-locator-*` tokens.

## 4. Platforms

The module, the gates and the setting are the same on every platform. Only the banner side
differs - which consent tool the website uses and where its snippet goes.

**Laravel and Symfony.** The page around the storefront is your application's own layout: put the snippet
there, after the consent tool's own script.

**WordPress.** Put the snippet in after the banner plugin's own script: in a small plugin of your own (a file in
`wp-content/mu-plugins/` will do) with `wp_add_inline_script()` on the banner's script handle, or with
`wp_print_footer_scripts`, or with the banner plugin's own field for scripts, where it has one. Not in the theme's
`functions.php` of a theme you update. For **CookieYes**, whose event is `cookieyes_consent_update`:

```js
document.addEventListener('cookieyes_consent_update', (event) => {
	const accepted = event.detail?.accepted ?? [];
	window.dispatchEvent(new CustomEvent('cbx:consent', { detail: {
		statistics: accepted.includes('analytics'),
		marketing: accepted.includes('advertisement'),
		external_media: accepted.includes('advertisement')
	}}));
});
```

Complianz: the example in §1. Check in the banner's documentation whether its event also fires on a page load for
a visitor who decided earlier; if not, read its stored decision on load as well and dispatch `cbx:consent` once.

**Magento's Cookie Restriction Mode** (Stores > Configuration > General > Web > Default Cookie Settings) is
connected already: with it on, a visitor who presses **Allow Cookies** in Magento's notice - now or on an earlier
visit - grants `statistics`, `marketing` and `external_media` (Magento's notice asks once, for everything). The
bridge is the module's `Rovexo_Cbx/js/cookie-consent`, loaded by the block `rovexo-cbx-cookie-consent` in
`before.body.end` only while the mode is on; it reads Magento's `user_allowed_save_cookie` in the browser, so pages
from the full page cache are right for every visitor. A store with a consent tool of its own (Cookiebot, Klaro, ...)
leaves the mode off and connects that tool as above; to drop the bridge, remove the block in the theme's
`default.xml` (`<referenceBlock name="rovexo-cbx-cookie-consent" remove="true"/>`).
