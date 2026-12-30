<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Store setting `b2b_show_gross` on #__configbox_config: show gross prices to customer groups in B2B mode
 * too. Off (0) keeps what B2B means today - net prices, tax added on top. On, every customer sees gross
 * prices; ConfigboxPrices::showNetPrices() reads it.
 *
 * Idempotent: guarded by tableFieldExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'b2b_show_gross') == false) {
	// varchar(1) like the table's other yes/no settings - the type Kenedo's boolean property declares.
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `b2b_show_gross` VARCHAR(1) NOT NULL DEFAULT '0'");
	$db->query();
}
