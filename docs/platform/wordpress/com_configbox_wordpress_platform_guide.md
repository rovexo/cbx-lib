# CBX on WordPress — Platform Guide

> **Audience:** integrators and developers running CBX on WordPress · **Scope:** how the
> WordPress edition is wired — the adapter plugin, routing/URLs, the `/cbx-api/` endpoint,
> identity bridging, host CSS, WP-CLI, and migrations · **Last reviewed:** 2026-07-25
>
> **Store admins:** the task-oriented manual is the [Admin Guide](../../admin-guide/README.md) —
> its [CBX on WordPress](../../admin-guide/getting-started/platform/cbx-on-wordpress.md)
> article covers logging in, the menu, and the shortcode in plain language. This document is the
> technical counterpart.

**TL;DR** — Unlike on Magento 2, CBX on WordPress is the **full application**: it brings
its own product lists, cart, checkout, orders and customer area. WordPress contributes hosting,
identity and the admin shell; a **thin adapter plugin** (`configbox.php` and friends, in the
plugin root) bridges WP's hooks to the shared, platform-agnostic app in
`wp-content/plugins/configbox/app/` (the component submodule). Storefront URLs are backed by
**hidden custom post types** that CBX maintains itself; XHR calls use the pretty
**`/cbx-api/<controller>/<task>`** endpoint; `wp configbox …` mirrors the Joomla console
commands.

---

## 1. The two layers

| Layer | Files | Lives in |
|---|---|---|
| **WordPress adapter** | `configbox.php` (hooks, routing, CPTs, shortcode, admin menu), `cli.php` (WP-CLI wrapper), `templates/general.php` (loader template), `uninstall.php` | The plugin root — host-repo code, packaged with every WordPress release |
| **CBX app** | `app/…` — the shared component (identical code on Joomla/Magento 2) | The component submodule |

The app's own WordPress-specific bindings sit *inside* the component, behind the platform
abstraction: `app/external/kenedo/platforms/wordpress/` (the `KenedoPlatformWordpress` class),
`app/helpers/wordpress.php` (`ConfigboxWordpressHelper` — the WP-post sync), and
`app/observers/Wordpress.php`. Platform-specific behavior belongs there, not inline in shared
code.

## 2. Boot

- `configbox_init_kenedo()` (adapter) runs on WordPress's `init` hook and calls
  `initKenedo('com_configbox')`. Kenedo auto-detects the `wordpress` platform.
- Everything is gated by `shouldInitCb()`, which skips CBX entirely for requests that
  never need it (WP cron, heartbeat, Elementor AJAX, background queues). Respect the gate when
  adding hooks.
- A request "is a CBX request" when it carries `option=com_configbox` — the whole adapter
  pipeline keys off that request param, exactly like Joomla's component routing.

## 3. Storefront routing and URLs

WordPress has no component/frontname router, so the adapter builds one out of stock WP parts:

- **Hidden custom post types** back the SEF URLs: `cb_product_list`, `cb_product`, `cb_page`
  (configurator pages) and `cb_internal` (cart, account). CBX maintains these rows
  itself: `app/observers/Wordpress.php` reacts to admin saves/copies and calls
  `ConfigboxWordpressHelper::makePageFor…()` to insert/update the matching post per language.
  Never edit these posts by hand — they are regenerated from CBX data.
- `getRoute()` (`platforms/wordpress/general.php`) turns internal
  `index.php?option=com_configbox&view=…` URLs into the post permalinks, and translates the
  Kenedo params to WP conventions for everything else: `view`/`controller` → `page`,
  `controller.task` → `action`. In the admin area it targets `admin.php`, or `admin-ajax.php`
  for view-only/raw output.
- The CPT slug (`/cb_product/…`) is stripped from permalinks (`cb_remove_slug`), and
  `cb_parse_request` widens the main query's post-type search so the slugless URLs resolve.
- The permalink structure is the administrator's choice. Only "Plain" becomes "Post name", because slugless addresses
  need permalinks. Where WordPress reads a single word as something else than a post's name (a page with "Day and name",
  a category with `/%category%/%postname%/`), `configbox_resolve_address_word()` (filter `request`) finds the ConfigBox
  post; a page or category of the website with that word keeps it. A fixed part of the structure (`/blog/%postname%/`)
  is not put in front of ConfigBox's addresses.
- Block themes show ConfigBox's posts with their template for pages instead of the one for journal articles
  (`configbox_page_template_hierarchy()`), so no author, comments or further articles appear. A template of the store's
  own (`single-cb_product_list`, `single-cb_product`, `single-cb_page`, `single-cb_internal`) comes first, and the filter
  `configbox_use_page_template` (`bool $use, string $postType`) switches it off.
- On CBX requests the adapter suppresses WP's 404 handling (`pre_handle_404`), clears the
  404 query-var that `parse_request` sets for unresolvable paths, and vetoes canonical
  redirects — the request must reach CBX untouched.
- Rendering goes through a **loader template**: `template_include` swaps in
  `templates/general.php`, which runs `configbox_execute_controller_task()` — the WP
  equivalent of Joomla's component dispatch (controller/task resolution, output buffering,
  observer-filtered output).

### Names, IDs and old addresses of the hidden posts

- **The ID stays.** A save updates the record's posts (`ConfigboxWordpressHelper::replacePosts()`), so menu entries and
  SEO plugins that refer to a post ID keep working. Post meta you add stays too.
- **One word per language.** The same URL segment in two languages gives `/en/desk/` and `/de/desk/`, without a `-2`,
  with CBX Languages and with WPML.
- **Old addresses.** After a product's or a list's URL segment changed, its old addresses redirect (301) to the new one, in the same
  language. CBX remembers every old word, for the days in Settings › Old Alias Lifetime.
- **Product lists** have a **SEF Segment** per language; it is the post's name. The update to 4.0 takes over the names the posts
  have, so no list's address changes. WordPress cleans the word (`sanitize_title()`).
- **Words other posts use.** `KenedoPlatformWordpress::isAddressWordTaken()` is asked before a product or list gets a new word.
  Taken is a word that a published top-level page has, or a post when the permalinks are `/%postname%/` (in any language: a
  page's language belongs to the plugin that translates the site), and a word another product's or list's post has in that
  language. A taken word gets a number behind it (`about-2`). The filter `configbox_address_word_taken` (`$taken`, `$word`,
  `$languageTag`, `$recordType` `list`|`product`, `$recordId`) lets a site name more of its addresses, for example those of a
  custom post type at the top level.

### The checkout's steps

The steps between the cart and the order ([Addresses of the checkout's steps](../../customization/storefront/step-addresses.md))
have the same words as on Joomla, without `.html`, built by `getRoute()` from `ConfigboxStepAddresses::getUrlSegments()` and
read back on `init` by the plugin's `configbox_step_addresses_inject_params()` (its existence tells `getRoute()` it can):

| Step | English | German |
|---|---|---|
| Request a quote | `/en/cart/quote` | `/de/warenkorb/angebot` |
| "Who is this for?" before the checkout | `/en/cart/checkout` | `/de/warenkorb/kasse` |
| The former choice of the two, leads to the cart or the only way open | `/en/cart/checkout-or-quote` | `/de/warenkorb/kasse-oder-angebot` |
| Checkout, a quote's checkout | `/en/checkout`, `/en/checkout/quote/7` | `/de/kasse`, `/de/kasse/angebot/7` |
| A new address on the way, payment | `/en/checkout/addresses`, `/en/checkout/payment/9` | `/de/kasse/adressen`, `/de/kasse/zahlung/9` |
| Save the cart, classic quote request and its thank-you page | `/en/cart/save`, `/en/cart/request-quote`, `/en/cart/quote-requested/9` | `/de/warenkorb/speichern`, … |

- **The first word.** The cart's steps hang off the cart page's own address (its hidden `cb_internal` post, whose name is
  the cart's address word, Settings › `url_segment_cart` per language: `cart` and `warenkorb` on the demo site); the others stand on the checkout word below home. WordPress
  has no menu item that would give them another one.
- **A page of the site wins.** A published page at the checkout word (WooCommerce's `/checkout`, for one) keeps its
  address: `KenedoPlatformWordpress::isStepWordTakenByPage()` is asked when the link is written and when the address is
  read, and the steps that stand on the word then keep their plain `?option=com_configbox&view=…` links. The filter
  `configbox_step_word_taken` (`$taken`, `$word`) lets a site name more.
- **Title.** WordPress has no breadcrumb; where a step's view sets no title, the entry it adds to the breadcrumb
  (`addToHostBreadcrumb()`) becomes the page title (the save-cart page: "Save Cart").
- Old query-string addresses still open the step (no redirect on WordPress); task links, the payment provider's return,
  cancel and webhook addresses stay as they are. The language switcher and `hreflang` lead to the same step.

### The `/cbx-api/` endpoint

> **The `cb-api` → `cbx-api` rename is complete on WordPress** (adapter side landed 2026-08-27).
> `/cb-api/…` is gone with no alias and no redirect — it 404s, exactly as on Joomla.
>
> **`configbox_cb_api_inject_params()` keeps its old name on purpose.** Its existence *is* the
> feature detection: `getEndpointUrl()` in `platforms/wordpress/general.php` tests
> `function_exists('configbox_cb_api_inject_params')` before emitting a pretty URL. The rename moved
> the URL segment and deliberately left that literal alone, so the adapter matches it. Renaming the
> function without changing the `function_exists()` call would fail detection and silently drop every
> frontend XHR back to the query-string URL — which is the designed fallback, not a failure, and is
> why a mismatched adapter/component pair degrades instead of breaking.

Frontend XHR/API calls use `/cbx-api/<controller>/<task>` — the same shape as Joomla's
`/cbx-api` frontname route (see the [Joomla SEF doc](../joomla/com_configbox_sef_urls.md)).
There is **no rewrite rule**: `configbox_cb_api_inject_params()` (top of `configbox.php`) runs
before anything else, recognizes the path, and injects the classic request params
(`option`, `controller`, `task`, `page`, `action`, `output_mode=view_only`) into the
superglobals — from there on the request is indistinguishable from a query-string URL. The
app side (`getEndpointUrl()`) only emits `/cbx-api/` URLs when that adapter function exists
(feature detection), so an older adapter falls back to query-string endpoints. Admin XHRs
always keep going through `admin-ajax.php` for the admin context.

#### The four surfaces the adapter routes

The surfaces are **siblings**, each versioned on its own terms — the adapter mirrors the Joomla
system plugin branch for branch, and each needs its own pattern because they do not share a shape:

| path | routes to | why it needs its own branch |
|---|---|---|
| `/cbx-api/v1[/<path…>]` | `apiv1` / `dispatch`, remainder in `cb_api_path` | a **resource** path of any depth that may carry dots (`openapi.json`, `schemas/read/product.json`) — its segments name an entity and a record, not a controller and a task |
| `/cbx-api/mcp` | `apiv1` / `mcp` | a **single** segment, so the generic two-segment form below cannot match it |
| `/cbx-api/oauth/<task>` | `oauth` / `<task>` | already fits the generic `<controller>/<task>` form — no special branch |
| `/cbx-api/<controller>/<task>` | that controller and task | the original XHR endpoint |

`cb_api_path` keeps its name for the same reason the function does: it is a request **parameter**,
owned app-side by `ConfigboxApiv1Controller::PATH_VAR`, not a URL segment. Send a name the
controller does not read and `getPath()` returns empty, so every v1 call quietly answers the store
index with a **200** — a wrong answer rather than a failure.

MCP is a sibling of the entity API rather than a child of it: `/cbx-api/v1/mcp` answers **404**
(`Unknown entity "mcp"`), because MCP has its own task on the shared controller. It carries no URL
version because this exact URL is the OAuth protected-resource identifier every issued token records
as its `audience`.

#### The OAuth discovery documents need a web-server exemption

RFC 8414 and RFC 9728 pin the metadata to fixed paths at the **site root**, not under `/cbx-api/`:

| path | routes to |
|---|---|
| `/.well-known/oauth-authorization-server` | `oauth` / `asMetadata` |
| `/.well-known/oauth-protected-resource/cbx-api/mcp` | `oauth` / `prMetadata` |
| `/.well-known/oauth-protected-resource/cbx-api/backoffice/mcp` (from CBX 4.1.0) | `oauth` / `backOfficePrMetadata` |

An OAuth client fetches these **before** it holds any token, so they are pre-auth by design. The
catch on WordPress is not the adapter but the web server: the stock nginx recipe denies everything
matching `/\.`, which 403s these paths before PHP is reached. The dev site's nginx therefore carries
an explicit `location ^~ /.well-known/` exemption (`^~` outranks a regex location whatever the
order), and **any production WordPress host serving the storefront OAuth flow needs the same** —
otherwise discovery 403s and no agent can authorize, while everything else looks healthy.

The token commands (`wp configbox token-*`) and the `api-export` artifacts refer to endpoints that
actually answer on WordPress.

## 4. Embedding via shortcode

`[configbox view=… id=…]` renders a CBX view inside any ordinary WP page:
`productlist` (legacy alias `productlisting`), `product`, `configuratorpage`, `cart`,
`checkout`, `user`. The shortcode boots Kenedo and returns the view HTML in place.

## 5. Identity bridging

- WP is the identity provider. The `wp_login` hook maps the WP user to the CBX user
  (`ConfigboxUserHelper`) and **moves a guest cart onto the logged-in user**; `wp_logout` logs
  the CB user out and resets the cart. Don't bypass these hooks.
- CBX user rows are created **lazily** (on first need), not at WP login.
- The CB "username" is the **billing e-mail**, which may differ from the WP login name —
  `KenedoPlatformWordpress::authenticate()` and `login()` therefore resolve the WP user by
  login name first, then by e-mail.
- **WordPress's admin bar** stays away from customers and sales partners in the storefront: from everybody who has a
  CBX user and may do nothing on the website but read. Whoever may do more keeps it, and so does a site that decides
  about the bar itself (`show_admin_bar()`, the filter `show_admin_bar`). The filter `configbox_hide_admin_bar`
  (`bool $hide, WP_User $user`) decides otherwise: `add_filter('configbox_hide_admin_bar', '__return_false')` gives it
  back to all.
- **Personal data:** WordPress's **Tools > Export / Erase Personal Data** include ConfigBox's data (exporter and eraser
  "ConfigBox", `privacy.php` of the plugin), and deleting an account deletes its customer record (`deleted_user`) -
  see [`customization/com_configbox_privacy_tools.md`](../../customization/com_configbox_privacy_tools.md).
- **Visitor addresses behind a proxy:** ConfigBox takes the visitor's address from `REMOTE_ADDR` and reads
  `X-Forwarded-For` only from the proxies in the setting *Trusted proxies*. A site behind a load balancer, a CDN or a
  reverse proxy that WordPress does not see through lists that proxy there; otherwise every visitor has the proxy's
  address. (DDEV's router is such a proxy on the dev sites, where it does not matter.)
- **A site with more than one name:** the licence belongs to one address, the site's (`getInstallationUrl()`, by
  default `get_site_url()`). A site whose address follows the request - a second name in front of a proxy, a domain per
  language - names its one address with the filter `configbox_installation_url` (`string $url`), so a visit on another
  name does not move the licence there.

## 6. The admin area

The CBX backend runs inside wp-admin: `add_menu_page()` registers the **CBX** menu
(capability `edit_pages`), and every CB admin screen is dispatched through
`configbox_execute_controller_task()`. Admin XHRs are registered as `wp_ajax_<page>.<task>`
actions; for `output_mode=view_only` responses the adapter ends the request itself so
admin-ajax's trailing `0` never reaches the client.

What the CBX menu holds is the same as on Joomla — nothing is hidden on WordPress. That includes
the **Commerce** group (shown while Commerce is switched on) with **Payments** in it, and the
**Payment Methods**, **Shipping** and **Countries** lists, which are folded groups of the
**Settings** screen rather than menu entries. The menu is defined once for every host in
`ConfigboxAdminMenuHelper`; see [the back-office menu](../../customization/com_configbox_admin_menu.md).

## 7. Host CSS adaptation

WordPress themes — block themes especially — bleed into ConfigBox's markup, so the app ships
per-host correction stylesheets and serves them itself:
`KenedoPlatformWordpress::getHostStyleSheetUrls()` returns `hosts/wordpress-admin.css` in
wp-admin and `hosts/wordpress-site.css` on the site, and `KenedoView` emits them with every
ConfigBox view. The adapter plugin enqueues **nothing** — its old `assets/css/adapter.css` was
folded into `hosts/wordpress-site.css` so all host adaptation lives in one platform-driven
mechanism. Put new WordPress-only CSS corrections there, not in the plugin.
Full reference: [`technical/com_configbox_host_stylesheets.md`](../../technical/com_configbox_host_stylesheets.md).

## 8. WP-CLI

`wp configbox …` mirrors the Joomla console commands one-for-one (thin wrapper `cli.php` →
shared `ConfigboxCliHelper`): `cache-clear`, `charset` (`--status`), `migrate` (`--status`,
`--clear-failed-flag`), `migrate-unblock`, `run-task`, `config-get/set/list`,
`sysvar-get/set/list` — plus `custom`, the dispatcher for **site-specific commands from the
customization layer** (`wp-content/plugins/configbox-customization/cli/commands.php` — the layer's
WordPress location; run `wp configbox custom` bare to list them — see
[`customization/com_configbox_custom_cli_commands.md`](../../customization/com_configbox_custom_cli_commands.md)).
Host gotchas:

- The acting-user selector is **`--cb-user`** (WP-CLI reserves the global `--user` flag).
- The `migrate*` and `charset` commands define `CB_SUPPRESS_AUTO_UPDATES` at plugin load so
  booting Kenedo does not auto-apply the very migrations they are meant to report on/control —
  and so that a read-only `--status` call stays read-only.
- `wp cache flush` also purges the CBX caches (cache-generation stamp bump), matching
  `bin/magento cache:flush` behavior on Magento 2.

Full reference: [`technical/com_configbox_cli_commands.md`](../../technical/com_configbox_cli_commands.md).

## 9. Migrations on WordPress

Update scripts (`app/helpers/updates/`) auto-apply on **every request that boots Kenedo —
including every `wp` CLI invocation** (except the suppressed `migrate*`/`charset`/`cache flush` commands
above). Logs land under the uploads dir:
`wp-content/uploads/cb-logs/configbox/configbox_upgrade_errors.log` (not `docroot/logs/` as on
Joomla). **WP-post-backed data changes are different**: renaming/creating the hidden CPT rows
is done in the adapter as an `init`-hook function guarded by a `get_option()` flag (see
`configbox_migrate_product_list_posts()` for the pattern), not as an update script. Full
reference: [`technical/com_configbox_migrations.md`](../../technical/com_configbox_migrations.md).

## 10. Multilingual

CBX's own content strings live in its EAV `configbox_strings` store — WP `.po`/`.mo` files are not
involved. **WordPress itself has one language**, so a site is multilingual only with a language plugin.
CBX names none; its platform layer asks two filters:

| Filter | Answer |
|---|---|
| `configbox_site_languages` | a list, default language first, of `locale` (`de_DE`), `tag` (`de-DE`), `label`, `urlCode` (`de`). Empty (nobody answers): the one language of `get_locale()`, as ever. |
| `configbox_home_url` (`$url`, `$languageTag`) | the website's address in that language (`https://example.com/de`). Every link `getRoute()` builds itself stands on it, so a link made with `lang=de-DE` in an English request is a German address. |

What follows from more than one site language:

- `getLanguages()` lists them, keyed by tag; `getLanguageTag()` is the tag of the current locale.
- `ConfigboxWordpressHelper` keeps **one hidden post per language** that is active in CBX *and* on the
  site. A title or URL segment missing in a language falls back to the default language's. (In the views
  an untranslated text falls back too, on every platform - `KenedoLanguageHelper::getFallbackLanguageTag()`.) The post's `language_tag` goes in with
  `wp_insert_post()` (`meta_input`), so the language plugin can let two languages use the same post name.
- CBX's active languages (`#__configbox_active_languages`) have no form field on WordPress; the language
  plugin writes them and then runs `ConfigboxWordpressHelper::renewPages()` **in a later request** (the
  active languages are memoised per request).

Two answer them; whichever is active, CBX follows by itself:

- The add-on **CBX Languages** (`plugins/cbx-languages` in the cbx-wordpress repo), which does all of the
  above itself and pauses next to WPML, Polylang, TranslatePress or Weglot.
- **WPML**, through the adapter's `wpml.php` (always loaded, inert unless `ICL_SITEPRESS_VERSION` is defined
  and `wpml_loaded` has fired). It uses WPML's documented hooks only:

| WPML hook | Used for |
|---|---|
| `wpml_active_languages`, `wpml_default_language` | the answer to `configbox_site_languages` (`default_locale` → `locale`/`tag`, `native_name` → `label`, code → `urlCode`); a two-letter locale gets the usual region |
| `wpml_permalink` (`$url`, `$code` — never with `$full_resolution`, which leaves an untranslated address as it is in WPML 4.x) | the answer to `configbox_home_url`; each language's address of a CBX post |
| `icl_ls_languages` | WPML's switcher on CBX pages: each language's own post, or the same view routed with `lang=` for pages without a post. `wpml_active_languages` runs this filter itself — guard against recursion |

And beyond the hooks: when WPML's language set changes (stored hash `configbox_wpml_languages`) or a
language has no CBX post at all, an administrator's request (`admin_init`) writes the active languages
and runs `renewPages()`; a CBX post requested under the other language's prefix 301s to its own;
hreflang (WPML prints none for types it does not translate — `WPML_SEO_HeadLangs::must_render()`) and the
canonical address of CBX posts are printed by `wpml.php`; when WPML goes and nobody else answers
`configbox_site_languages`, the posts of the other languages are deleted. `wpml-config.xml` next to
`configbox.php` declares the `cb_*` types `translate="0"`.

Two things it relies on are WPML behaviour rather than documented contract: WPML serves an untranslated
post type under every language prefix, and prints no hreflang for it. Tried with WPML 4.6.3 and 5.4.2,
directory addresses only. Spec: `tests/e2e/specs/wpml.frontend.spec.ts` in cbx-wordpress (skipped where
the commercial plugin is not installed).

`getStorefrontMenuLanguages()` also knows Polylang's per-language classic menus.

## 11. Requirements & lifecycle

Activation checks (and deactivates on failure): PHP 8.1–8.5, WordPress 5.0–7.99
(both limits are enforced),
the ionCube loader (15.5+ on PHP 8.5, 15+ on 8.4, 14+ on 8.3, 13+ below), and the usual PHP extensions
(gd, mbstring, mysqli, xml, zip, openssl, …). Uninstall (delete via the Plugins screen) runs
`uninstall.php`, which drops all `configbox_*`/`cbcheckout_*` tables (removing referencing
foreign-key constraints first); the hidden CPT rows are not cleaned up.
