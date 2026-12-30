<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// The frozen order snapshot must accept every value the live customer table can hold. The customer
// model declares custom_1..4 nullable and #__configbox_users matches, but the snapshot table
// (#__cbcheckout_order_users) kept the legacy TEXT NOT NULL - so freezing a guest's address, where
// custom_* is still NULL, died at checkout with a 1048 ("Column 'custom_1' cannot be null").
// Align the snapshot columns with their source. MODIFY to the same definition is a harmless no-op,
// so a re-run is safe with only the existence guard.
foreach (array('custom_1', 'custom_2', 'custom_3', 'custom_4') as $column) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_users', $column) == false) {
		continue;
	}

	// A site may have retyped one of these and keyed it to a table of its own (see 3.6.5, which leaves
	// such a column alone for the same reason). A TEXT column cannot hold a foreign key, so the MODIFY
	// would fail and freeze the updates - and the column is no longer the legacy TEXT NOT NULL this is
	// about anyway.
	$heldForeignKey = ConfigboxUpdateHelper::getFkConstraintName('#__cbcheckout_order_users', $column);
	if ($heldForeignKey !== '') {
		KLog::log('Update 3.8.2 skipped #__cbcheckout_order_users.'.$column.' - it holds the foreign key "'.$heldForeignKey.'", so a customization retyped it. The column keeps its current type.', 'error');
		continue;
	}

	$db->setQuery("ALTER TABLE `#__cbcheckout_order_users` MODIFY `".$column."` TEXT NULL");
	$db->query();

}
