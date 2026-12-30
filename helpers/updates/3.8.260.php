<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.260 - Webhooks customers and sales partners set up themselves (ConfigboxCustomerWebhooks).
 *
 *   A customer webhook is a row of #__configbox_webhooks like the store's own, so it shares the
 *   deliveries, the signing, the retries and the delivery pass. Three columns tell it apart:
 *
 *   - owner_cb_user_id  The person it belongs to and acts as (#__configbox_users.id). NULL = a store
 *                       webhook. Deleting the person deletes their webhooks (and, through the
 *                       deliveries' own FK, their delivery log).
 *   - with_partner      1 when it sees what a sales partner person sees (their customers' quotes and
 *                       orders), frozen when it is made - the same visibility as the key or the page
 *                       that made it. NULL on store webhooks.
 *   - paused_by         Who paused it: `auto` (repeated failures), `owner` (the customer), `store`
 *                       (staff - the customer cannot switch that back on). NULL while it runs.
 *
 * Idempotent: every column, key and constraint is guarded. All three columns are nullable - a store
 * webhook has none of them.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_webhooks')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'owner_cb_user_id') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD `owner_cb_user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `payload_format`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'with_partner') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD `with_partner` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `owner_cb_user_id`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'paused_by') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD `paused_by` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `paused_at`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists('#__configbox_webhooks', 'owner_cb_user_id') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD KEY `owner_cb_user_id` (`owner_cb_user_id`)");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableExists('#__configbox_users') && ConfigboxUpdateHelper::getFkConstraintName('#__configbox_webhooks', 'owner_cb_user_id') == '') {
		// An owner that is gone leaves nothing behind to deliver to.
		// (Never turned into a store webhook by clearing the owner - it is deleted.)
		$db->setQuery("DELETE w FROM `#__configbox_webhooks` AS w LEFT JOIN `#__configbox_users` AS u ON u.`id` = w.`owner_cb_user_id` WHERE w.`owner_cb_user_id` IS NOT NULL AND u.`id` IS NULL");
		$db->query();
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD CONSTRAINT `#__configbox_webhooks_fk_owner` FOREIGN KEY (`owner_cb_user_id`) REFERENCES `#__configbox_users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");
		$db->query();
	}

}

KLog::log('3.8.260: customer webhooks - owner, visibility and pause columns on the webhooks table.', 'info');
