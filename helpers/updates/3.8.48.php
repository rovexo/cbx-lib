<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * A product's commission and overage share, different per customer group.
 *
 *    `cbx_product_group_rate` - one row per product and customer group. A sales partner whose company
 *    is in that group earns these percentages on the product in place of the product's own. Either
 *    percentage may be empty: the row then only overrides the other one.
 *
 * Where it ranks (Commerce2CommissionService::resolveRates()): this partner for this product, then
 * the product for the partner's customer group, then the product, the partner, the store.
 *
 * Both references cascade: a row means nothing without its product or its group.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_product_group_rate') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_product_group_rate` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`product_id` INT UNSIGNED NOT NULL,
		`group_id` INT UNSIGNED NOT NULL,
		`commission_percent` DECIMAL(5,2) NULL DEFAULT NULL,
		`overage_percent` DECIMAL(5,2) NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_product_group_rate` (`product_id`, `group_id`),
		KEY `idx_product_group_rate_group` (`group_id`),
		CONSTRAINT `fk_product_group_rate_product` FOREIGN KEY (`product_id`) REFERENCES `#__configbox_products` (`id`) ON DELETE CASCADE,
		CONSTRAINT `fk_product_group_rate_group` FOREIGN KEY (`group_id`) REFERENCES `#__configbox_groups` (`id`) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION);
	$db->query();

}
