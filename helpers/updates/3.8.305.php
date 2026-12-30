<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.305 - A text box can be the quantity ordered.
 *
 *   Martin: "Quantity breaks can't use the basket quantity: no question type drives the cart
 *   quantity, so calculations can't see it. Build it properly."
 *
 *   One switch on the questions: `drives_cart_quantity` ("The number entered is the quantity
 *   ordered"). On a text box with whole numbers, what the buyer types IS the cart line's quantity
 *   (ConfigboxQuestion::providesCartQuantity(), implemented by ConfigboxQuestionTextbox), so a
 *   calculation reads the quantity like any other entry - a price table by quantity, a formula -
 *   and the cart's quantity field changes the entry (and so the price) through the engine.
 *
 *   VARCHAR(1) NOT NULL DEFAULT '0' like the other switches of the base table (validate,
 *   prefill_on_init): every question has the column, and off is the old behaviour.
 *
 * Idempotent: guarded with tableFieldExists.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_questions', 'drives_cart_quantity') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_questions` ADD COLUMN `drives_cart_quantity` VARCHAR(1) NOT NULL DEFAULT '0'");
	$db->query();
}
