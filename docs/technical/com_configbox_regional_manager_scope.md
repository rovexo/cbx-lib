# com_configbox — The Regional Sales Manager Scope

> **Scope:** how a back-office user who is a regional sales manager is narrowed to their own sales
> partners — the scope class, where it is called, how a platform names its back-office users, and
> what a platform has to implement · **Last reviewed:** 2026-12-13

Paths are relative to `docroot/components/com_configbox/`. The design and its reasons are in the
Rovexo-internal spec `docs/internal/specs/regional-manager-view.md` (repo checkouts only); the admin's
side is [Give a regional sales manager their own view](../admin-guide/commerce/give-a-regional-sales-manager-their-own-view.md).

---

## 1. The pieces

| Piece | Where |
|---|---|
| The link: `platform_user_id` on `#__cbx_regional_sales_manager` (nullable, unique) | migration `helpers/updates/3.8.54.php` |
| The rule | the services in `src/Store/BackOffice/ManagerScope/` (who: `ManagerIdentity`; what: `VisibleIds`; the tables and screens: `ScopeTables`, `ScopeScreens`; in SQL: `ScopeConditions`; the gates: `TaskGate`, `WriteGate`, `FieldLocks`, `PageTaskFilter`; the store's switches: `ManagerSwitches`). `ConfigboxCommerce2ManagerScope` (`helpers/commerce2managerscope.php`) keeps the old static names and constants and forwards to them; a store replaces a service as described in [Service classes](../customization/com_configbox_service_classes.md) |
| The field on the manager's form | property type `backofficeuser` (`src/Framework/Properties/Types/BackofficeuserProperty.php`) |
| The platform's side | `getBackOfficeUserId()`, `getBackOfficeUsers()`, `getBackOfficeAccessLevel()` on `InterfaceKenedoPlatform` |
| The home page | `src/Customer/Controllers/ManagerHomeController.php`, `views/managerhome/` |

## 2. Who is restricted

`ConfigboxCommerce2ManagerScope::isRestricted()` — true when the request is not a CLI process, has a
back-office user, and the platform's access level for that user is `regional_manager`, or is
`standard` while a manager record names the user. `full` is never restricted. The answer is worked
out once per request; `flushCache()` forgets it (the managers model calls it after a store).

`getCurrentManagerId()` is the linked record whatever the level — a full administrator linked to a
manager gets "My sales partners" without being narrowed.

## 3. Where the scope is applied

| Layer | Call | What it does |
|---|---|---|
| Every back-office task | `KenedoController::execute()` → `assertMayRunTask($controller, $task)` | Allow-list of screens and tasks (`SCREENS`); anything else is 403. Record ids in the request (`id`, `ids`, `cid`, plus each screen's `params`) must be visible, else 404. `admin` and `admindashboard` redirect to the home page. |
| Every model read | `KenedoModel::getAccessWheres()` in `getRecord()` / `getRecords()` | Adds the WHERE for the model's table from `TABLES`. |
| Every model write | `KenedoModel::store()` → `assertMayStore()`, `delete()` → `assertMayDelete()` | Refuses tables and rows that are not theirs; pins a company's manager and type and a party's keeper to the stored values. |
| Hand-written SQL | `getPartnerCondition($column)`, `getPartyCondition($column)`, `getRequestCondition($alias)`, `getManagerCondition($column)` | A fragment for the query — empty string for an unrestricted user. |
| Menu and buttons | `getMenuDefinition()`, `filterPageTasks()` | What is offered. Convenience only; the layers above refuse regardless. |

**Adding a Commerce table or screen.** A new table that holds partner data gets a row in `TABLES`
(how it belongs to a partner, and whether a manager may write to it); a table that is not listed is
**not narrowed**. A new controller is closed to managers until it is listed in `SCREENS`. A query
written by hand must ask the class for its condition.

**Invitations** (`controller=invitations`) are open to a manager: `#__cbx_invitation` is narrowed by
`company_id`, so they see invitations into their own partners' companies and none without a company;
`company_id` is declared in the screen's `params`, the row tasks take `id`; and
`ConfigboxInvitationHelper::validate()` refuses a manager any company that is not theirs, and an
invitation without a company ([Invitations](com_configbox_invitations.md)).

**The rule for a new task.** Every record id a task takes is declared on its screen in `SCREENS`:

| Key | Meaning |
|---|---|
| `params` | parameter => table: the id must be a row the manager may see |
| `children` | parameter => (table, column, parentColumn, parentParam[, keys]): the ids must hang off the record another parameter names - `person_party_id` under `partner_id`, the keys of `unit_price[]` under the quote in `id` |
| `plain` | parameters that look like an id and are harmless (the gate sets or ignores them) |

A task of a screen's own (anything but the generic read, store and delete tasks) is **refused with
403** when its request carries a parameter that looks like a record id - `id`, `ids`, `cid`, or a
name ending in `_id` / `_ids` - that is not declared. Forgetting the declaration therefore breaks the
task for managers instead of opening a hole; the refusal is logged in the `authorization` log with
the parameter's name. A record named under a different kind of name (the map's `partner`) is not
recognised by the rule and has to be declared all the same.

**Not covered by a WHERE of their own:** service classes that load by id with raw SQL
(`ConfigboxCommerce2Partner`, the quote and commission services). They are reached only through
controller tasks, whose ids the gate has checked.

## 3a. What the store lets its managers do

Permissions > Roles > Regional sales managers, **What they may change on a sales partner**, holds seven switches (`SWITCHES`;
on a host without roles they are under Settings > Sales partners), kept as
`manager_may_<name>` in the Commerce settings (`#__cbx_commerce2_sysvar`; nothing stored = on, so
there is no migration - except `security_reset`, which `SWITCH_DEFAULTS` starts off). `ConfigboxCommerce2ManagerScope::may($name)` answers for the signed-in user:
always yes for somebody who is not narrowed.

| Switch | Fields (`FIELD_SWITCHES`) | Tasks (`TASK_SWITCHES`) / tables (`TABLE_SWITCHES`) |
|---|---|---|
| `commission` | company `override_commission`, `commission_percent`; per-product `commission_percent` | adding and deleting per-product rates needs `commission` **and** `overage` |
| `overage` | company `override_overage`, `overage_percent`; per-product `overage_percent` | as above |
| `conditions` | company `customer_group_id`, `pricing_mode`, `may_place_orders`, `customer_disclosure`, `partner_line_prices`, `agent_access`, `preferred_currency_id` | `companies.bulkSetCustomerGroup`, `parties.bulkSetCustomerGroup` |
| `status` | company `status`, `decision_note` | |
| `territories` | company `territories` | `companies.addTerritory`; every write on `salespartnerterritories` |
| `security_reset` (off by default) | | `companies.resetPersonSignIn` ([Account security](com_configbox_account_security.md)) |
| `invite` | | `invitations.form`, `invite`, `resend`, `withdraw` |

Deciding requests and releasing prices are no switches: the role of the managers says so (`customers:approve`,
`orders:approve`, `quotes:price`; see `com_configbox_permissions.md`). On a host without roles the stored settings
`manager_may_requests` and `manager_may_release_prices` decide (`Access\RegionalLimit::DECISION_SETTINGS`; nothing stored = yes).

Enforcement, all in the scope class:

- **Tasks** - `assertMayRunTask()` refuses a closed task with **403** and
  "Regional sales managers cannot do this in this store - <switch>. Ask the administration of your
  store if you need it."; `filterPageTasks()` takes its button away.
- **Fields** - `lockPropertyDefinitions()` (called by the company and the per-product rate models)
  marks a closed field `readOnly` with a `readOnlyHint`; `default-form.php` then renders label,
  value as text and the hint, and no input. `assertMayChangeFields()` runs first in
  `ConfigboxEntityApiHelper::runStorePipeline()` and in `ConfigboxModelCompany::store()`: a request
  that sends a **different** value for a closed field is refused with a validation error on that
  field; otherwise the stored value is pinned, so a partial post cannot blank it.
- **Rows** - `assertMayStore()` / `assertMayDelete()` refuse writes to a table whose switch is closed.

Not switchable (always allowed for an own partner): the company's contact data, adding and removing
employees, the welcome e-mail, working on quotes and orders. Not switchable either way: what
managers never could (add or delete a company, hand a company on, mark an order as paid).

What a manager can have at most is `Access\RegionalLimit::PERMISSIONS`: customers, quotes, orders and the rights to decide.
Settings, catalogue, conversations, connections, system and code stay closed, whatever other roles they have.

## 4. The API

The entity API and the MCP servers under `/cbx-api/v1` accept bearer tokens only — a back-office
session is refused there. A token belongs to the store and names no back-office user, so the scope
does not apply to tokens. A restricted user cannot make one (the screen Keys is closed to them).
The entity API reads `platform_user_id` on a regional sales manager and does not write it (the type
generator lists `backofficeuser` as not writable): the link is made on the manager's form.

## 5. What a platform implements

```php
public function getBackOfficeUserId();               // int, 0 when nobody is signed in to the back office
public function getBackOfficeUsers();                // array of ['id' =>, 'name' =>, 'username' =>, 'email' =>]
public function getBackOfficeAccessLevel($userId);   // 'full' | 'standard' | 'regional_manager'
```

- **`full`** — the host's unrestricted administrator. Never narrowed.
- **`regional_manager`** — marked on the host as "regional sales manager only". Always narrowed; sees
  nothing until linked. This is the fail-closed level and the one to give real manager accounts.
- **`standard`** — everybody else who may open ConfigBox. Narrowed while linked to a manager record.

| Platform | State | To do |
|---|---|---|
| Joomla | Implemented. `full` = Super User; `regional_manager` = the component permission `cbx.regionalmanager` (admin wrapper's `access.xml`, "Regional sales manager only"); users offered = unblocked members of groups that may log in to the administrator and manage ConfigBox. | — |
| WordPress | Implemented. User id = `get_current_user_id()` for a user with `edit_pages`; users offered = everyone with `edit_pages`; `full` = `manage_options`; `regional_manager` = the capability `configbox_regional_manager` (normally on the role `cbx_regional_manager`). | — |
| Magento 2 | **Implemented** (2026-12-12, cbx-magento): verified - superuser `full`, a role with the marker `regional_manager`, everything else `standard`. The marker resource is **Rovexo_Cbx::regional_manager_only** ("Regional sales manager only" under Configbox in the role editor; give the role *Administration* too, so it can open ConfigBox). A new ACL resource appears after a cache flush. | The **admin** user (`Magento\Backend\Model\Auth\Session`), not the customer `getUserId()` returns; users = active `admin_user` rows whose role allows the ConfigBox resource; `full` = role with `Magento_Backend::all`; `regional_manager` = an ACL resource of its own in `acl.xml`. |
| Standalone | Stub: `0`, `array()`, `full` - nobody is narrowed, the field offers nobody. | No user store of its own. |

Until a platform implements the three methods the manager stays what it was there: a contact record.
`platform_user_id` is the *host's back-office* user id and is only meaningful on the install that
stored it.

## 5a. AI agent requests and agent orders

`companies.decideAgentRequest` is declared in `SCREENS` and behind the `requests` switch: a manager
decides a request to use an AI agent only for an account whose company is one of their partners'
(`ConfigboxAgentAccess::mayDecideRequest()` - restricted users need `may('requests')` and must be the
account's manager). The queue *Agent orders waiting for approval* and its `decideAgentOrder` task are
**not declared**, so a manager is refused there; whether an agent's order is accepted is the store's
decision ([agent access and order approval](com_configbox_agent_access_and_order_approval.md)).

## 6. Tests

`tests/specs/backend/regional-manager-view.spec.ts` (cbx-joomla), cases C2-MGR-01 to C2-MGR-14, and
`tests/specs/backend/backoffice-permissions.spec.ts`, cases C2-MGR-15 to C2-MGR-18 (the switches), with
the account `test-automation-regional-manager@rovexo.com` (`docs/testing/accounts.md`).
