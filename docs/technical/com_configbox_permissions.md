# com_configbox — Permissions

> **Audience:** developers of CBX and of its platform modules · **Since:** 4.2.0 · For a store's own areas, roles and needs:
> [customization guide](../customization/com_configbox_permissions.md). For admins:
> [Decide who may do what](../admin-guide/settings/decide-who-may-do-what.md).

**TL;DR** — One set of permissions says what a member of staff, a key, a command and an assistant may do. A permission is
`<area>:<level>` or one of four separate rights. Code asks `AccessCheck`; screens and tasks are checked before they run. The roles
that hold the permissions are the host's: user groups, roles or admin roles.

## 1. The vocabulary

`Rovexo\CbxCore\Access\Permissions` is the only list.

- **Areas** with `view` and `manage`: `catalog`, `materials`, `quotes`, `orders`, `payments`, `customers`, `conversations`, `settings`,
  `connections`, `system`. `code` has `manage` only. Manage includes view. No area includes another.
- **Separate rights**, in no area: `customers:approve`, `orders:approve`, `quotes:price`, `customers:privacy`.
- A store adds areas with `onCbxPermissionAreas`.

`connections`, `system` and `code` (`SENSITIVE_AREAS`) are given only on purpose: no preset, no ready-made role except where it is
named, and no assistant has them by default.

## 2. Asking

```php
Cbx::get(AccessCheck::class)->may('quotes:price');                    // whoever acts in this request
Cbx::get(AccessCheck::class)->mayAccount($accountId, 'orders:view');  // an account of the host, signed in or not
```

Who acts is an `Actor` (`CurrentActor`): a person, a personal key, a store key, the server key, the store itself (a scheduled pass, a
webhook of a payment provider) or nobody. The answer is the first that applies:

1. A name that is no permission: no, with a warning in the log.
2. The limit of a key or an assistant does not cover it: no.
3. The person is a full administrator of the host: yes.
4. The person is a regional sales manager and the permission is not one of theirs (`RegionalLimit`): no, whatever other roles say.
5. The person: what their roles hold (`StaffRights::holds()`). A store key: what is written in it.
6. The event `onCbxPermissionDecided` can change the answer of step 5.

An error while asking the host counts as no.

## 3. Screens and tasks

`KenedoController::execute()` asks `TaskPermissionGate` before a task runs. `ScreenPermissions` names the area of every controller
(`AREAS`) and the tasks that need something else (`TASKS`). A task that changes something needs `manage`, others `view`. A
controller can name its area itself with `getPermissionArea()`.

- **A screen nobody declared is for full administrators only.** The refusal and the `authorization` log name the controller.
- `OPEN` screens are for whoever may open CBX. Each of their tasks checks for itself;
  `tests/php/unit/Access/open-tasks.txt` lists them, and a new one fails the test until it is looked at.
- The menu, buttons and links ask the same gate (`mayOpen()`, `mayRun()`), so nobody sees a door that is closed.
- A refusal is `403` and names the missing permission.

## 4. Requests and the people named for them

Permissions › Who handles what names people per kind of request (`RequestHandlers`). A person named there decides that kind, with
or without the right (`NamedPeople`). Without names, whoever holds the right decides. Whom to name is decided only by somebody who
holds the right (`NamingRights`), wherever it is stored: the screen, the settings, the setup assistant, the API. The setup
assistant checks every choice before it stores the first one.

| Kind | Right |
|---|---|
| Sales partner, company, company change, AI agent use, system access | `customers:approve` |
| Order of an AI agent | `orders:approve` |
| Prices of a quote | `quotes:price` |
| Recommendations | `conversations:manage` |

Being named opens the tasks of that work only: `NamedPeople::REQUEST_TASKS`, `PRICING_TASKS` and `RECOMMENDATION_TASKS`, and each
task checks the single record. Saving, copying and removing records needs the permission of the screen. A store that adds a task
to one of these workflows adds it to the list in a class of its own under `CbxCustom\Access\NamedPeople`.

Where the back office has users of its own (Magento), those are named, for every kind (`BackOfficeAccounts::areSeparate()`):

- The lists hold ids of admin users. Only one whose role opens CBX can be added (`NameableAccounts`), on every way in.
- `StoreDeciders::mayStaffDecide()` and `QuotePricingPermissions::mayStaffPrice()` ask about one of them. `mayDecide($accountId)`
  and `mayPrice($accountId)` ask about a customer, for whom the lists say nothing: the same number is somebody else.
- Nobody named is put into a website group. Their mails link to the website's Approvals page, or to the back
  office where the staff sign-in there is off ([approvals](com_configbox_approvals.md#the-staff-sign-in-on-the-website)).
- Before 4.2 the lists named customers. Script 3.8.961 (`CustomersToStaff`) makes each the admin user with the same e-mail address,
  once. Who has none is left out; the log and a notice on the dashboard say who. A kind that is left without people of its own goes to
  the first row; if that is empty too, to the admin users whose role has the right.
- Customers have no rights. The attribute "ConfigBox permissions" of versions before 4.2 gives none; the same notice names
  the customers who had one, unless their admin user may do the same.

## 5. Keys, commands and assistants

- **Personal key:** its owner's rights at the moment of the request, narrowed by what is written in the key.
- **Store key:** what is written in it. **Server key:** the console only.
- **Commands** run as the key in `CBX_KEY`, else the server key (`CommandPermissions`).
- **The back-office assistant and connected Claude apps:** the rights of the person, narrowed by Settings › AI.

See [keys and permissions](com_configbox_api_tokens_and_scopes.md) and [the CLI suite](com_configbox_cli_commands.md) §1.10.

## 6. Roles

`ReadyRoles` has the ready-made ones. Each is made once, at the first start of 4.2 or at installation, and then belongs to the
store: updates never set it back, and a deleted one is offered on the screen, not made again.

| Role | Permissions |
|---|---|
| Catalogue editor | `catalog:manage`, `materials:manage` |
| Quote desk | `quotes:manage`, `quotes:price`, `catalog:view`, `customers:view` |
| Order desk | `orders:manage`, `quotes:view`, `customers:view` |
| Finance | `payments:manage`, `orders:view`, `quotes:view`, `customers:view` |
| Customer service | `customers:manage`, `customers:approve`, `quotes:view`, `orders:view` |
| Store manager | everything except `connections`, `system` and `code` |
| Regional sales managers | `customers:manage`, `quotes:manage`, `orders:manage`, `customers:approve`, `quotes:price`, for their own sales partners |
| Store approvers | the three rights to decide, on the website only |

Saving a role compares a fingerprint: if somebody changed it in the host meanwhile, nothing is overwritten and the screen says
so. Saving also gives the role the way in: opening CBX and signing in where its people work.

**On Magento**, a role CBX writes also gets what Magento's role editor would write: `Magento_Backend::admin` is allowed, and
every resource the role has no rule for is denied. Rules the role has stay. Where a person can have one role only
(`StaffRights::hasOneRolePerPerson()`), `combineRoles()` makes a new one with everything several have.

The update to 4.2 (script 3.8.950) converts the roles once. On Magento a role worked with CBX when it had the menu entry
(`Rovexo_Cbx::administration`). One without it is given nothing, unless it is a regional sales manager's. WordPress's Editors are
given nothing either. A role that is missing something gets it on the Permissions screen.

## 7. What a person needs

`Access\Staff\Readiness\ReadyCheck` lists what a person's work depends on besides the role: an account that is not blocked, an
e-mail address, the way into the back office or the website, the Approvals page in the menu, a regional manager's record. It is
worked out when it is shown; nothing is stored. `NeedFixes` puts in place what can be put in place with one click. `StuckRequests`
says which kinds of request nobody can decide; the setup checklist on the dashboard shows it.

## 8. The host's side

`Framework\Platform\StaffRights` is the interface: who holds what, roles, people, accounts for invitations.

| | Joomla | WordPress | Magento 2 |
|---|---|---|---|
| A role is | a user group | a role | an admin role |
| A permission is | an action `cbx.<area>.<level>` of the component | a capability | an ACL resource |
| Roles per person | several | several | one; the screen offers to make one that holds both |
| Full administrator | Super User | `manage_options` | a role with all resources |

Joomla: a right nobody decided is no; `Denied` in any group wins, and the screen shows it as locked.

A host without roles (`hasRoles()` is false) has no Permissions screen for roles.

## 9. Updating an existing store

The update gives the groups that could open CBX what they had: the everyday areas on Manage. `settings`, the rights to decide and to
price go only to groups that had the matching right, `conversations` to those that could see all recommendations. `connections`,
`system`, `code` and `customers:privacy` stay with full administrators. Where the store sells with the classic checkout (Commerce off), `orders`
and `payments` come from the old permissions for orders and invoices alone; a `Denied` stays a no in every store (`Access\Staff\RightsBefore`). All API keys made before end. The dashboard shows a
notice until somebody has looked at it (`UpdateNotice`). A second run changes nothing.

## 10. Tests

`tests/php/unit/Access/` in the component. In the site projects: the journeys on permissions, keys, invitations and approvals.
