<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Product transfer jobs now run in both directions.
 *
 * Export used to build its whole zip inside the request that asked for it and stream the result. That
 * is fine for one small product and a bad bet for anything else: a catalogue's worth of products,
 * their calculations and their images can take longer than the 60 seconds a CDN or reverse proxy in
 * front of the site will wait, and the operator gets a dead connection with no way to tell whether
 * anything happened.
 *
 * So export is polled, one product per request, exactly as import already was - which means an export
 * needs the same between-requests state an import needs. The existing table already holds all of it
 * (which products, which are done, where the package is, what went wrong); the only thing missing was
 * which direction the job is going.
 *
 * `direction` defaults to 'import' so every row written before this migration keeps its meaning.
 *
 * @see ConfigboxProductTransferJobHelper
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_product_import_jobs', 'direction') == false) {

	$db->setQuery("
	ALTER TABLE `#__configbox_product_import_jobs`
		ADD `direction` VARCHAR(10) NOT NULL DEFAULT 'import' AFTER `token`
	");

	$db->query();

}
