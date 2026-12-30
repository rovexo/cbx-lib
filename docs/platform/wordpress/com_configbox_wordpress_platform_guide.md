# CBX on WordPress — Platform Guide

> **Audience:** integrators and developers running CBX on WordPress · **Scope:** how the
> WordPress edition is wired — the adapter plugin, routing/URLs, the `/cbx-api/` endpoint,
> identity bridging, host CSS, WP-CLI, recurring jobs, updates and repair · **Version:** CBX 4.2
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
**`/cbx-api/<controller>/<task>`** endpoint; `wp configbox …` runs the same commands as Joomla's
console.

---

## 1. The two layers

| Layer | Files | Lives in |
|---|---|---|
| **WordPress adapter** | `configbox.php` (hooks, routing, post types, shortcode, admin menu, sign-in, recurring jobs), `src/Host/` (the platform layer, namespace `Rovexo\CbxWordpress`), `cli.php` (`search-index`, `wp cache flush`), `search.php`, `wpml.php`, `privacy.php`, `languages-addon.php`, `templates/general.php` (loader template), `uninstall.php` | The plugin root — host-repo code, packaged with every WordPress release |
| **CBX app** | `app/…` — the shared component (identical code on every platform) | The component submodule |

**The platform layer is the adapter's `src/Host/`.** `WordPressHost::getServices()` names, for each contract
of the component (`Rovexo\CbxCore\Framework\Platform\…`), the WordPress class that answers it:
`WordPressUrls` (addresses), `WordPressLanguages`, `WordPressDocument` (head, style sheets), `WordPressHostUsers` and
`WordPressBackOfficeUsers` (accounts, sign-in), `WordPressStaffRights`, `WordPressStorefrontMenu`, `WordPressSearchIndex`,
`WordPressRecordPages`, `WordPressMailer`, `WordPressPaths` and more. `wp configbox platform-check` runs the
component's contract checks against these classes. In the component,
`app/external/kenedo/platforms/wordpress/` (`KenedoPlatformWordpress`) keeps what no service covers yet (database,
redirects, events, a few user helpers) and `staffrights.php`; `app/helpers/wordpress.php` (`ConfigboxWordpressHelper`,
the posts of section 3) and `app/observers/Wordpress.php` keep the hidden posts in step. WordPress-specific behaviour
belongs in these places, not inline in shared code.

## 2. Boot

- `configbox_init_kenedo()` (adapter) runs on WordPress's `init` hook. It registers the hidden post types
  (section 3) if they are not there yet, then starts CBX with `Cbx::boot(new WordPressHost())`, then sets
  whether WordPress's sign-in is guarded (section 5). It is safe from any hook and any number of times;
  `WordPressHost::start()` refuses a WordPress older than `WordPressRequirements::WORDPRESS` (6.5).
- The storefront and admin hooks are gated by `shouldInitCb()`, which skips CBX for requests that never
  need it (WP-Cron's own requests, heartbeat, Elementor AJAX, background queues). Respect the gate when
  adding hooks. Outside it on purpose: the recurring jobs' tick (section 9), the sign-in guard (section 5),
  the permalink guard and the `/cbx-api/` reader.
- A request "is a CBX request" when it carries `option=com_configbox` — the whole adapter
  pipeline keys off that request param, exactly like Joomla's component routing.

## 3. Storefront routing and URLs

WordPress has no component/frontname router, so the adapter builds one out of stock WP parts:

- **Hidden custom post types** back the SEF URLs: `cb_product_list`, `cb_product`, `cb_page`
  (configurator pages) and `cb_internal` (cart, account). CBX maintains these rows
  itself: `app/observers/Wordpress.php` reacts to admin saves/copies and calls
  `ConfigboxWordpressHelper::makePageFor…()` to insert/update the matching post per language.
  Never edit these posts by hand — they are regenerated from CBX data.
  The plugin registers the types when CBX starts, before anything of CBX runs, also in WP-Cron's
  requests: a filter on them (`register_post_type_args`) belongs in a plugin or a theme, not in
  the customization folder, which CBX loads only after that.
- `WordPressUrls::getRoute()` turns internal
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
- **Product lists** have a **SEF Segment** per language; it is the post's name. WordPress cleans the word (`sanitize_title()`).
- The old address is read by `configbox_redirect_old_address()` on `template_redirect`, from `#__cbx_oldlabels`.
- **Words other posts use.** `WordPressUrls::isAddressWordTaken()` is asked before a product or list gets a new word.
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
  address: `StorefrontAddresses::isStepWordTakenByPage()` is asked when the link is written and when the address is
  read, and the steps that stand on the word then keep their plain `?option=com_configbox&view=…` links. The filter
  `configbox_step_word_taken` (`$taken`, `$word`) lets a site name more.
- **Title.** WordPress has no breadcrumb; where a step's view sets no title, the entry it adds to the breadcrumb
  (`addToHostBreadcrumb()`) becomes the page title (the save-cart page: "Save Cart").
- Old query-string addresses still open the step (no redirect on WordPress); task links, the payment provider's return,
  cancel and webhook addresses stay as they are. The language switcher and `hreflang` lead to the same step.

### The `/cbx-api/` endpoint

> **`configbox_cb_api_inject_params()` has its name on purpose.** Its existence *is* the feature
> detection: `WordPressUrls::routesEndpointAddresses()` tests `function_exists('configbox_cb_api_inject_params')`
> before `getEndpointUrl()` emits a pretty URL. Renaming the function would silently drop every frontend XHR
> back to the query-string URL — the designed fallback, so a mismatched adapter and component degrade
> instead of breaking. `/cb-api/…` answers 404.

Frontend XHR/API calls use `/cbx-api/<controller>/<task>` — the same shape as Joomla's
`/cbx-api` frontname route (see the [Joomla SEF doc](../joomla/com_configbox_sef_urls.md)).
There is **no rewrite rule**: `configbox_cb_api_inject_params()` (top of `configbox.php`) runs
before anything else. It strips the site's folder and a language prefix (`/de/cbx-api/…`) from the path and
hands the rest to the component's `Rovexo\CbxCore\Framework\Http\EndpointAddresses`, which says what each
address means; the resulting request params (`option`, `controller`, `task`, `page`, `action`,
`output_mode=view_only`, `format=raw` where needed) go into the superglobals — from there on the request is
indistinguishable from a query-string URL. Admin XHRs always go through `admin-ajax.php` for the admin context.

#### The four surfaces the adapter routes

The surfaces are **siblings**, each versioned on its own terms; `EndpointAddresses` reads them the same
way on every platform:

| path | routes to | why it needs its own branch |
|---|---|---|
| `/cbx-api/v1[/<path…>]` | `apiv1` / `dispatch`, remainder in `cb_api_path` | a **resource** path of any depth that may carry dots (`openapi.json`, `schemas/read/product.json`) — its segments name an entity and a record, not a controller and a task |
| `/cbx-api/mcp` | `apiv1` / `mcp` | a **single** segment, so the generic two-segment form below cannot match it |
| `/cbx-api/acp/…`, `/cbx-api/ucp/…` | `agentcommerce`, whole path in `cb_api_path` | the agent commerce protocols, paths of their own shape |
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

#### The discovery documents need a web-server exemption

Some documents sit at fixed paths at the **site root**, not under `/cbx-api/` (RFC 8414 and RFC 9728 for OAuth;
the agent protocols' own): `/.well-known/oauth-authorization-server` (also with `/cbx-api/mcp` and
`/cbx-api/backoffice/mcp` behind it), `/.well-known/oauth-protected-resource/cbx-api/mcp` and
`…/cbx-api/backoffice/mcp`, `/.well-known/mcp.json`, `/.well-known/ucp`, `/.well-known/acp.json`, and `/llms.txt`.
`EndpointAddresses` lists them all.

A client fetches these **before** it holds any token, so they are pre-auth by design. The
catch on WordPress is not the adapter but the web server: the stock nginx recipe denies everything
matching `/\.`, which 403s these paths before PHP is reached. The dev site's nginx therefore carries
an explicit `location ^~ /.well-known/` exemption (`^~` outranks a regex location whatever the
order), and **any production WordPress host serving the storefront OAuth flow needs the same** —
otherwise discovery 403s and no agent can authorize, while everything else looks healthy.

The keys of the API are made with `wp cbx key create|list|revoke|permissions|server`; `wp configbox api-export`
describes the endpoints as they answer on this site.

## 4. Embedding via shortcode

`[configbox view=… id=…]` renders a CBX view inside any ordinary WP page:
`productlist` (also `productlisting`), `product`, `configuratorpage`, `cart`,
`checkout`, `user`, `blockcurrencies`. The shortcode boots Kenedo and returns the view HTML in place.

## 5. Identity bridging

- WP is the identity provider. The `wp_login` hook maps the WP user to the CBX user
  (`ConfigboxUserHelper`) and **moves a guest cart onto the logged-in user**; `wp_logout` logs
  the CB user out and resets the cart. Don't bypass these hooks.
- CBX user rows are created **lazily** (on first need), not at WP login.
- The CB "username" is the **billing e-mail**, which may differ from the WP login name —
  `WordPressHostUsers::authenticate()` and `login()` therefore resolve the WP user by
  login name first, then by e-mail. `configbox_sync_platform_user()` on `init` keeps the CBX session in step with
  WordPress's on every request.
- **The sign-in page.** Where the store uses CBX's own sign-in page (`ConfigboxLoginHelper::usesOwnLoginPage()`,
  setting "Sign-in page"), the filters `login_url` and `register_url`, `login_init` and `login_redirect` send customers
  there instead of `wp-login.php`; staff keep WordPress's own form.
- **The second sign-in step.** An account with a CBX second step (authenticator app, backup codes, passkeys) is refused
  after a right password on `wp-login.php` by `configbox_guard_second_sign_in_step()` on `authenticate` (priority 50),
  and over the REST API by `configbox_guard_application_password()` on `wp_authenticate_application_password_errors`.
  Both are outside the `shouldInitCb()` gate. CBX offers the second step only while the guard is installed
  (`WordPressAccountSecurity::$signInGuardInstalled`, set from `has_filter('authenticate', …)`): a site that removes the
  filter switches the second step off rather than offering one `wp-login.php` would skip.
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
(capability `cbx_open`), and every CB admin screen is dispatched through
`configbox_execute_controller_task()`. The CBX menu, product tree included, moves into wp-admin's own sidebar
under "CBX" (`configbox_admin_menu_in_host_sidebar()`, `configbox_admin_parent_file()`); folded, it returns to its
column.

**Who may open what.** WordPress's roles carry CBX's permissions as capabilities: `cbx_open` lets into the back office,
`cbx_<permission>` stands for each permission, and the filter `user_has_cap` answers them from the component's staff
rights (`app/external/kenedo/platforms/wordpress/staffrights.php`, `WordPressStaffRights`). `manage_options` holds
every permission. The plugin makes the role `cbx_regional_manager` (capability `configbox_regional_manager`, the
platform's `regional_manager`); further roles of CBX are made in the setup assistant. A screen a person may not open
is refused before wp-admin writes its page (`configbox_refuse_closed_screen()` on `admin_init`). Admin XHRs are registered as `wp_ajax_<page>.<task>`
actions; for `output_mode=view_only` responses the adapter ends the request itself so
admin-ajax's trailing `0` never reaches the client.

What the CBX menu holds is the same as on Joomla — nothing is hidden on WordPress. That includes
the **Commerce** group (shown while Commerce is switched on) with **Payments** in it, and the
**Payment Methods**, **Shipping** and **Countries** lists, which are folded groups of the
**Settings** screen rather than menu entries. The menu is defined once for every host in
`Store\BackOffice\Menu\MenuSections`; see [the back-office menu](../../customization/com_configbox_admin_menu.md).

## 7. Host CSS adaptation

WordPress themes — block themes especially — bleed into ConfigBox's markup, so the app ships
per-host correction stylesheets and serves them itself:
`WordPressDocument::getHostStyleSheetUrls()` returns `hosts/wordpress-admin.css`,
`hosts/wordpress-admin-native.css` and `hosts/wordpress-admin-sidebar.css` in wp-admin and `hosts/wordpress-site.css`
on the site, and `KenedoView` emits them with every ConfigBox view. The adapter plugin enqueues **nothing**: put
WordPress-only CSS corrections in those files, not in the plugin.
Full reference: [`technical/com_configbox_host_stylesheets.md`](../../technical/com_configbox_host_stylesheets.md).

## 8. WP-CLI

The commands are the component's (`Rovexo\CbxCore\Framework\Console\CommandList`), the same as Joomla's
console; `configbox_register_cli_commands()` registers them through `WpCliCommands`. A command `configbox:<name>`
is `wp configbox <name>` with dashes (`wp configbox migrate --status`, `wp configbox cache-clear`), the others keep
their words (`wp cbx key create`, `wp cbx signin reset`). `wp help configbox` lists them, `--help` describes each
with its exit codes. `cli.php` adds what only WordPress has: `wp configbox search-index` (section 10) and the hook
that makes `wp cache flush` purge the CBX caches too, as `bin/magento cache:flush` does on Magento 2.

**A store's own commands** live in the customization folder, `wp-content/plugins/configbox-customization/cli/commands.php`:
`wp configbox custom status` lists them, `wp configbox custom <name>` runs one (see
[`customization/com_configbox_custom_cli_commands.md`](../../customization/com_configbox_custom_cli_commands.md)).

Host rules:

- WP-CLI options cannot repeat, so an option with several values takes a comma-separated list (`--permission=a,b`).
- An option WP-CLI keeps for itself gets the prefix `cb-`: the acting user is **`--cb-user`**, not `--user`.
  `--json` is read as `--format=json`; every command takes `--yes`.
- A command that must not apply waiting updates (`migrate`, `migrate-unblock`, `charset`, `platform-check`,
  `generate-types`, `webhooks-deliver`, `materials-sync` and others; each says so in its description) makes the plugin
  define `CB_SUPPRESS_AUTO_UPDATES` before `init` starts CBX, so a `--status` call stays read-only.

Full reference: [`technical/com_configbox_cli_commands.md`](../../technical/com_configbox_cli_commands.md).

## 9. Recurring jobs

One WP-Cron event, `configbox_scheduled_jobs_tick`, runs every minute (schedule `configbox_every_minute`) and calls
`ConfigboxScheduledJobsHelper::runDue('wp-cron')`, which runs the jobs that are due (webhooks every minute, the
conversation review hourly, …). It is registered outside the `shouldInitCb()` gate, because that gate skips WP-Cron's
own requests. The tick applies no updates (`CB_SUPPRESS_AUTO_UPDATES`); the post types are registered before it starts
CBX, so links a job writes are the pages' own addresses. WP-Cron runs when the site gets visits. A site with
`DISABLE_WP_CRON` calls `wp-cron.php` from the system cron; a site that runs the jobs from the system cron with WP-CLI
instead returns false from the filter `configbox_use_wp_cron`. Deactivating the plugin removes the event. A store adds a
job of its own in its customization folder (`CbxCustom\Store\ScheduledJobs\…`, see
`app/src/Store/ScheduledJobs/ScheduledJobs.php`).

## 10. Site search

`search.php` puts each product's search document on its hidden `cb_product` posts, one per language: the text in the
meta `_cbx_search_text`, the unrouted link in `_cbx_search_route`, which is routed only when a result is shown.
WordPress's own search (`?s=`) finds them. The component keeps it current when a product is stored;
`wp configbox search-index` writes it anew. Guide: [`customization/com_configbox_site_search.md`](../../customization/com_configbox_site_search.md).

## 11. The customization folder

On WordPress the store's customization folder is `wp-content/plugins/configbox-customization/`, next to the plugin and
not a plugin itself, so an update of the plugin never touches it. Its `system_overrides/releasenumber.php` may
define `getReleaseNumber()`, which becomes the `?version=` of every CBX style sheet and script: change it whenever the
store changes such files. The store's data folders are `wp-content/uploads/cb-store-data/` and `cb-customer-data/`.

## 12. Updates and repair

Update scripts (`app/helpers/updates/`) apply by themselves on **every request that starts CBX —
including every `wp` command**, except those that hold updates back (section 8). Logs land under the uploads dir:
`wp-content/uploads/cb-logs/configbox/` (not `docroot/logs/` as on Joomla).

- `wp configbox migrate --status` says what waits; `wp configbox migrate` applies it with its diagnostics.
- A script that fails sets `failed_update_detected`, and no update runs until it is cleared:
  `wp configbox migrate --clear-failed-flag` or `wp configbox migrate-unblock`, after the cause is repaired.
- `wp configbox charset --status` reports tables or columns off `utf8mb4_unicode_ci`, `wp configbox charset` repairs them;
  `wp configbox platform-check` checks the platform layer.
- **Going back to the previous version:** replace the folder `wp-content/plugins/configbox` with the previous one
  (`WordPressRequirements::GOING_BACK`). Plugins › Delete would run `uninstall.php` and drop every CBX table.

**WP-post-backed data changes are different**: renaming/creating the hidden CPT rows
is done in the adapter as an `init`-hook function guarded by a `get_option()` flag (see
`configbox_migrate_product_list_posts()` for the pattern), not as an update script. Full
reference: [`technical/com_configbox_migrations.md`](../../technical/com_configbox_migrations.md).

**A new store's account and cart pages** (`cb_internal` posts) are made by
`configbox_make_missing_internal_pages()` on `init`, from the option `configbox_make_internal_pages` that
activation sets, and that a new plugin version sets again (`configbox_internal_pages_version` holds the version
it last looked with). Where neither page is there it makes both; a store with one of them keeps it. It waits
until the table `#__cbx_config` is there, and forgets the option only once the pages exist: a start that applies no updates (`migrate --status`, the WP-Cron tick, a start during
another process's update) leaves it for the next one. A failure with the tables there is logged and tried
again after an hour (transient `configbox_internal_pages_failed`). Saving **Store information** makes both
pages as well (`ObserverWordpress::onAfterStoreRecord`). Without its page, the cart's and the account's
address is ConfigBox's own query-string address, never `get_post_permalink()` of no post.

## 13. Multilingual

CBX's own content strings live in its EAV `#__cbx_strings` store — WP `.po`/`.mo` files are not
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
- CBX's active languages (`#__cbx_active_languages`) are switched on in CBX, on the Languages screen or
  in the settings, as on the other platforms. Both run `ConfigboxWordpressHelper::renewPages()`. A language plugin only
  makes a language available.

Two answer them; whichever is active, CBX follows by itself:

- The add-on **CBX Languages** (`wp-content/plugins/cbx-languages`), which does all of the
  above itself and pauses next to WPML, Polylang, TranslatePress or Weglot. It comes in the release package
  (`configbox/bundled/`); the screen CBX › Website languages (`languages-addon.php`) installs, updates and activates it,
  and stays out of the way where WPML is there.
- **WPML**, through the adapter's `wpml.php` (always loaded, inert unless `ICL_SITEPRESS_VERSION` is defined
  and `wpml_loaded` has fired). It uses WPML's documented hooks only:

| WPML hook | Used for |
|---|---|
| `wpml_active_languages`, `wpml_default_language` | the answer to `configbox_site_languages` (`default_locale` → `locale`/`tag`, `native_name` → `label`, code → `urlCode`); a two-letter locale gets the usual region |
| `wpml_permalink` (`$url`, `$code` — never with `$full_resolution`, which leaves an untranslated address as it is in WPML 4.x) | the answer to `configbox_home_url`; each language's address of a CBX post |
| `icl_ls_languages` | WPML's switcher on CBX pages: each language's own post, or the same view routed with `lang=` for pages without a post. `wpml_active_languages` runs this filter itself — guard against recursion |

And beyond the hooks: when WPML's language set changes (stored hash `configbox_wpml_languages`) or a
language has no CBX post at all, an administrator's request (`admin_init`)
runs `renewPages()`; a CBX post requested under the other language's prefix 301s to its own;
hreflang (WPML prints none for types it does not translate — `WPML_SEO_HeadLangs::must_render()`) and the
canonical address of CBX posts are printed by `wpml.php`; when WPML goes and nobody else answers
`configbox_site_languages`, the posts of the other languages are deleted. `wpml-config.xml` next to
`configbox.php` declares the `cb_*` types `translate="0"`.

Two things it relies on are WPML behaviour rather than documented contract: WPML serves an untranslated
post type under every language prefix, and prints no hreflang for it. Tried with WPML 4.6.3 and 5.4.2,
directory addresses only. Spec: `tests/e2e/specs/wpml.frontend.spec.ts` in cbx-wordpress (skipped where
the commercial plugin is not installed).

`getStorefrontMenuLanguages()` also knows Polylang's per-language classic menus.

## 14. Requirements & lifecycle

Activation checks (and deactivates on failure): PHP 8.1–8.5, WordPress 6.5–7.99
(both limits are enforced; a WordPress below 6.5 also stops the plugin at load, with a notice in wp-admin),
the ionCube loader (15.5+ on PHP 8.5, 15+ on 8.4, 14+ on 8.3, 13+ below), and the usual PHP extensions
(gd, mbstring, mysqli, xml, zip, openssl, …). Uninstall (delete via the Plugins screen) runs
`uninstall.php`, which drops all `cbx_*` tables and those with the older names `configbox_*`/`cbcheckout_*`
(removing referencing foreign-key constraints first); the hidden CPT rows are not cleaned up.
