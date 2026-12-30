<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Rename the "product listing" concept to "product list" at the database level, to match the
 * code-side rename (controllers/views/models productlisting -> productlist, adminlistings -> adminlists).
 *
 * Object renames:
 *   TABLE  #__configbox_listings              -> #__configbox_lists
 *   TABLE  #__configbox_xref_listing_product  -> #__configbox_xref_list_product
 *   COL    xref.listing_id                     -> list_id      (+ unique key listing_id-product_id -> list_id-product_id)
 *   COL    config.continue_listing_id          -> continue_list_id
 *   COL    products.product_detail_panes_in_listings -> product_detail_panes_in_lists
 *
 * The two child tables carry InnoDB foreign keys that reference #__configbox_listings, so the FKs are
 * dropped first, the objects renamed, then the FKs recreated with names that match the new table names.
 *
 * Every step is guarded (tableExists / tableFieldExists / keyExists) so the whole script is idempotent -
 * re-running it (or running it after a partial failure) is safe.
 *
 * Finally, existing Joomla menu-item links are rewritten from view=productlisting to view=productlist and
 * listing_id= to list_id= so bookmarked/menu links keep resolving (a route alias covers the rest).
 */

$db = KenedoPlatform::getDb();

// --- 1. Drop the foreign keys that reference the listing objects (only if present) ------------------
//
// Foreign keys must be located by their COLUMN via getFkConstraintName() - keyExists() runs SHOW INDEX,
// which does NOT see FK constraint names (an FK's constraint name is not an index Key_name), and the
// constraint name also varies with the table prefix. getFkConstraintName() reads information_schema and
// returns the actual constraint name (or '') for the column, prefix-agnostically.

// config.continue_listing_id -> listings.id
$fkName = ConfigboxUpdateHelper::getFkConstraintName('#__configbox_config', ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'continue_listing_id') ? 'continue_listing_id' : 'continue_list_id');
if ($fkName !== '') {
	$db->setQuery("ALTER TABLE `#__configbox_config` DROP FOREIGN KEY `".$fkName."`");
	$db->query();
}

// xref.product_id -> products.id  and  xref.listing_id -> listings.id
// (drop from whichever table name currently exists - old on first run, new if partially migrated)
$xrefTable = ConfigboxUpdateHelper::tableExists('#__configbox_xref_listing_product') ? '#__configbox_xref_listing_product' : '#__configbox_xref_list_product';
$xrefListColumn = ConfigboxUpdateHelper::tableFieldExists($xrefTable, 'listing_id') ? 'listing_id' : 'list_id';
foreach (array('product_id', $xrefListColumn) as $fkColumn) {
	$fkName = ConfigboxUpdateHelper::getFkConstraintName($xrefTable, $fkColumn);
	if ($fkName !== '') {
		$db->setQuery("ALTER TABLE `".$xrefTable."` DROP FOREIGN KEY `".$fkName."`");
		$db->query();
	}
}

// --- 2. Rename the tables --------------------------------------------------------------------------
// No inbound-FK handling here: InnoDB carries constraints referencing a renamed table across to the
// new name, customization tables' FKs included. (The #__configbox_external_* constraint-removal policy
// applies only to the element/option/xref retirement - see 3.5.2 B0 and 3.5.3; the lists rename is not
// part of it.)

if (ConfigboxUpdateHelper::tableExists('#__configbox_listings') && ConfigboxUpdateHelper::tableExists('#__configbox_lists') == false) {
	$db->setQuery("RENAME TABLE `#__configbox_listings` TO `#__configbox_lists`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_xref_listing_product') && ConfigboxUpdateHelper::tableExists('#__configbox_xref_list_product') == false) {
	$db->setQuery("RENAME TABLE `#__configbox_xref_listing_product` TO `#__configbox_xref_list_product`");
	$db->query();
}

// --- 3. Rename the columns -------------------------------------------------------------------------

// xref.listing_id -> list_id  (int unsigned NULL)
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_xref_list_product', 'listing_id') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_xref_list_product', 'list_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_xref_list_product` CHANGE `listing_id` `list_id` INT UNSIGNED NULL DEFAULT NULL");
	$db->query();
}

// config.continue_listing_id -> continue_list_id  (int unsigned NULL)
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'continue_listing_id') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'continue_list_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` CHANGE `continue_listing_id` `continue_list_id` INT UNSIGNED NULL DEFAULT NULL");
	$db->query();
}

// products.product_detail_panes_in_listings -> product_detail_panes_in_lists  (varchar(1) NOT NULL DEFAULT '0')
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'product_detail_panes_in_listings') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'product_detail_panes_in_lists') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_products` CHANGE `product_detail_panes_in_listings` `product_detail_panes_in_lists` VARCHAR(1) NOT NULL DEFAULT '0'");
	$db->query();
}

// --- 4. Rename the composite unique key on the xref table ------------------------------------------

if (ConfigboxUpdateHelper::keyExists('#__configbox_xref_list_product', 'listing_id-product_id') && ConfigboxUpdateHelper::keyExists('#__configbox_xref_list_product', 'list_id-product_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_xref_list_product` DROP INDEX `listing_id-product_id`, ADD UNIQUE `list_id-product_id` (`list_id`, `product_id`)");
	$db->query();
}

// --- 5. Recreate the foreign keys ------------------------------------------------------------------
//
// Guard each FK by its COLUMN via getFkConstraintName() (returns '' when the column has no FK). Do NOT
// guard with keyExists() on a constraint name: keyExists() runs SHOW INDEX and cannot see FK constraint
// names, so it always reports the FK as absent and the ADD then throws "Duplicate foreign key constraint
// name". Let MySQL auto-name the constraints (as the fresh-install schema and the other config FKs do)
// rather than hardcoding a prefixed name.

// xref.product_id -> products.id  (ON DELETE CASCADE ON UPDATE CASCADE)
if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_xref_list_product', 'product_id') === '') {
	$db->setQuery("ALTER TABLE `#__configbox_xref_list_product` ADD CONSTRAINT FOREIGN KEY (`product_id`) REFERENCES `#__configbox_products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");
	$db->query();
}

// xref.list_id -> lists.id  (ON DELETE CASCADE ON UPDATE CASCADE)
if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_xref_list_product', 'list_id') === '') {
	$db->setQuery("ALTER TABLE `#__configbox_xref_list_product` ADD CONSTRAINT FOREIGN KEY (`list_id`) REFERENCES `#__configbox_lists` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");
	$db->query();
}

// config.continue_list_id -> lists.id  (ON DELETE SET NULL ON UPDATE CASCADE)
if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_config', 'continue_list_id') === '') {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD CONSTRAINT FOREIGN KEY (`continue_list_id`) REFERENCES `#__configbox_lists` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
	$db->query();
}

// --- 6. Rewrite existing Joomla menu-item links to the new view/param names ------------------------
// (Only on Joomla; the #__menu table is Joomla-specific. A route alias covers non-menu/bookmarked links.)

if (ConfigboxUpdateHelper::tableExists('#__menu')) {
	$db->setQuery("
		UPDATE `#__menu`
		SET `link` = REPLACE(REPLACE(`link`, 'view=productlisting', 'view=productlist'), 'listing_id=', 'list_id=')
		WHERE `link` LIKE '%option=com_configbox%'
		  AND (`link` LIKE '%view=productlisting%' OR `link` LIKE '%listing_id=%')
	");
	$db->query();
}
