<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.425 - "Products are made to the customer's specification" (#__configbox_config.made_to_spec_default) defaults to
 * yes for a new store: a configurator store makes what its customers configure (Martin, compliance boards, 21 Dec 2026).
 *
 * The column's default becomes 1. A store that is running already keeps what it has (its products' withdrawal must not
 * change overnight); a fresh install - whose update scripts run before its first setup is done (system variable
 * post_install_done) - starts with yes.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'made_to_spec_default')) {

	$db->setQuery("ALTER TABLE `#__configbox_config` ALTER `made_to_spec_default` SET DEFAULT 1");
	$db->query();

	if (ConfigboxSystemVars::getVar('post_install_done') != '1') {
		$db->setQuery("UPDATE `#__configbox_config` SET `made_to_spec_default` = 1");
		$db->query();
	}
}
