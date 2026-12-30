<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The Joomla admin menu says "CBX", not "ConfigBox".
 *
 * The product was renamed to CBX in 2026-08; the docs and the guide followed, the host menu entry
 * did not. A store admin told to "open CBX" scans Joomla's Components menu, reads "ConfigBox", and
 * has to guess they are the same thing — on the very first step of the Admin Guide.
 *
 * The manifest's <name> is what a FRESH install writes into #__extensions, so that is changed
 * alongside this script. Existing installs already have the row, and a manifest is not replayed on
 * update, so the label only moves if something updates the row: this.
 *
 * JOOMLA ONLY. #__extensions is a Joomla core table; the same script runs on WordPress and
 * Magento, where it does not exist. The guard is the established pattern here (see 2.4.0.php).
 *
 * Deliberately NOT touched:
 *   - `element` / `option` (com_configbox) and every other identifier. The 2026-08 rename covered
 *     prose only; renaming the option would break every stored URL, menu item and bookmark.
 *   - #__menu rows an admin created themselves. Their title is the admin's own wording, and
 *     overwriting a hand-typed menu item is not this script's business.
 */

defined('CB_VALID_ENTRY') or die();

if (KenedoPlatform::getName() !== 'joomla') {
	return;
}

$db = KenedoPlatform::getDb();

// Idempotent by construction: the WHERE clause stops matching once the name is CBX, so a re-run
// after a partial failure — or after someone did it by hand — is a no-op rather than an error.
$db->setQuery("
	UPDATE `#__extensions`
	SET `name` = 'CBX'
	WHERE `element` = 'com_configbox'
	  AND `type` = 'component'
	  AND `name` = 'ConfigBox'
");
$db->query();

// The Components menu reads #__extensions, but Joomla also seeds an admin menu row at install time
// on some versions. Move it only where it still carries the old product name verbatim, so an admin
// who renamed it keeps their wording.
$db->setQuery("
	UPDATE `#__menu`
	SET `title` = 'CBX'
	WHERE `link` = 'index.php?option=com_configbox'
	  AND `client_id` = 1
	  AND `title` = 'ConfigBox'
");
$db->query();
