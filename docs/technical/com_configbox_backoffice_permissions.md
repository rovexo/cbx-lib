# com_configbox — Back-Office Permissions

What a back-office user may do beyond "may open ConfigBox". Today there are **two** capabilities
(`ConfigboxBackOfficePermissions::CAPABILITIES`): `settings` (screens, below) and `approvals` (§1a);
the proposal for the full set is the Rovexo-internal `docs/internal/specs/backend-permissions-proposal.md`
(repo checkouts only).

- **Code:** `helpers/backofficepermissions.php` (`ConfigboxBackOfficePermissions`)
- **Gate:** `KenedoController::execute()`, right after the regional manager scope
- **Host side:** `KenedoPlatform::p()->canBackOfficeUser($capability, $userId = NULL)`
- **Tests:** `tests/specs/backend/backoffice-permissions.spec.ts` (cbx-joomla), BO-PERM-01 to 04

## 1. The capability `settings`

"Edit ConfigBox settings". Needed for **every task** - reading included - of these controllers
(`ConfigboxBackOfficePermissions::CONTROLLERS`):

| Screen | Controllers |
|---|---|
| Settings | `adminconfig` |
| Lists kept inside Settings | `admincurrencies`, `admintaxclasses`, `adminsalutations`, `admincustomergroups`, `adminpaymentmethods`, `adminpaymentproviders`, `adminshippers`, `adminzones`, `adminshippingmethods`, `admincountries`, `adminstates`, `admincounties`, `admincities`, `adminconnectors` |
| Licence and setup | `adminlicense`, `adminpostinstall` (the first-run setup wizard), `adminsetupassistant` (the setup assistant) |
| API keys (from CBX 4.1.0: a key works on its own and can carry the right to change the settings) | `adminapitokens` |
| Switching Commerce on and off | `commerce2switch` |

Deliberately **not** under it: Store Information, Customer Fields, Notifications, webhooks
(they are areas of their own in the proposal), and `admincharsetfixer` (the dashboard's
repair button keeps working for everybody).

A refused request answers **403** with "You do not have permission to change the ConfigBox settings.
Ask an administrator of this site if you need it." and is written to the `authorization` log. The
menu drops the items of closed controllers (`filterMenuDefinition()`, applied to the core definition
and again after the `onAdminMenuDefinition` event); a menu item that leads somewhere else but is
about settings carries `'capability' => 'settings'`. Buttons that lead to the settings ask
`ConfigboxBackOfficePermissions::canEditSettings()`.

What the gate does **not** cover: the CLI, and the entity API / MCP servers - those take bearer
tokens, which belong to the store and are governed by token scopes
(`com_configbox_api_tokens_and_scopes.md`). The store methods of the models are not gated either;
the gate is the controller task.

## 1a. The capability `approvals`

"Decide approvals" - the store's approvals (account requests, held agent orders, prices waiting for
release ...), in the back office and on the website's Approvals page (`com_configbox_approvals.md`).
It gates no controller (`CONTROLLERS` names only `settings`); `can('approvals')` answers
`ConfigboxApprovals::mayDecideStore()`, which also serves website accounts that never see the back
office. Unlike `settings`, a regional sales manager may hold it - the manager scope narrows what they
decide to their own partners. Joomla action `configbox.approvals`; migration 3.8.162
(`ConfigboxSetupGroups::ensureAll()`) seeds it for the groups that decide (Store approvers, store
staff, regional sales managers). The setup checklist's `approvals-permission` item flags a store
where no group holds it.

## 2. Who passes

`ConfigboxBackOfficePermissions::can('settings')`:

1. On the command line: yes. (`approvals` goes to `ConfigboxApprovals::mayDecideStore()` from here.)
2. A user narrowed to a regional sales manager (`ConfigboxCommerce2ManagerScope::isRestricted()`):
   **no**, whatever the host says. Their screen allow-list refuses the settings as well, with the
   regional manager sentence - the two layers agree.
3. Otherwise the host decides: `KenedoPlatform::p()->canBackOfficeUser('settings')`.

## 3. Joomla

The component action **`configbox.settings`** ("Edit ConfigBox settings",
`administrator/components/com_configbox/access.xml`), set under ConfigBox > Options > Permissions.

- A **Super User** always passes.
- If the component's rules hold **no entry at all** for the action - nobody ever decided - the
  answer is the same as "may manage ConfigBox" (`core.manage`). A permission nobody set up changes
  nothing.
- Otherwise Joomla's own `authorise('configbox.settings', 'com_configbox')`.

**Upgrade (migration 3.8.60).** `grantBackOfficeCapabilityToManagers('settings')` runs once, and
only while the rules have no entry for the action. Walking the user groups from the top it

- skips groups with `core.admin` (Super Users - they pass anyway),
- skips groups that cannot manage ConfigBox,
- writes an explicit **Denied** for groups marked "Regional sales manager only",
- writes **Allowed** for every other group that can manage ConfigBox, unless a parent already got it.

So every back-office user who could open the settings before the update still can, and regional
sales managers cannot. A group that gets ConfigBox access **after** the update has no rule and
therefore no settings access until an administrator allows it. The migration logs the groups it
allowed to the `upgrade_errors` log; a failure is logged and does not block the update (the "never
decided" fallback keeps everybody where they were).

## 4. What a platform implements

```php
public function canBackOfficeUser($capability, $backOfficeUserId = NULL);  // bool; NULL = the signed-in user
public function grantBackOfficeCapabilityToManagers($capability);          // array of names it was given to
```

| Platform | State | To do |
|---|---|---|
| Joomla | Implemented, see above. | — |
| WordPress | Implemented. Capability `configbox_<capability>` (`configbox_settings`, `configbox_approvals`); needs `edit_pages`; `manage_options` always passes; while no role carries a decision about it, everybody who may open ConfigBox passes. The grant adds it to every role with `edit_pages` except roles carrying `configbox_regional_manager`, once. | — |
| Magento 2 | Implemented. ACL resource `Rovexo_Cbx::<capability>`; a role with `Magento_Backend::all` always passes. The grant (`Rovexo\Cbx\Model\Acl\CapabilityGrant`; the module's data patch `GrantConfigboxSettingsToRoles` on upgrade) adds the resource to every role that can open ConfigBox, except regional-manager roles and roles with a rule for it already. | — |
| Standalone | Stub: `true` / `array()`. | No user store of its own. |

Regional sales managers' own limits (what they may change for their partners) are switches of the
store, not host capabilities: [Regional manager scope](com_configbox_regional_manager_scope.md) §3a.

An unknown capability name answers `false` in `ConfigboxBackOfficePermissions::can()` before the
platform is asked.

## 5. Adding a capability

Add the constant and its controllers to `ConfigboxBackOfficePermissions`, the action to the Joomla
wrapper's `access.xml` (with both language strings), the refusal sentence, and a migration that
calls `grantBackOfficeCapabilityToManagers()`. The proposal describes replacing the controller map
by a declaration per controller and task.
