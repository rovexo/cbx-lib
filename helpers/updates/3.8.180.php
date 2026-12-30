<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * VAT for customers with a VAT ID follows the EU rules (ConfigboxTaxTreatment): every order and quote
 * records how it was taxed.
 *
 * tax_treatment - domestic | intra_eu_exempt | export_exempt | standard | exempt
 *   #__cbcheckout_order_records  set whenever the order's address is stored; NULL on orders placed before
 *                                this version - they keep the rule they were placed with, so their totals
 *                                and invoices never change
 *   #__cbx_quote, #__cbx_order   set when the document is frozen; copied from quote to order
 *
 * Idempotent: guarded by tableFieldExists.
 *
 * @see ConfigboxTaxTreatment
 * @see docs/technical/com_configbox_tax_treatment.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

$tables = array(
	'#__cbcheckout_order_records' => 'status',
	'#__cbx_quote' => 'tax_breakdown',
	'#__cbx_order' => 'tax_breakdown',
);

foreach ($tables as $table => $after) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'tax_treatment') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD COLUMN `tax_treatment` VARCHAR(32) NULL DEFAULT NULL AFTER `".$after."`");
		$db->query();
	}
}
