<?php
/**
 * The first line of every update script: an older CBX must not run it.
 *
 * An older CBX runs every script in helpers/updates that is newer than its own. When its files are copied over the
 * ones of this version, the newer scripts are still there, and they would change the tables of the shop to what the
 * older CBX cannot read. So the request ends here, before anything is changed, and says what to do.
 *
 * It ends instead of throwing: the older CBX would note a failed update, and that note would hold back the next real
 * update as well.
 *
 * It is also seen for a moment by a shop whose new files were just copied by hand: PHP keeps files in memory for some
 * seconds (OPcache), so the older runner still meets the new scripts. Hence the first advice. This file runs under the older CBX, so it is written for old PHP and uses nothing of either version.
 */
// Cbx: started, whoever runs the script (a tool may run a single one). Updates: the runner itself.
if (class_exists('Rovexo\\CbxCore\\Cbx', false) || class_exists('Rovexo\\CbxCore\\Framework\\Updates\\Updates', false)) {
	return;
}

if (defined('ABSPATH')) {
	$cbxWayBack = 'On the server, delete the folder wp-content/plugins/configbox and copy the folder of the previous CBX there. Do not use "Delete" on the Plugins page: it removes all data of CBX. Your pictures, files and customization are in other folders and stay.';
}
elseif (defined('BP') && class_exists('Magento\\Framework\\App\\Bootstrap', false)) {
	$cbxWayBack = 'Delete the folder vendor/rovexo/cbx-lib and install the previous version with Composer: composer require rovexo/cbx-lib:<previous version> rovexo/cbx-magento:<previous version>. Your pictures, files and customization are in other folders and stay.';
}
else {
	$cbxWayBack = 'Delete everything in components/com_configbox except the folder data, which holds your pictures, files and customization. Then copy the files of the previous CBX there.';
}

$cbxWayBack = 'The files of two versions of CBX are mixed on this website, so CBX has stopped. Nothing was changed in the database by this. If the files were copied just now, wait a minute and load this page again. If this message stays, one of two things helps. To go back to the previous CBX: '.$cbxWayBack.' To go on with the newer CBX, install its package again.';

if (PHP_SAPI === 'cli') {
	fwrite(STDERR, $cbxWayBack."\n");
	exit(1);
}

if (!headers_sent()) {
	header('Content-Type: text/html; charset=utf-8', true, 503);
	header('Retry-After: 60');
}

echo '<p>'.htmlspecialchars($cbxWayBack, ENT_QUOTES, 'UTF-8').'</p>';
exit;
