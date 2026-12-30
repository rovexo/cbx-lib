<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.400 - the legal checkout layer's settings (#__configbox_config), and the newsletter preset gone:
 *
 *   legal_acceptance_required   the Commerce checkout asks the customer to accept the terms, the privacy notice and
 *                               the withdrawal policy with a checkbox of its own (checked again on the server) - on
 *   withdrawal_enabled          the customer area offers "Withdraw from the contract" for a consumer's order - on
 *   withdrawal_period_days      how long that is offered - 14 days
 *   withdrawal_period_start     from when: 'delivery' (the order's dispatch; before it the period has not started) or 'order'
 *   made_to_spec_default        whether a product counts as made to the customer's specification unless it says
 *                               otherwise (no right of withdrawal, Art. 16(c) CRD) - off
 *   checkout_delivery_costs     what the checkout says about delivery costs: 'included' (the total is all the customer
 *                               pays) or 'extra' (plus delivery costs, with a link to the delivery information) - included
 *
 * newsletter_preset ("Preselect newsletter opt-in") is dropped: a consent may never be ticked in advance.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'legal_acceptance_required' => "TINYINT UNSIGNED NOT NULL DEFAULT 1",
	'withdrawal_enabled'        => "TINYINT UNSIGNED NOT NULL DEFAULT 1",
	'withdrawal_period_days'    => "SMALLINT UNSIGNED NOT NULL DEFAULT 14",
	'withdrawal_period_start'   => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'delivery'",
	'made_to_spec_default'      => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
	'checkout_delivery_costs'   => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'included'",
);

$add = array();
foreach ($columns as $name => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', $name) == false) {
		$add[] = "ADD `".$name."` ".$definition;
	}
}
if ($add) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ".implode(', ', $add));
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'newsletter_preset')) {
	$db->setQuery("ALTER TABLE `#__configbox_config` DROP `newsletter_preset`");
	$db->query();
}
