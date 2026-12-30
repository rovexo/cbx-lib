<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Commerce 2: sales partners, quotes priced on request, and what an agent needs to buy.
 *
 * Three things, one script, because they reference each other:
 *
 * 1. SALES PARTNERS. An external sales company registers, the store approves it, and from then on its
 *    people raise quotes and orders FOR customers they manage (parties without a login of their own).
 *    `cbx_sales_partner` is the company's standing with the store - one row per organization party.
 *    Who belongs to the company stays where it already is: `cbx_party_relationship` (works_at).
 *    Whose customer a party is stays where it already is too: `cbx_party.owner_agent_party_id`, which
 *    from now on names the ORGANIZATION, so every member of the company sees the same customers.
 *
 * 2. PRICING ON REQUEST. A quote is either priced by the calculation the moment it is raised, or it
 *    is a request: the frozen lines are there, the figures are withheld, and somebody at the store
 *    releases them (changing them first if they want). `pricing_mode` records which it was;
 *    `released_at` / `released_by_user_id` record the release.
 *
 * 3. WHAT PROCUREMENT CARRIES. The buyer's own reference (a PO number) and a note, on the quote and on
 *    the order, and an idempotency ledger so a retried "place the order" places one order.
 *
 * Every block is guarded: there is no transaction around an update script.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

$tableTail = ") ENGINE=InnoDB DEFAULT CHARSET=".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE=".ConfigboxUpdateHelper::TARGET_COLLATION;

// Commerce 2 itself arrives with 3.6.0. On an install where that never ran there is nothing to extend.
if (ConfigboxUpdateHelper::tableExists('#__cbx_party') == false) {
	return;
}

// ---------------------------------------------------------------------------------------------
// 1. Sales partners
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_sales_partner` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`party_id` INT UNSIGNED NOT NULL,
		`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
		`customer_group_id` INT UNSIGNED NULL DEFAULT NULL,
		`pricing_mode` VARCHAR(16) NOT NULL DEFAULT 'inherit',
		`may_place_orders` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`customer_disclosure` VARCHAR(16) NOT NULL DEFAULT 'inherit',
		`application_note` TEXT NULL,
		`decision_note` TEXT NULL,
		`applied_at` DATETIME NULL DEFAULT NULL,
		`decided_at` DATETIME NULL DEFAULT NULL,
		`decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_sales_partner_party` (`party_id`),
		KEY `idx_sales_partner_status` (`status`),
		CONSTRAINT `fk_sales_partner_party` FOREIGN KEY (`party_id`) REFERENCES `#__cbx_party` (`id`) ON DELETE CASCADE
	".$tableTail);
	$db->query();

}

// The table may predate the column (it was added while this version was still in development).
if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', 'customer_disclosure') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` ADD `customer_disclosure` VARCHAR(16) NOT NULL DEFAULT 'inherit' AFTER `may_place_orders`");
	$db->query();
}

// ---------------------------------------------------------------------------------------------
// 2. Quotes: pricing on request, the buyer's reference and note
// ---------------------------------------------------------------------------------------------

$quoteColumns = array(
	'pricing_mode'        => "ADD `pricing_mode` VARCHAR(16) NOT NULL DEFAULT 'auto' AFTER `status`",
	'released_at'         => "ADD `released_at` DATETIME NULL DEFAULT NULL AFTER `pricing_mode`",
	'released_by_user_id' => "ADD `released_by_user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `released_at`",
	'customer_reference'  => "ADD `customer_reference` VARCHAR(255) NULL DEFAULT NULL AFTER `released_by_user_id`",
	'buyer_note'          => "ADD `buyer_note` TEXT NULL AFTER `customer_reference`",
	// A sales partner raised it without naming the customer it is for (where the store allows that).
	'customer_undisclosed' => "ADD `customer_undisclosed` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `buyer_note`",
);

$missing = array();

foreach ($quoteColumns as $column => $ddl) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', $column) == false) {
		$missing[] = $ddl;
	}
}

// One ALTER for the table, not one per column.
if ($missing) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ".implode(', ', $missing));
	$db->query();
}

// ---------------------------------------------------------------------------------------------
// 3. Orders: the buyer's reference and note
// ---------------------------------------------------------------------------------------------

$orderColumns = array(
	'customer_reference' => "ADD `customer_reference` VARCHAR(255) NULL DEFAULT NULL AFTER `status`",
	'buyer_note'         => "ADD `buyer_note` TEXT NULL AFTER `customer_reference`",
	'customer_undisclosed' => "ADD `customer_undisclosed` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `buyer_note`",
);

$missing = array();

foreach ($orderColumns as $column => $ddl) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', $column) == false) {
		$missing[] = $ddl;
	}
}

if ($missing) {
	$db->setQuery("ALTER TABLE `#__cbx_order` ".implode(', ', $missing));
	$db->query();
}

// ---------------------------------------------------------------------------------------------
// 4. The idempotency ledger
//
// A caller that did not hear back retries. For "request a quote" or "place the order" a retry must
// answer what the first call answered, not do it again. `scope_key` is a hash of who called, which
// operation, and the key they chose; `result` is what they were told.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_idempotency_keys') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_idempotency_keys` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`scope_key` CHAR(64) NOT NULL,
		`operation` VARCHAR(60) NOT NULL DEFAULT '',
		`result` LONGTEXT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_idempotency_scope_key` (`scope_key`),
		KEY `idx_idempotency_created` (`created_at`)
	".$tableTail);
	$db->query();

}

// ---------------------------------------------------------------------------------------------
// 5. The company's profile on the partner record
//
// What a company says about itself when it applies lives on its sales-partner row, as ordinary Kenedo
// properties - so which of them the application asks for (and which are required) is a setting, and a
// customization adds a field of its own by adding a property and a column. The organization PARTY
// keeps a copy of the four it has always had (name, e-mail, phone, tax id): documents read the party.
// ---------------------------------------------------------------------------------------------

$partnerColumns = array(
	'company_name'        => "ADD `company_name` VARCHAR(255) NOT NULL DEFAULT '' AFTER `party_id`",
	'company_email'       => "ADD `company_email` VARCHAR(255) NULL DEFAULT NULL AFTER `company_name`",
	'company_phone'       => "ADD `company_phone` VARCHAR(60) NULL DEFAULT NULL AFTER `company_email`",
	'website'             => "ADD `website` VARCHAR(255) NULL DEFAULT NULL AFTER `company_phone`",
	'tax_id'              => "ADD `tax_id` VARCHAR(60) NULL DEFAULT NULL AFTER `website`",
	'registration_number' => "ADD `registration_number` VARCHAR(60) NULL DEFAULT NULL AFTER `tax_id`",
	'address_line1'       => "ADD `address_line1` VARCHAR(255) NULL DEFAULT NULL AFTER `registration_number`",
	'address_line2'       => "ADD `address_line2` VARCHAR(255) NULL DEFAULT NULL AFTER `address_line1`",
	'postal_code'         => "ADD `postal_code` VARCHAR(20) NULL DEFAULT NULL AFTER `address_line2`",
	'city'                => "ADD `city` VARCHAR(120) NULL DEFAULT NULL AFTER `postal_code`",
	'country_code'        => "ADD `country_code` CHAR(2) NULL DEFAULT NULL AFTER `city`",
	'contact_name'        => "ADD `contact_name` VARCHAR(255) NULL DEFAULT NULL AFTER `country_code`",
	'contact_role'        => "ADD `contact_role` VARCHAR(120) NULL DEFAULT NULL AFTER `contact_name`",
	'sales_region'        => "ADD `sales_region` VARCHAR(255) NULL DEFAULT NULL AFTER `contact_role`",
	// What the partner earns: a share of what it sells, and a share of what it sells ABOVE the
	// store's price. NULL = whatever the product or the store says.
	'commission_percent'  => "ADD `commission_percent` DECIMAL(5,2) NULL DEFAULT NULL AFTER `customer_disclosure`",
	'overage_percent'     => "ADD `overage_percent` DECIMAL(5,2) NULL DEFAULT NULL AFTER `commission_percent`",
	'welcome_sent_at'     => "ADD `welcome_sent_at` DATETIME NULL DEFAULT NULL AFTER `decided_by_user_id`",
);

$missing = array();
$hadCompanyName = ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', 'company_name');

foreach ($partnerColumns as $column => $ddl) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', $column) == false) {
		$missing[] = $ddl;
	}
}

if ($missing) {
	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` ".implode(', ', $missing));
	$db->query();
}

// Rows from before the profile moved here: take what the party holds.
if ($hadCompanyName == false) {
	$db->setQuery("UPDATE `#__cbx_sales_partner` AS sp JOIN `#__cbx_party` AS p ON p.`id` = sp.`party_id`
		SET sp.`company_name` = p.`display_name`, sp.`company_email` = p.`email`, sp.`company_phone` = p.`phone`, sp.`tax_id` = p.`tax_id`
		WHERE sp.`company_name` = ''");
	$db->query();
}

// ---------------------------------------------------------------------------------------------
// 6. Commission and overage
//
// Four places a percentage can be set, the most specific one winning: this partner for this product,
// the product, the partner, the store. The rates that applied are frozen onto each document line
// together with the amounts, so changing a rate later does not rewrite what was agreed.
// ---------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner_product') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_sales_partner_product` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`sales_partner_id` INT UNSIGNED NOT NULL,
		`product_id` INT UNSIGNED NOT NULL,
		`commission_percent` DECIMAL(5,2) NULL DEFAULT NULL,
		`overage_percent` DECIMAL(5,2) NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uq_sales_partner_product` (`sales_partner_id`, `product_id`),
		KEY `idx_sales_partner_product_product` (`product_id`),
		CONSTRAINT `fk_sales_partner_product_partner` FOREIGN KEY (`sales_partner_id`) REFERENCES `#__cbx_sales_partner` (`id`) ON DELETE CASCADE
	".$tableTail);
	$db->query();

}

$productColumns = array(
	'partner_commission_percent' => "ADD `partner_commission_percent` DECIMAL(5,2) NULL DEFAULT NULL",
	'partner_overage_percent'    => "ADD `partner_overage_percent` DECIMAL(5,2) NULL DEFAULT NULL",
);

$missing = array();

foreach ($productColumns as $column => $ddl) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', $column) == false) {
		$missing[] = $ddl;
	}
}

if ($missing) {
	$db->setQuery("ALTER TABLE `#__configbox_products` ".implode(', ', $missing));
	$db->query();
}

// The document: whose it is, and what the partner earns on it. (`commission_pct` has been there since
// 3.6.0 - from now on it is the effective percentage over the whole document.)
$documentColumns = array(
	'sales_partner_id'  => "ADD `sales_partner_id` INT UNSIGNED NULL DEFAULT NULL",
	'commission_total'  => "ADD `commission_total` DECIMAL(20,4) NULL DEFAULT NULL",
	'overage_total'     => "ADD `overage_total` DECIMAL(20,4) NULL DEFAULT NULL",
	'partner_total_net' => "ADD `partner_total_net` DECIMAL(20,4) NULL DEFAULT NULL",
);

// The line: the two frozen rates, the price the partner sells at, and the two amounts.
$lineColumns = array(
	'commission_pct'         => "ADD `commission_pct` DECIMAL(5,2) NULL DEFAULT NULL",
	'commission_amount'      => "ADD `commission_amount` DECIMAL(20,4) NULL DEFAULT NULL",
	'overage_pct'            => "ADD `overage_pct` DECIMAL(5,2) NULL DEFAULT NULL",
	'partner_unit_price_net' => "ADD `partner_unit_price_net` DECIMAL(20,4) NULL DEFAULT NULL",
	'overage_amount'         => "ADD `overage_amount` DECIMAL(20,4) NULL DEFAULT NULL",
);

foreach (array('#__cbx_quote' => $documentColumns, '#__cbx_order' => $documentColumns, '#__cbx_quote_line' => $lineColumns, '#__cbx_order_line' => $lineColumns) as $table => $columns) {

	$missing = array();

	foreach ($columns as $column => $ddl) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$missing[] = $ddl;
		}
	}

	if ($missing) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $missing));
		$db->query();
	}

	if (isset($columns['sales_partner_id']) && ConfigboxUpdateHelper::keyExists($table, 'idx_sales_partner') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `idx_sales_partner` (`sales_partner_id`)");
		$db->query();
	}

}
