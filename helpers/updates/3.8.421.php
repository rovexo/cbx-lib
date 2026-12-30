<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.421 - #__cbx_legal_acceptance links to the exact texts accepted:
 *
 *   text_versions  JSON, text key => #__cbx_legal_text_version id (terms, privacy, withdrawal, withdrawalform) - the
 *                  versions the customer saw; NULL for acceptances from before 3.8.421 (their hash still proves which
 *                  text it was)
 *   privacy_url    the address of the privacy policy the checkout linked to when it was a page CBX does not keep
 *                  (the site's own page or an address the store gave) - CBX cannot keep versions of it; NULL otherwise
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'text_versions' => "TEXT NULL",
	'privacy_url'   => "VARCHAR(2048) NULL DEFAULT NULL",
);

$add = array();
foreach ($columns as $name => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_legal_acceptance', $name) == false) {
		$add[] = "ADD `".$name."` ".$definition;
	}
}
if ($add) {
	$db->setQuery("ALTER TABLE `#__cbx_legal_acceptance` ".implode(', ', $add));
	$db->query();
}
