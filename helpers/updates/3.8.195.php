<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Currencies by id: documents and preferences.
 *
 * DOCUMENTS (cbx_quote, cbx_order, cbx_payment) reference their currency by id from now on, and keep the
 * frozen ISO code next to it:
 *   - `currency_id`   INT UNSIGNED NULL, FK to #__configbox_currencies ON DELETE RESTRICT - a currency a
 *                     document is in cannot be deleted (it can be disabled). NULL only for a legacy row
 *                     whose code no currency of the store has.
 *   - `currency_rate` DECIMAL(10,5) NULL (quote, order) - the currency's multiplicator against the base
 *                     currency when the document was made: amount in the document's currency = base
 *                     amount x rate. Backfilled 1 for documents in the base currency; NULL for a legacy
 *                     document in another currency, whose rate at the time nobody recorded.
 *   - `currency`      stays: the frozen ISO code. Never rewritten - a currency renamed later does not relabel
 *                     what a document says.
 * The backfill is ConfigboxDocumentCurrency::backfill() (also behind the setup checklist); rows it cannot
 * map are logged here and listed on the checklist.
 *
 * PREFERRED CURRENCY (all nullable; NULL = the store's default currency; FK ON DELETE SET NULL):
 *   - #__cbx_company.preferred_currency_id     a sales partner's or a direct customer's company
 *   - #__cbx_party.preferred_currency_id       a sales partner's end customer
 *   - #__configbox_users.preferred_currency_id a personal account without a company
 *
 * STORE SETTING #__configbox_config.customers_may_switch_currency (default 1): off, a signed-in account sees
 * its preferred currency only - the storefront's currency switcher no longer changes it.
 *
 * Idempotent: every column, key and constraint is guarded; the backfill touches rows without an id only.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_currencies') == false) {
	return;
}

// --- Documents --------------------------------------------------------------------------------------------
foreach (array('#__cbx_quote' => true, '#__cbx_order' => true, '#__cbx_payment' => false) as $table => $withRate) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'currency_id') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `currency_id` INT UNSIGNED NULL DEFAULT NULL AFTER `currency`");
		$db->query();
	}

	if ($withRate && ConfigboxUpdateHelper::tableFieldExists($table, 'currency_rate') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `currency_rate` DECIMAL(10,5) NULL DEFAULT NULL AFTER `currency_id`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists($table, 'idx_currency_id') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `idx_currency_id` (`currency_id`)");
		$db->query();
	}

	if (ConfigboxUpdateHelper::getFkConstraintName($table, 'currency_id') == '') {
		$db->setQuery("ALTER TABLE `".$table."` ADD FOREIGN KEY (`currency_id`) REFERENCES `#__configbox_currencies` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE");
		$db->query();
	}
}

// --- Preferred currency -----------------------------------------------------------------------------------
foreach (array('#__cbx_company', '#__cbx_party', '#__configbox_users') as $table) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'preferred_currency_id') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `preferred_currency_id` INT UNSIGNED NULL DEFAULT NULL");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists($table, 'idx_preferred_currency_id') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `idx_preferred_currency_id` (`preferred_currency_id`)");
		$db->query();
	}

	if (ConfigboxUpdateHelper::getFkConstraintName($table, 'preferred_currency_id') == '') {
		$db->setQuery("ALTER TABLE `".$table."` ADD FOREIGN KEY (`preferred_currency_id`) REFERENCES `#__configbox_currencies` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
		$db->query();
	}
}

// --- Store setting ------------------------------------------------------------------------------------------
if (ConfigboxUpdateHelper::tableExists('#__configbox_config') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'customers_may_switch_currency') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `customers_may_switch_currency` VARCHAR(1) NOT NULL DEFAULT '1'");
	$db->query();
}

// --- Backfill ------------------------------------------------------------------------------------------------
$result = ConfigboxDocumentCurrency::backfill();

foreach ($result['unmapped'] as $table => $codes) {
	foreach ($codes as $code => $count) {
		KLog::log('Update 3.8.195: '.$count.' row(s) of '.$table.' are in currency "'.$code.'", which the store has no currency for - their currency_id stays empty. Add the currency (Settings, Currencies) and run the setup checklist\'s currency check to map them.', 'upgrade_errors');
	}
}
