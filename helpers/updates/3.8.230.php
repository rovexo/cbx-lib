<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.230 - Customer group discounts are sizes, never negative.
 *
 *   Martin: "10 means 10% discount. Negative numbers should not be allowed." The customer group form and
 *   the API refuse a negative discount from this version on (models/customergroups.php: min 0). A group
 *   saved before with a negative discount - the way the old code needed it to discount at all - gets the
 *   size of it: every negative discount_factor_N / discount_amount_N and discount_recurring_factor_N /
 *   discount_recurring_amount_N becomes its absolute value. ConfigboxCustomerGroupHelper::reduction()
 *   already read the value as a size, so what a customer pays does not change.
 *
 * Idempotent: a second run finds nothing below zero. Logged with the number of values changed.
 */

$db = KenedoPlatform::getDb();

$changed = 0;
$groups = array();

if (ConfigboxUpdateHelper::tableExists('#__configbox_groups')) {

	foreach (array('discount_factor_', 'discount_amount_', 'discount_recurring_factor_', 'discount_recurring_amount_') as $prefix) {

		for ($level = 1; $level <= 5; $level++) {

			$column = $prefix.$level;

			if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_groups', $column) == false) {
				continue;
			}

			$db->setQuery("SELECT `id` FROM `#__configbox_groups` WHERE `".$column."` < 0");
			$ids = (array) $db->loadResultList();

			if (!$ids) {
				continue;
			}

			$db->setQuery("UPDATE `#__configbox_groups` SET `".$column."` = ABS(`".$column."`) WHERE `".$column."` < 0");
			$db->query();

			$changed += count($ids);
			foreach ($ids as $id) {
				$groups[(int) $id] = true;
			}
		}
	}
}

KLog::log('3.8.230: negative customer group discounts made positive: '.$changed.' value(s) in '.count($groups).' group(s)'.($groups ? ' (ids '.implode(', ', array_keys($groups)).')' : '').'.', 'info');
