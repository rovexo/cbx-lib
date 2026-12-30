<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

/**
 * Give `#__configbox_notifications`.`type` a default.
 *
 * The column is a leftover: nothing in the component reads or writes it, and it is not in the
 * notifications model's property definitions — so the INSERT the model builds never names it. It
 * is `NOT NULL` with no default, which on any server running `STRICT_TRANS_TABLES` (MySQL 8's
 * default) makes the insert fail outright with "Field 'type' doesn't have a default value".
 *
 * The effect was that a store could not create an order notification AT ALL — not from the admin's
 * New button, not from the API. Only stores whose notifications predate strict mode had any.
 *
 * Defaulting it is the conservative repair: an integrator whose own code still reads the column
 * keeps reading it, and the model's insert now succeeds.
 */
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_notifications', 'type') == true) {
	$db->setQuery("ALTER TABLE `#__configbox_notifications` MODIFY `type` VARCHAR(50) NOT NULL DEFAULT ''");
	$db->query();
}
