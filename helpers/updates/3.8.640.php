<?php
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.640 - "Days for delivery" (#__configbox_config.withdrawal_delivery_days): for goods the withdrawal period starts when
 * the customer receives them, which the store does not know. ConfigboxWithdrawal counts from the day the order is marked
 * as shipped, plus these days for the way to the customer (ConfigboxWithdrawal::getDeliveryDays()).
 *
 * Default 7: no law sets a number (the period runs from the actual receipt), so the allowance errs on the customer's side -
 * a few days more than a parcel usually takes, weekends and a cross-border delivery included. Existing stores get it too:
 * before, the button closed up to a delivery's days early.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-23: the highest was 3.8.610.)
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'withdrawal_delivery_days') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `withdrawal_delivery_days` SMALLINT UNSIGNED NOT NULL DEFAULT 7 AFTER `withdrawal_period_start`");
	$db->query();
}
