<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The vendor relay keeps the hub's id for every recommendation it delivered.
 *
 * The CBX Insights Hub now answers per item - stored (with its own id) or rejected (with a reason)
 * - instead of one count for the whole request. `hub_id` is that id: the link from a row here to
 * the same recommendation at the vendor, kept across later failed attempts. Rejected rows are
 * recorded with status 'rejected' in the existing VARCHAR(16) `status` column; no change needed.
 *
 * @see ConfigboxChatVendorRelayHelper::recordOutcome()
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_relays') == true
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendation_relays', 'hub_id') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_relays` ADD `hub_id` INT UNSIGNED NULL DEFAULT NULL AFTER `recommendation_id`");
	$db->query();

}
