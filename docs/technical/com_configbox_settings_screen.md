# The Settings screen (`adminconfig`): sections, groups, gating

> **Audience:** developers · **Code:** `src/Store/Models/ConfigModel.php` (`getPropertyDefinitions`, `addScreenLayout`,
> `getScreenSections`), `helpers/commerce2settingsfields.php`, `external/kenedo/properties/tmpl/groupstart.php`
> and `note.php`, `assets/javascript/adminSettings.js` · **Spec:** `tests/specs/backend/settings-organisation.spec.ts`
> · **Since:** 2026-12-13

The Settings screen is one Kenedo form over `ConfigboxModelConfig`. Its fields live in three places
(the `cbx_config` (old name `configbox_config`) row, side tables such as `cbx_config_storefront_mcp` (old name `configbox_config_storefront_mcp`), and the Commerce
key/value store through `ConfigboxCommerce2SettingsFields`), but the form only knows property
definitions sorted by `positionForm`. Everything below is about how that one sorted list is shaped
into something an owner can find their way through.

## 1. Sections and groups

The groups are gathered into nine **sections**, *Legal and tax* first. A section is not a Kenedo group: it is a heading
(`sectionTitle`, `sectionIntro`, optional `sectionNote`) that `addScreenLayout()` puts on the first
group of the section that shows on this platform, and the groupstart template prints it **above**
that group's box. Groups stay flat top-level groups, so every `&open=<group>` link keeps working -
nesting them in parent groups would fold a linked group inside a closed parent.

`getScreenSections()` is the list (key => title, intro, first group). A section runs from its first
group to the next section's first group. The heading carries `data-section="<key>"` and
`id="cb-form-section-<key>"`.

| Section key | Title | Groups (group key = the `open=` anchor) | Positions |
|---|---|---|---|
| `legal` | Legal and tax | `compliance_intro_start` (the country line and disclaimer), `compliance_start` (the switches, `formTemplate` complianceswitch), then **moved here** from their places: `legal_start`, `oss_start`, `vat_id_check_start`, `invoicestart`, `einvoicing_start`, `privacy_start` - each behind a one-line note while its feature is off (`addComplianceSection()`, package S, 2026-12-21; see `com_configbox_compliance_switches.md`) | defined at 4990-5099, moved to -10000 + index × 500 |
| `basics` | Store basics | `wp_urls_start` (WordPress only), `lang_start`, `timezone_start`, `site_address_start` (Joomla only, 49-49.6), `reference_lists_start`, `countries_start` (*Countries and regions*, was *Geography*) | 10-100 |
| `catalog` | Configurator and catalog | `configuration_start` (contains `price_module_start`), `storefront_start`, `custom_fields_start`, `reviews_start`, `materials_start` | 105-450 |
| `selling` | Quotes and prices | `quotes_start` (Commerce), `selections_start` | 455-567 |
| `checkout` | Checkout and payments | `checkout_group`, `payment_methods_start`, `shipping_start`, `classic_checkout_start` (`invoicestart` moved to *Legal and tax*) (note while Commerce is on, see §3) | 570-715 |
| `customers` | Customers and sales partners | `company_accounts_start` (Direct customers), `sales_partners_start` (Commerce), `customer_groups_start` (832-838, shows without Commerce - only where the host owns checkout (Magento) is it Commerce-only, like `countries_start`; moved from *Quotes and prices* 2026-12-13, key unchanged), `invitations_start`, `approvals_start` (Commerce), `login_page_start`, `signin_security_start` | 720-865 |
| `ai` | AI assistants | `ai_start`, `agent_start`, `ai_admin_start` | 900-1320 |
| `connections` | Connections and tracking | `connectors_start`, `structureddata_start`, `tracking_start` (*Conversion tracking*), `geolocation_start` | 1340-1425 |
| `advanced` | Licence and maintenance | `sep3` (*Licence key*), `maintenance_start`, `debugging_start` | 1440-1590 |

The exact `[start, end]` range of every group is the table at the top of
`ConfigboxModelConfig::getPropertyDefinitions()` - keep it current.

**Free for additions:** Quotes **495-540** (quote pricing and price changes; outside the nested
*When a quote waits for prices* block at 477-494); Sales partners **796-804** (between its two nested
blocks) and 781-784. For a new group of its own: 546-564 (Customer Groups' old range, between
Quotes and Quote and order pages) and 866-899 (after Sign-in security). *Storefront pages* takes more
fields as decimals between 293 and 294 (`positionForm` is compared as a number; the partner
fields at 826.1-826.5 do the same).

**Group ranges** (Joomla, Commerce on - each starts after the previous one ends, none overlaps;
`configbox:custom` walk over the sorted definitions, 2026-12-13):

```
lang_start 30-45 · timezone_start 46-48 · reference_lists_start 50-70 · countries_start 75-100
configuration_start 105-290 · storefront_start 291-294 · custom_fields_start 295-410 · reviews_start 415-430 · visualization_start 431-434 (decimals between) · materials_start 435-450
quotes_start 455-545 · selections_start 565-567
checkout_group 570-595 · payment_methods_start 600-615 · shipping_start 620-640 · invoicestart 645-675 · classic_checkout_start 680-715
company_accounts_start 720-724 · sales_partners_start 735-830 · customer_groups_start 832-838 · invitations_start 840-842
approvals_start 845-850 · login_page_start 855-857 · signin_security_start 860-865
ai_start 900-1100 · agent_start 1110-1210 · ai_admin_start 1220-1320
connectors_start 1340-1350 · structureddata_start 1355-1395 · tracking_start 1396-1399 (decimals between) · geolocation_start 1400-1425
sep3 1440-1455 · maintenance_start 1460-1485 · debugging_start 1490-1590
```

**Names:** British English - *Licence key*, *MaxMind licence key* (keys
`SETTINGS_GROUP_LICENCE_KEY`, `SETTINGS_MAXMIND_LICENCE_KEY`; the properties `product_key` and
`maxmind_license_key` and their storage are unchanged), *Countries and regions*
(`SETTINGS_GROUP_COUNTRIES`).

### Links into the screen

`ConfigboxCommerce2SettingsFields::getSettingsLink($group)` builds
`controller=adminconfig&open=<group>`. The server unfolds the named groups
(`KenedoPropertyGroupstart::isOpenedByRequest`); `configbox/adminSettings::initEach` scrolls the first
of them into view. Groups linked from code today: `approvals_start` and `quotes_start` (setup
checklist), `sales_partners_start` (admin menu, partner screens), `company_accounts_start`,
`invitations_start`, `agent_start` (screens' "Settings" links). The `#property-name-<field>` fragment
links (AI recommendations) still work through kenedo.js. **Group keys are API of their own - never
rename one.** The setup assistant (`com_configbox_setup_assistant.md`) links into Settings with these
keys too (`reference_lists_start`, `countries_start` from its starting-data note).

## 2. Positions are group-scoped

Membership in a group is purely positional: a field whose `positionForm` falls inside a group's
`[start, end]` renders in it, whatever feature it belongs to. A number outside every range renders
the field loose at the bottom of the form (four fields did until 2026-12-13: the catalog contact
pair at 3330/3331 and the agent feedback/journal switches at 3576/3577). **Every field sits in a
group**: SET-ORG-01 (Commerce in evaluation), SET-ORG-06 (off) and SET-ORG-08
(live) fail when any shown field row has no `.cb-field-group` around it - at the top level, after
the last group or anywhere else (proved by moving `customer_groups` to 1600: SET-ORG-01 failed
naming it). SET-ORG-01 also pins the group order and the group of ~40 fields; when adding a field,
add it to its `MEMBERSHIP` map.

## 3. A feature that is off hides its settings

**Hide, not disable.** Kenedo has no disabled state, and a disabled input posts nothing - each store
callback would need to read "not posted" as "unchanged". Hiding is already what the form does
for appliesWhen, and the owner reads the note instead.

**Gate a block with a group, not each field.** kenedo.js empties (or resets to its default) a FIELD
it hides on a change of the switch, and the save then stores the blank. A hidden GROUP leaves its
fields alone - their inputs keep the loaded values and post them unchanged. So `addScreenLayout()`
wraps the dependent fields in a plain group (`groupClass` `cb-field-group--plain`: no frame, no
heading) with the appliesWhen, and adds a `note` row (`noteText`) gated on the switch being off
(`'x' => '!1'`; never `'0'`, see the property-types doc on appliesWhen):

| Switch | Hidden while off | Note |
|---|---|---|
| `enable_reviews_products` | `reviews_on` (notification address) | generic |
| `enable_invoicing` | `invoicing_on` (everything after the switch) | generic |
| `customers_enabled` | company accounts mode (field-gated, dormant guard) | direct customers |
| `partners_enabled` | every partner field (field-gated, dormant guard) **plus** `website_group_partners`, `signin_second_step_partner`, `agent_access_partners` in other groups | sales partners |
| `ai_journal_enabled` | `ai_journal_on` (log file, retention, analysis) | generic |
| `ai_vendor_relay` | `ai_vendor_relay_on` (URL, quotes) | generic |
| `agent_enabled` | `agent_on` - the whole rest of the group, the protocols included (they require it) | AI agents |
| `ai_admin_enabled` | `ai_admin_on` | generic |
| `enable_geolocation` | `geolocation_on` | generic |
| `geolocation_type` | `geolocation_database`, `geolocation_service_<key>` (one per provider), `geolocation_maxmind_account` | none - groups inside `geolocation_on`, so that a hidden service keeps its values ([providers](../customization/com_configbox_geolocation_providers.md)) |
| Commerce mode `off` | the Commerce groups (`invisible`, as before) | section note on *Quotes and prices* and *Customers and sales partners*, with a link to `commerce2switch` |
| Commerce mode `eval` or `live` | nothing - the classic checkout's settings stay (a store may go back) | note `classic_checkout_live_note` (681) as the first row of *Classic checkout*: "Not used: the new Commerce checkout is switched on...", link *Commerce switch* (`isEnabled()`, shown while Commerce mode is on). The mode is no field of the form, so the note is `invisible` from PHP, not appliesWhen. NB the storefront cart still offers the classic Checkout in both modes (`cartbuttons.php` reads `canCheckout`, not the mode) |

The pre-existing partner and customer fields keep their per-field appliesWhen; they are
callback-stored and `isDormantPartnerSetting()` / `isDormantCustomerSetting()` skip storing them
while the feature is off. The three partner fields in other groups joined that rule; the guard reads
the switch from the request first (`submitted()`), then from the store, so it does not depend on
the form storing `partners_enabled` before them. An API write of one of the three while partners
are off is ignored, like any other partner setting.

**A field gated on its own must not declare a static `default`.** When the form shows a field again
after a switch change, kenedo.js fills in its `default` - over the stored choice, which the save then
writes. `agent_access_partners` lost its `'everyone'` default for that reason (the load callback
still answers `everyone` while nothing is stored); the partner and direct-customer fields never had
one. A field inside a gated GROUP is not affected.

**Not gated, on purpose:**

- The AI configurator assistant's persona, greeting, rules and limits serve two switches
  (`ai_advisor_enabled`, `ai_catalog_advisor_enabled`); appliesWhen ANDs its keys and cannot say
  "either". The API key serves every AI feature.
- The agent payment, invoice and signature settings serve ACP **or** UCP - gated on `agent_enabled`
  only.
- The quote pricers (*When a quote waits for prices*): a quote waits for prices also when a sales
  partner is set to manual pricing on its record, and always for customers who may not see prices,
  whatever the store-wide `quote_pricing_mode` says.

## 4. Mechanisms added to Kenedo for this

| Definition key | On | Effect |
|---|---|---|
| `sectionTitle`, `sectionIntro`, `sectionNote` (HTML), `sectionKey` | groupstart | A section heading printed above the group's box |
| `groupClass` | groupstart | Extra classes on the group's box (`cb-field-group--plain`) |
| *(appliesWhen)* | groupstart | Now also decides the group's initial visibility in PHP (no flash before kenedo.js) |
| *(empty title)* | groupstart | No `<h2>` legend is printed |
| `noteText` (HTML), `noteLinkUrl`, `noteLinkText` | note | One line of explanation, without a field's box (`cb-field--note`); without `noteText` the note is the enterprise badge as before |

None of these store anything; groups and notes are `layout` properties and stay out of the generated
schemas and types.
