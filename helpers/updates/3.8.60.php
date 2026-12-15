<?php
/**
 * The permission "Edit ConfigBox settings" (capability `settings`): nobody loses it on upgrade.
 *
 * Until now everybody who could open ConfigBox's back office could change its settings. From this
 * version on the Settings screen and the lists kept in it need a permission of their own
 * (ConfigboxBackOfficePermissions::SETTINGS). This script gives that permission, once, to everybody
 * who can manage ConfigBox at the moment it runs - so an upgrade changes nothing for anybody - and
 * leaves the regional sales managers out (they are denied it explicitly). From then on the site's
 * administrator decides, in the host's own permission screen.
 *
 * What "gives" means is the platform's business (InterfaceKenedoPlatform::
 * grantBackOfficeCapabilityToManagers()): on Joomla, a rule on the component's permissions for each
 * user group that has "Access Administration Interface" for ConfigBox; on WordPress, Magento and
 * standalone nothing yet - the capability is not mapped there and everybody has it.
 *
 * No schema change. Idempotent: the platform does nothing once the permission has been decided for
 * anybody. A platform that fails here must not block the updates that follow - the fallback for a
 * permission nobody ever decided is "as before" (see the Joomla platform's canBackOfficeUser()).
 *
 * @see ConfigboxBackOfficePermissions
 * @see docs/technical/com_configbox_backoffice_permissions.md
 */

defined('CB_VALID_ENTRY') or die();

try {

	$granted = (array) KenedoPlatform::p()->grantBackOfficeCapabilityToManagers(ConfigboxBackOfficePermissions::SETTINGS);

	if (count($granted)) {
		KLog::log('Update 3.8.60: the permission to edit the ConfigBox settings was given to: '.implode(', ', $granted).'.', 'upgrade_errors');
	}

}
catch (Throwable $e) {
	KLog::log('Update 3.8.60: the permission to edit the ConfigBox settings could not be handed out ('.$e->getMessage().'). Until somebody sets it, everybody who can manage ConfigBox keeps it.', 'warning');
}
