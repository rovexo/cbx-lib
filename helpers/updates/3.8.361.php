<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.361 - the CBX Insights Hub moved to https://insights.cbx-configurator.com.
 *
 * Stores whose "Vendor endpoint URL" (#__configbox_config_ai.ai_vendor_relay_url) still holds the
 * old default, https://insights.rovexo.com exactly, are pointed at the new address. Any other value
 * is the store's own choice (a test hub, a proxy) and stays as it is. The column default follows,
 * so a row created later starts on the new address. The old address keeps serving the API, so a
 * store that skips this update loses nothing yet.
 *
 * Guarded; can run again (the second run finds nothing to change).
 *
 * (Numbered against every branch on 2026-12-18 - 3.8.360 is taken by the phone/segments branch.)
 */

$db = KenedoPlatform::getDb();

$oldUrl = 'https://insights.rovexo.com';
$newUrl = 'https://insights.cbx-configurator.com';

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_vendor_relay_url')) {

	$db->setPreparedQuery("UPDATE `#__configbox_config_ai` SET `ai_vendor_relay_url` = :new WHERE BINARY `ai_vendor_relay_url` = :old", array('new'=>$newUrl, 'old'=>$oldUrl));
	$db->query();
	$count = (int) $db->getAffectedRows();
	KLog::log($count.' vendor endpoint setting(s) moved from the old Insights Hub address to '.$newUrl.'.', 'upgrade');

	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ALTER `ai_vendor_relay_url` SET DEFAULT '".$db->getEscaped($newUrl)."'");
	$db->query();
}
