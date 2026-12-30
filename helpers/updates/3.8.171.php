<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.171 - the webhooks' payload format column is `payload_format`, not `format`.
 *
 * Joomla's system plugin overwrites the request's `format` on every admin form post, so a field of
 * that name could never be saved from the webhook form. 3.8.161 now creates the column under its new
 * name, but every site that ran 3.8.161 before that change (it had landed) has `format` - and an
 * applied script never runs again. This repeats 3.8.161's guarded rename for them; on a site where
 * 3.8.161 already made `payload_format` it does nothing.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_webhooks') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'payload_format') == false) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'format')) {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` CHANGE `format` `payload_format` VARCHAR(16) NOT NULL DEFAULT 'cbx'");
	}
	else {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD `payload_format` VARCHAR(16) NOT NULL DEFAULT 'cbx'");
	}
	$db->query();
}
