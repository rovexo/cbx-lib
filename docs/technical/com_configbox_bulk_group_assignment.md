# Bulk group assignment (Companies, All customers)

Select rows in **Commerce › Companies** or **Commerce › All customers**, then one of three list tasks:

| Task (button) | Controller task | What changes |
|---|---|---|
| **Set customer group** | `bulkSetCustomerGroup` (ids, group_id) | Companies: `#__cbx_company.customer_group_id` (0 = none - refused for sales partners by the model). People: `#__cbx_users.group_id` (old name `#__configbox_users`) of the party's non-temporary customer records |
| **Add to website group** | `bulkChangeWebsiteGroup` (ids, group_id, mode=add) | The host's user groups of every person of the company with a host account / of the person |
| **Remove from website group** | `bulkChangeWebsiteGroup` (ids, group_id, mode=remove) | The same, taken out |

Both controllers (`companies`, `parties`) call `ConfigboxGroupAssignment::respondToRequest()`. JSON
(`ConfigboxApiResponse`): `200` with `data` = `{success, changed, skipped[{id, name, reason}], notes[], message}` with
`meta.feedback` = the summary line; a refusal of the whole action is `400 BULK_GROUP_REFUSED`. At most
`MAX_RECORDS` (500) ids per call.

## Pieces

| | Where |
|---|---|
| Rules, actions, dialog data | `helpers/groupassignment.php` - `ConfigboxGroupAssignment` (read its class doc first) |
| Buttons | `ConfigboxGroupAssignment::getListingTasks()`, merged into `ConfigboxModelCompany` / `ConfigboxModelParty::getListingTasks()`; class `cb-needs-selection` = disabled until a row is ticked. Left out of parties lists embedded in a form (foreign-key lists) |
| Selection bar + dialog data | `getSelectionBarHtml($kind)` - appended to the list's `contentAfterTitle` by `views/companies` and `views/parties`; a JSON `<script class="cb-bulk-config">` carries the groups and texts |
| Front end | `assets/javascript/groupAssignment.js` (module `configbox/groupAssignment`, `initEach` from both views): counts the selection, enables the buttons, opens a Bootstrap 5 modal, posts, reloads the list with its filters and paging (`kenedo.reloadListWithMessages`) |
| Host groups | `InterfaceKenedoPlatform::listPlatformGroups()`, `removeUserFromPlatformGroup()`, `getPlatformGroupIdsOfUser()`, plus the existing `addUserToPlatformGroup()` / `isUserInPlatformGroup()` |
| Manager scope | `ConfigboxCommerce2ManagerScope::SCREENS` (companies, parties: `bulkSetCustomerGroup`, `group_id` plain) and `TASK_SWITCHES` (`conditions`). The website task is not in SCREENS: a regional sales manager neither sees nor may run it |

## Decisions

- **Companies go through the model** (`ConfigboxEntityApiHelper::updateForModel()`), so the company
  form's own rules apply: a sales partner keeps a group (the model's message is the skip reason), the
  manager's field lock (`assertMayChangeFields`), and the `company.updated` webhook. The members' own
  records are not touched - they get the company's group through the cascade
  (`ConfigboxCommerce2Company::getCustomerGroupIdForPlatformUser()`).
- **People are a targeted UPDATE** of `group_id`, not `ConfigboxModelCustomers::store()`: its
  validation is the whole profile (address fields required) and its store makes a temporary account
  permanent. Its side effect - the AI agent use note (`ConfigboxAgentAccess::noteUseChange`) and the
  caches - is repeated here. A person whose approved company has its own group is changed, and the
  answer says the company's group applies while they belong to it.
- **Website groups**: needs the right to manage the host's users (`userCanEditPlatformUsers`). A
  group with back-office rights (`backOffice`: Joomla `core.admin` or `core.login.admin`; WordPress
  `manage_options`, `edit_users`, `promote_users`, `create_users`, `edit_posts` or `edit_pages`) and any account that is a Super User are a Super
  User's only - the dialog greys those groups out, the server refuses them. The root group (Public) is
  not offered. Nobody is removed from their last group. The setup checklist's groups
  (`ConfigboxSetupGroups` roles) are listed first.
- **The administrator's choice wins over the store's own placement.** For every account it touches
  (added, removed or already in the group) the website action calls
  `ConfigboxSetupGroups::forgetAutomatic()`, deleting the row in `#__cbx_website_group_auto`
  (migration 3.8.225). From then on the store never takes that membership away by itself - e.g. the
  Direct customers membership `onBecamePartner()` would otherwise remove when the account is approved
  as a sales partner. How the store places accounts in their website groups (`applyToAccount()`, the
  roles, the backfill): [Setup checklist](com_configbox_setup_checklist.md#accounts-into-their-group)
  and [Approvals](com_configbox_approvals.md).
- Every change goes to the `permissions` log with the acting user.

## Platforms

| | `listPlatformGroups()` | remove | groups of a user |
|---|---|---|---|
| Joomla | `#__usergroups` by `lft`, depth from the tree, `backOffice` via `Access::checkGroup()` | `UserHelper::removeUserFromGroup()` | `#__user_usergroup_map` |
| WordPress | roles (`wp_roles`), id = slug | `WP_User::remove_role()` | `WP_User::roles` |
| Magento 2, standalone | `[]` - the website buttons are not shown | `false` | `[]` |

## Not done

- No REST/entity API bulk action. A company's group is already writable one by one through the
  entity API (`company`, field `customer_group_id` - com_configbox_entity_api.md); website groups have
  no API.
- The legacy admin customers list (`admincustomers`) has no bulk buttons.

## Tests

`tests/specs/backend/bulk-group-assignment.spec.ts` (BULK-GRP-01 … 07).
