<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.428 - the EU VAT rate table's shipped rows no longer carry research notes ("medium confidence: ..."). The note
 * is shown to the store in Settings - EU VAT rates; how sure the shipped parking rates are is documented in
 * helpers/data/eu_vat_rates.php instead.
 *
 * Only rows still shipped with ConfigBox (is_seed = 1) are touched; a row the store changed is its own.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_eu_vat_rate')) {
	$db->setQuery("UPDATE `#__cbx_eu_vat_rate` SET `note` = NULL WHERE `is_seed` = 1 AND `note` LIKE 'medium confidence%'");
	$db->query();
}
