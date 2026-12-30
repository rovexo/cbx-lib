<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.1 — Rename the product column `baseimage` to `visualization_base_image`.
 *
 * The property is the base layer of the composite visualization image stack (it only applies when
 * `visualization_type` is 'composite'), and the old name said none of that. The property definition
 * in models/products.php, every reader, and the generated schemas/record stubs are renamed in the
 * same commit; this script brings the column along.
 *
 * CHANGE rather than RENAME COLUMN, because variant platforms still run MySQL/MariaDB versions
 * that predate RENAME COLUMN. The definition restated here is exactly what 3.6.5 left the column
 * as (VARCHAR(255) NOT NULL, no default).
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'baseimage') == true
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'visualization_base_image') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_products` CHANGE `baseimage` `visualization_base_image` VARCHAR(255) NOT NULL");
	$db->query();

}
