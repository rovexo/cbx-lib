# com_configbox — Permissions: areas, roles and screens of a store's own

What staff may do in the back office is set on the screen **Permissions**, next to Settings, or in the user administration of
the website: both show the same rights. A store can add areas, ready-made roles, tabs and screens to it, without
changing the component. How the system works inside: [Permissions](../technical/com_configbox_permissions.md).

A permission is `<area>:<level>`: `quotes:view`, `quotes:manage`. `manage` includes `view` of the same area, and nothing else
includes anything. Next to the areas there are four separate rights that no area includes: `customers:approve`, `orders:approve`,
`quotes:price` and `customers:privacy`.

## Add an area

The event `onCbxPermissionAreas` takes areas of the store's own. The example adds "Warehouse":

```php
<?php
// <customization>/custom_observers/Warehouse.php
use Rovexo\CbxCore\Access\Area;

class ObserverWarehouse {

	public function onCbxPermissionAreas(&$areas) {
		$areas[] = new Area(
			'warehouse',
			KText::_('WAREHOUSE_AREA', 'Warehouse'),
			KText::_('WAREHOUSE_AREA_COVERS', 'Shelves, stock counts and picking lists.')
		);
	}
}
```

The file runs once it is switched on under **Connectors** in the back office
([how](com_configbox_events_and_observers.md)); the same holds for every event below.

The area is then in the roles, on the Permissions screen, in the form for API keys and in the limits of the back-office
assistant. Nobody has it at first except full administrators.

- The name has small letters, digits and `_`, 2 to 41 characters, and is not one of the component's. Another one is left out, with
  a line in the log.
- The fourth argument is a hint shown next to the area, the fifth the levels. `array('manage')` is an area without "View".
- Rights that were given stay in the website's roles when the area is removed. They do nothing then.

On Magento, a permission is an ACL resource of the admin roles: `warehouse:manage` is `Rovexo_Cbx::perm_warehouse_manage`,
below Configbox in Magento's own role editor. The module puts a store's areas there itself (`Plugin\Acl\OwnAreas`). The
observer has to be a connector of the store, as every observer of a customization is. After adding an area, flush Magento's
cache (`bin/magento cache:flush`) and CBX's (`configbox:cache:clear`): until then Magento's role editor does not show it, and a
role saved there loses the area again.

On Laravel, the roles and rights are in the tables of `spatie/laravel-permission`: `Accounts\RoleBook` keeps CBX's rights
there as permissions named `cbx.<permission>` (`cbx.quotes:view`), so the application's own gates see them
(`$user->can('cbx.quotes:view')`), and `Platform\LaravelStaffRights` answers CBX from them. They are edited in CBX's
Permissions screen.

On Symfony, the roles are the bundle's own (table `symfony_cbx_roles`, class `Accounts\AccountStore`) and are edited in
CBX's Permissions screen, so a store's area shows there by itself. An administrator is a mark on the account and has every
area. An application that keeps its users elsewhere answers the question with a class of its own for the contract
`StaffRights` (the bundle's `docs/accounts.md`, "Your own users").

## Say which permission a screen needs

A back-office screen of the store that says nothing opens for full administrators only.

```php
class CustomControllerAdminshelves extends KenedoController {

	/** Opening needs warehouse:view, changing something warehouse:manage */
	protected function getPermissionArea() {
		return 'warehouse';
	}

	/** Tasks that need something else; any one of the list is enough */
	protected function getTaskPermissions() {
		return array('approveCount' => array('warehouse:manage', 'orders:manage'));
	}
}
```

`getPermissionArea()` may also name an area of the component (`'orders'`), a separate right (`'customers:privacy'`), or
`'open'` for everybody who may open CBX. For many screens at once, use the event
`onCbxScreenPermissions(&$areas, &$tasks)`: `$areas['adminshelves'] = 'warehouse';`.

The menu asks the same: an own entry with `'controller' => 'adminshelves'` is there for everybody who may open that screen.

`php build/customization-check.php <customization folder> --rule screen.permission` lists the screens that say nothing.

### A screen that shows some people a part of its list

*Account requests* is a part of the companies' screen, and *Agent orders to approve* a part of the orders' screen: people
who only decide those requests open the part, not the screen.

- `Rovexo\CbxCore\Access\NamedPeople` says who opens a part and which kinds of request they decide. Replace it with
  `CbxCustom\Access\NamedPeople` to open a part of a screen of your own.
- The view says in `mayShowWholeList()` whether the person sees the whole list. When it answers `false`, no records are
  loaded for the list, and `layout` in the address is ignored; the template shows the part. By default it answers `true`.
- *Account requests* lists only the kinds a person decides, unless they may open the companies' screen.

## Ask in your own code

```php
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Cbx;

if (Cbx::get(AccessCheck::class)->may('warehouse:manage')) {
	// ...
}
```

`may()` answers for whoever sends the request: a person, an API key or the assistant. `mayAccount($accountId, $permission)`
answers for somebody else.

## Add a ready-made role

```php
use Rovexo\CbxCore\Access\ReadyRole;

public function onCbxReadyRoles(&$roles) {
	$roles[] = new ReadyRole('warehouse', KText::_('WAREHOUSE_ROLE', 'Warehouse'),
		KText::_('WAREHOUSE_ROLE_TEXT', 'Counts stock and picks orders.'), array('warehouse:manage', 'orders:view'));
}
```

It is offered under **Permissions > New role**. Nothing is changed in a role that exists already.

## Add something people need

A person's page, the list of people and *Who handles what* show what somebody still needs to do their work: an account
that is not blocked, an e-mail address, the way in. Add a need of your store's own:

```php
use Rovexo\CbxCore\Access\Staff\Readiness\Need;

public function onCbxStaffNeeds($person, &$needs) {
	if (!MyBadges::has($person->id)) {
		$needs[] = new Need('badge', 'Warehouse badge', 'Needed to pick up parts.', Need::MISSING, 'No badge');
	}
}
```

`Need::MISSING` says that the person cannot work without it, `Need::NOTE` is for information only. With `url` and `action`
the page shows a button that leads to where it is put in place.

## Events

| Event | When, and what it can do |
|---|---|
| `onCbxPermissionAreas(&$areas)` | Adds areas |
| `onCbxReadyRoles(&$roles)` | Adds, changes or removes ready-made roles |
| `onCbxScreenPermissions(&$areas, &$tasks)` | Says which permission screens and tasks need |
| `onCbxPermissionDecided($actor, $permission, &$allowed)` | After every decision. Can refuse or allow |
| `onCbxBeforeRoleStore($role, &$permissions)`, `onCbxRoleStored($roleId, $permissions)` | A role is saved |
| `onCbxBeforePersonRolesStore($person, &$roleIds)`, `onCbxPersonRolesStored($accountId, $roleIds)` | Somebody's roles are saved |
| `onCbxBeforeStaffInvite($invitee, &$roleIds)`, `onCbxStaffInvited($invitation)`, `onCbxStaffInvitationAccepted($invitation, $accountId)` | An invitation |
| `onCbxSignInHelpAsked($accountId, $isStolen)`, `onCbxBeforeSignInReset($accountId, $reason, $isStolen)`, `onCbxSignInReset($accountId, $isStolen)` | Somebody lost their passkey or app |
| `onCbxStaffNeeds($person, &$needs)` | What a person needs to work: a list of `Need` |
| `onBeforeCbxStaffSignIn($userId, &$isAllowed)`, `onAfterCbxStaffSignIn($userId)`, `onAfterCbxStaffSignOut($userId)` | An administration user signs in on the website's page Approvals (Magento). The first can refuse, for example outside your network |
| `onCbxPermissionsTabs(&$titles)` | Tabs of the screen: address => title |

`Rovexo\CbxCore\Framework\Errors\ValidationException` from a "before" event stops the change, and its message is shown.

## Change a rule

These decisions are small classes of their own. A store replaces one with a class at the same path under `CbxCustom\` in
`<customization>/src/`, usually as a subclass that changes one method:

| Class in `Rovexo\CbxCore\` | Decides |
|---|---|
| `Sales\Orders\ClassicStatusRules` | Which status changes of an order from the classic checkout need `payments:manage` |
| `Pricing\QuotePricing\QuoteFieldRules` | Which fields of a quote need `quotes:price` |
| `Customer\WebsiteGroupRule` | Who may give new customers a website group that has rights |
| `Sales\Approvals\Recipients\NameableAccounts` | Who can be named under Who handles what where the back office has users of its own (Magento) |
| `Access\Website\StaffPage` | Whether the staff may sign in on the website's page Approvals, and where their mails lead (Magento) |
| `Access\Website\StaffSession` | How long that sign-in lasts (`IDLE`) |
| `Customer\AccountSecurity\AccountLinks` | Who may link a customer to a website account of the staff |

## The screens and mails

Every part of the Permissions screen is a template of its own in `views/adminpermissions/tmpl/` and can be overridden alone in
`<customization>/templates/adminpermissions/`. The same holds for the pages people see: `welcome` (an invitation), `signinlink` (after a
reset) and `user/loginhelp.php` (asking for help). The sign-in of the staff on the website is
`staffsignin` with the parts `password`, `code`, `refused` and `bar`. The mails are of the types `staffinvitation` and `signinhelp`.
