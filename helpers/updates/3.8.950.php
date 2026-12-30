<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.950 - permissions by area (Rovexo\CbxCore\Access\Permissions) take the place of the old ones in the host's roles.
 *
 * Every role that could open CBX gets the areas of the everyday work on "manage"; the settings, the decisions about
 * requests and the prices of quotes only if it had the matching permission. A store that sells with the classic checkout
 * takes orders and payments from the permissions that one had, and a no stays a no. Connections, system, PHP code and the export
 * of personal data are the full administrators' until they give them to somebody.
 *
 * A new installation gets the ready-made roles as well. An existing store is offered them on the screen Permissions.
 *
 * Runs on hosts that keep the rights of roles (convertStaffRights()). Can run again: it converts once.
 */

use Rovexo\CbxCore\Access\ReadyRoles;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Updates\FreshInstall;

$platform = KenedoPlatform::p();

if (method_exists($platform, 'convertStaffRights') && ConfigboxSystemVars::getVar('staff_rights_converted') !== '1') {

	$isNew = ((string) ConfigboxSystemVars::getVar(FreshInstall::VARIABLE) !== '');

	$given = $platform->convertStaffRights(
		ConfigboxCommerce2Settings::get('manager_may_requests', '1') !== '0',
		ConfigboxCommerce2Settings::get('manager_may_release_prices', '1') !== '0',
		$isNew || ConfigboxCommerce2Settings::isEnabled()
	);

	foreach ($given as $title => $permissions) {
		KLog::log('Permissions: the role "'.$title.'" was given '.implode(', ', $permissions).'.', 'upgrade');
	}

	if ($isNew) {
		Cbx::get(ReadyRoles::class)->makeMissing();
	}
	else {
		// The dashboard tells the administrators what changed until somebody has read it
		ConfigboxSystemVars::setVar('permissions_notice', '1');
	}

	ConfigboxSystemVars::setVar('staff_rights_converted', '1');
}
