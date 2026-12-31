---
sidebar_label: "The back-office menu"
description: "Add your own screens to the CBX back-office menu, remove or reorder core entries — through the menu definition and the onConfigboxGetAdminMenu event, so the change reaches every host's menu."
---

# Customization — The back-office menu (adding, removing and reordering entries)

How to **put your own screens into the CBX back-office menu**, and how to remove, rename or reorder
the entries CBX ships. The menu is data, defined once for every host; a site changes it in an
observer.

Read `com_configbox_customization_overview.md` first, and
[events & observers](com_configbox_events_and_observers.md) for how an observer is written and
registered. All paths are relative to the component root `docroot/components/com_configbox/`.

---

## 1. Where the menu comes from

The services in `src/Store/BackOffice/Menu/` hold the menu: which entries exist, in which order, and
behind which gates. Everything that shows the menu reads it from there:

- the menu column CBX draws beside its screens (`views/adminmainmenu/tmpl/default.php`),
- Joomla's admin sidebar, which takes that rendered menu over (see the
  [Joomla platform guide](../platform/joomla/com_configbox_joomla_platform_guide.md) §8a),
- the side bar of the back office on Laravel and Symfony, which prints that rendered menu inside the host
  package's frame (Laravel: the Blade view `cbx::parts.frame-sidebar`; Symfony: `@Cbx/_frame_sidebar.html.twig`).
  The packages' templates draw only what is around the menu, so an entry is added the same way as everywhere:
  with the event of section 4. With the frame switched off (`back_office_frame` in `config/cbx.php`,
  `cbx.back_office_frame` on Symfony) the menu is CBX's column beside the screen,
- any host menu that registers entries of its own instead of rendering CBX's markup.

That is why an entry that exists only in a template override does not count: a host menu built
from the definition never sees it. Change the definition, not the markup.

`Cbx::get(MenuSections::class)->getSections()` returns the menu for the current user on the current
platform — gated, customized, translated and routed. It is resolved once per request. The old name
`ConfigboxAdminMenuHelper::getMenuSections()` answers the same.

## 2. Sections

The menu is a list of **sections**; each section is one list of items in the rendered menu. In
the order they are rendered:

| Section | Holds | Present |
|---|---|---|
| `catalog` | Dashboard, Setup assistant, Products (the product tree), Product Lists, Calculations, Product Transfer, the Materials group | always (Product Lists not on Magento) |
| `commerce2` | the Commerce group — see below; rendered open (`open`) | only while Commerce is switched on |
| `shop` | Orders, Customers, Payments, VAT reports and Tax exemptions while their feature is on, Reviews | only while Commerce is off; not on Magento |
| `shopsetup` | Customer Fields, Notifications | only while Commerce is off; not on Magento |
| `assistant` | the AI Assistant group (`adminchatadvisor`): a page per assistant, Conversations (for who may read them), Recommendations, Agent activity (`agentactivity`) | always |
| `automation` | the Automation group (`adminautomation`): Keys, Webhooks, Customer webhooks | always |
| `system` | Store Information (`adminshopdata`; not on Magento), Settings, Permissions (`adminpermissions`, for who may open it), Conversion tracking (`admintrackingevents`), Languages (`adminlanguages`), Staff activity (`adminstaffaudit`, the staff activity log of data protection), Help | always |
| `legacycheckout` | the Legacy checkout group (`adminlegacycheckout`): Orders, Customers, Notifications of the checkout before Commerce | only while Commerce is on; not on Magento |

The `commerce2` section holds one group item, `commerce2`. Its children, in order:

| Item | Entry | Present |
|---|---|---|
| `quotes`, `salesorders` | Quotes, Orders | always |
| `admindispatch` | Dispatch | unless **Settings → Dispatch** is off; not on Magento |
| `commercepayments`, `admincarrieraccounts`, `adminpaymentproviders` | Payments, Carriers, Payment providers | not on Magento |
| `adminossreport`, `admintaxexemptions` | VAT reports, Tax exemptions | each while its feature is on (Settings, Legal and tax). In `shop` while Commerce is off |
| `agentorders` | Agent orders to approve, with their number | for who decides them, while such orders wait or the store holds them |
| `companies`, `invitations`, `machineaccesses` | Companies, Invitations, System accesses | always |
| `punchoutadmin` | PunchOut and purchase orders | where the store can do PunchOut |
| `accountrequests` | Account requests, with their number | while the store takes them or one waits, for who sees them |
| `salespartnermap`, `regionalsalesmanagers` | Sales territories, Regional sales managers | while the store works with sales partners |
| `admindealstages` | Deal stages | while sales partners are switched on |
| `salespartnersettings` | Sales partners, dimmed | while they are switched off: opens their group of the **Settings** screen |
| `parties` | All customers | always |
| `adminuserfields`, `adminreviews` | Customer Fields, Reviews | not on Magento |

A regional sales manager has a menu of their own, and the event is not fired for it.

The core items keep their ids wherever they moved: `adminorders`, `admincustomers` and
`adminnotifications` are in `shop` / `shopsetup` while Commerce is off and in `legacycheckout`
while it is on; `adminuserfields` is in `shopsetup` or in the Commerce group; `adminreviews` in
`shop` or the Commerce group; `adminshopdata` is always the first item of `system`, above Settings. An observer that looks an item up should search every section rather than
assume one (see the example in §4).

Payment methods, shipping methods and countries are not menu entries: they are lists in folded groups of
the **Settings** screen. Commerce's payment providers are a second list in the **Payment Methods**
group of Settings, shown while Commerce is switched on, and since 2026-12-23 also the item
`adminpaymentproviders` of the Commerce group (`commerce2`), after `commercepayments` - not for a
regional sales manager, and absent where the host runs the checkout (Magento).

A section whose gate is closed is **absent** from the array, so check with `isset()` before writing
into `shop`, `shopsetup`, `commerce2` or `legacycheckout`. A section that ends up without items is
not rendered.

A section is an array with:

| Key | Meaning |
|---|---|
| `items` | The section's items, keyed by item id. |
| `listClass` | Optional. An extra CSS class for the section's list. |

## 3. Item fields

What you write in a definition (in the observer):

| Key | Required | Meaning |
|---|---|---|
| `title` | yes | A KText key or plain text; translated either way. `array('KEY', 'Fallback text')` passes a fallback to `KText::_()`. |
| `controller` | one of `controller` / `url` / `children` | The controller the entry opens. The URL is built from it. |
| `url` | | A URL of the entry's own, for a link that does not lead to a controller. |
| `children` | | Items of a group, in the same shape. An item with children is a group: a heading that opens and closes. A group whose children are all gone is left out. |
| `open` | no | For a group: rendered open on every page, not only when it holds the current screen. The Commerce group is. Default false. |
| `type` | no | `link`, `group` or `producttree`. Derived when left out: `group` for an item with children, else `link`. `producttree` is the one item that is a view, not a link — the product tree embedded in the menu; a host that cannot embed it links to its `url`, the product listing. |
| `ajax` | no | Whether the entry opens inside the admin without a page load. Defaults to true for a `controller` link and false for a `url`. Set it to false for a screen that must load as a full page. |
| `cssName` | no | The item's `item-<cssName>` class. Defaults to the item id. |
| `cssClasses` | no | Further CSS classes of the item, e.g. `cb-menu-item-off`. |
| `hint` | no | Tooltip — e.g. why an entry is off. KText key, plain text or `array(key, fallback)`. |
| `note` | no | Short muted text after the title, e.g. "off". Same forms as `hint`. |
| `muted` | no | Shows the title dimmed: a feature that is switched off. |
| `badge` | no | A count or word next to the title. `0` and `''` show no badge, so a count can be passed as it is. |
| `badgeStyle` | no | Bootstrap colour of the badge. Default `warning`. |

An item without a title, or a link that names neither a controller nor a URL, is left out and
logged as a warning.

What `getSections()` hands a consumer is the same item **resolved**: every key above is set,
plus `id`; `title`, `hint` and `note` are translated (not HTML-escaped); `url` is routed and
unencoded (plain `&` — escape it where you print it) and empty for a group; `children` are resolved
the same way. `controller` stays in the resolved item because hosts key their menus on something
other than a URL.

## 4. Changing the menu: `onConfigboxGetAdminMenu`

An observer of `onConfigboxGetAdminMenu` gets the definition **by reference**, after the core
entries' gates have run — it sees exactly the entries this user gets. Titles are still KText keys
and links still controller names at that point.

```php
// data/customization/custom_observers/MyMenu.php
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\BackOffice\Menu\MenuItems;

class ObserverMyMenu {

    function onConfigboxGetAdminMenu(&$sections) {

        // A screen of the site's own, after Orders - 'shop' is absent on Magento and while Commerce
        // is on (Orders is then in 'legacycheckout'), so check first
        if (isset($sections['shop'])) {
            $sections['shop']['items'] = Cbx::get(MenuItems::class)->insertAfter($sections['shop']['items'], 'adminexports', array(
                'title'      => 'Exports',
                'controller' => 'adminexports',
            ), 'adminorders');
        }

        // A group of its own, as a section of its own
        $sections['mytools'] = array('items' => array(
            'mytools' => array('title' => 'My tools', 'children' => array(
                'adminsync'   => array('title' => 'Sync',   'controller' => 'adminsync'),
                'adminreport' => array('title' => 'Report', 'url' => 'https://reports.example.com/'),
            )),
        ));

        // A core entry the site has no use for - in 'shop' or 'shopsetup', depending on Commerce
        unset($sections['shop']['items']['adminreviews'], $sections['shopsetup']['items']['adminreviews']);

    }

}
```

Register the observer as described in [events & observers](com_configbox_events_and_observers.md) §2.

### `insertAfter()`

```php
$items = Cbx::get(MenuItems::class)->insertAfter($items, $id, $item, $afterId = null);
```

Gives back `$items` with `$item` under the key `$id`, right after the item `$afterId` — or at the end
when `$afterId` is `null` or not in the list. `$items` is a section's `items` or a group's
`children`. The old name `ConfigboxAdminMenuHelper::insertItem(&$items, $id, $item, $afterId)`, which
changes the list in place, keeps working. An existing item with the same id is replaced and moved, which makes it the way to
**reorder** a core entry as well:

```php
// Move Reviews directly after Orders
$reviews = $sections['shop']['items']['adminreviews'];
$sections['shop']['items'] = Cbx::get(MenuItems::class)->insertAfter($sections['shop']['items'], 'adminreviews', $reviews, 'adminorders');
```

To **rename** an entry, overwrite its `title`:
`$sections['catalog']['items']['admincalculations']['title'] = 'Price formulas';`

To add an entry **inside the Commerce group**, write into the group's children:

```php
if (isset($sections['commerce2'])) {
    $group = &$sections['commerce2']['items']['commerce2']['children'];
    $group = Cbx::get(MenuItems::class)->insertAfter($group, 'admincontracts', array(
        'title'      => 'Contracts',
        'controller' => 'admincontracts',
    ), 'salesorders');
}
```

### Replacing a part of the menu

The event is the way for entries. A store that wants a part made differently for good replaces its class
at the same path in the customization folder, e.g. `src/Store/BackOffice/Menu/CoreMenu.php` with
`CbxCustom\Store\BackOffice\Menu\CoreMenu`, and overrides one method (`getCatalog()`, `getSystem()` …):

| Class | What it makes |
|---|---|
| `CoreMenu` | the sections and their order; catalogue, automation, system |
| `CommerceMenu` | the Commerce group |
| `ClassicCheckoutMenu` | `shop`, `shopsetup`, `legacycheckout` |
| `AssistantMenu` | the AI Assistant group |
| `TaxMenuItems` | VAT reports and tax exemptions |
| `MenuItems` | an entry as a host gets it; `insertAfter()` |
| `MenuSections` | the whole: gates, event, result |

A regional sales manager's menu is `ManagerScope\ManagerMenu`.

## 5. Rules to keep

- **Gate your own entries yourself.** The menu only shows a link; the controller is what refuses.
  Do not offer a link to someone the controller will turn away — check the same permission in the
  observer that the controller's `isAuthorized()` checks.
- **A screen a platform does not have says so itself.** A controller's static `isOfferedHere()` answers
  `true`; one that answers `false` (CBX's tax exemptions and VAT reports on Magento 2, whose checkout
  computes the tax) is refused by `isAuthorized()`, and its records are left out of what the back-office
  assistant, the administrator's app and API connections are offered (`ConfigboxMcpHelper::getEntities()`
  asks `ConfigboxBackOfficeMap::isEntityOfferedHere()`). Override it in a controller of your own for a
  screen of yours that only some platforms have. From CBX 4.2.1.
- **The event runs on every back-office page load.** Keep the observer cheap. A badge count is one
  small query at most.
- **An observer that throws does not break the menu.** The exception is logged and the menu shows
  the core entries only for that request — so a missing entry of yours means: look in the log.
- **The entry needs a screen.** A `controller` entry opens `index.php?option=com_configbox&controller=<name>`;
  the controller, its view and model come from the customization layer as usual — see
  [overriding controllers & models](com_configbox_overriding_controllers_and_models.md).

## 6. The old way: `extra_menu_items.php`

A template override `templates/adminmainmenu/extra_menu_items.php` used to be how a site added
entries. It is still rendered at the end of the menu CBX draws itself (the column, and Joomla's
sidebar, which takes that menu over) and is logged as deprecated. Its entries are missing from any
menu built from the definition. Move them to an observer and delete the file — see the
[breaking changes log](../migration-to-cb4/breaking-changes-log.md), entry 2026-12-11.

## 7. Where the pieces live

| What | Where |
|---|---|
| The definition, `getSections()`, `insertAfter()` | `src/Store/BackOffice/Menu/` (old name: `ConfigboxAdminMenuHelper`) |
| The rendered menu | `views/adminmainmenu/` |
| The event in the events reference | [events & observers](com_configbox_events_and_observers.md), "Back office" |
| The Joomla sidebar switch | `ConfigboxViewAdmin::isMenuInHostSidebar()`, the **System - ConfigBox** plugin |
