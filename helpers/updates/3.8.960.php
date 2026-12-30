<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * What a sales partner's refunded orders take back from its commission (Sales\Commission\RefundDeductions): one row per
 * refund, booked when the refund is recorded and the store has the setting `partner_refund_deduction` on. Refunds from
 * before have no row.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_commission_deduction') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_commission_deduction` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`order_id` INT UNSIGNED NOT NULL,
		`source` VARCHAR(16) NOT NULL,
		`reference` VARCHAR(64) NOT NULL,
		`deducted_on` DATE NOT NULL,
		`commission` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`overage` DECIMAL(20,4) NOT NULL DEFAULT 0,
		`created_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uniq_order_refund` (`order_id`, `source`, `reference`),
		CONSTRAINT `fk_cbx_commission_deduction_order` FOREIGN KEY (`order_id`) REFERENCES `#__cbx_order` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
