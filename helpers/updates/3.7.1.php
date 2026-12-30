<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.7.1 — Repair product price-override columns that hold '' instead of '[]'.
 *
 * 3.1.0.2 added `baseprice_overrides` and `baseprice_recurring_overrides` as
 * `VARCHAR(1024) NOT NULL DEFAULT '[]'`, which was right. 3.6.5 then widened both to `TEXT` — and a
 * MySQL TEXT column CANNOT CARRY A DEFAULT, so the widening silently dropped it. From that release
 * on, any INSERT that omitted the column stored '' rather than '[]'.
 *
 * That is not cosmetic. `json_decode('')` answers NULL, and the pricing cache handed the result
 * straight to `count()` — a TypeError on PHP 8, raised from a RENDER path, where the component
 * catches Exception and so never sees an Error at all. The product-list page 500ed with nothing in
 * the ConfigBox error log to say why.
 *
 * The column value is normalised rather than the default restored, because TEXT still cannot have
 * one. ConfigboxCacheHelper now also coerces on read, so this repairs the data that coercion hides
 * rather than being the only thing standing between a bad row and a white page.
 *
 * Idempotent by construction: it only touches rows that are not already valid JSON, so a re-run
 * updates nothing.
 *
 * @see helpers/updates/3.1.0.2.php  added the columns, correctly, with a default
 * @see helpers/updates/3.6.5.php    widened them to TEXT and lost it
 */

$db = KenedoPlatform::getDb();

$columns = array('baseprice_overrides', 'baseprice_recurring_overrides');

foreach ($columns as $column) {

	// Guarded per column: a variant platform may be mid-way through its own schema history, and one
	// missing column must not stop the other being repaired.
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', $column) == false) {
		continue;
	}

	// NULL is included for the same reason: the column is NOT NULL here, but this component is shared
	// with the WordPress and Magento 2 builds, and a repair that assumes the stricter schema would
	// quietly skip the rows it exists to fix.
	$query = "
	UPDATE `#__configbox_products`
	SET `".$column."` = '[]'
	WHERE `".$column."` = '' OR `".$column."` IS NULL";

	$db->setQuery($query);
	$db->query();

}
