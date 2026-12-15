<?php

/**
 * The one class the Magento module (Rovexo_Cbx) instantiates; the lib bootstraps itself from here.
 */
class Rovexo_Cbx_KenedoLoader
{
	public function initKenedo() {
		require_once(__DIR__.'/external/kenedo/helpers/init.php');
		initKenedo();

		// Account security (second sign-in step, passkeys) is on where Magento's own sign-in is guarded:
		// the module's plugin after AccountManagement::authenticate(), registered in its etc/di.xml for
		// every area. A module without it (an older one) keeps the feature off - customers could otherwise
		// set up a second step that Magento's login form never asks for.
		if (class_exists('KenedoPlatformMagento2', false) && (class_exists('Rovexo\\Cbx\\Plugin\\Customer\\SecondSignInStep') || class_exists('Rovexo\\Configbox\\Plugin\\Customer\\SecondSignInStep'))) {
			KenedoPlatformMagento2::$signInGuardInstalled = true;
		}
	}

	/**
	 * @param \Magento\Framework\DB\Adapter\AdapterInterface $connection
	 */
	public function changeDbConnection($connection) {
		$db = KenedoPlatform::getDb();
		$db->changeConnection($connection);
	}

	public function applyUpdates() {
		ConfigboxUpdateHelper::applyUpdates();
	}
}

/**
 * The name before the rename (2026-12-15), for Magento checkouts still on the Rovexo_Configbox module
 * while the dev slots move over. Remove once no checkout uses it.
 *
 * @deprecated Use Rovexo_Cbx_KenedoLoader
 */
class Rovexo_Configbox_KenedoLoader extends Rovexo_Cbx_KenedoLoader
{
}
