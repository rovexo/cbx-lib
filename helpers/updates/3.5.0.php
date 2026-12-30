<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

// Create the MaxMind GeoIP database folder. File ops run suppressed with the outcome checked:
// on Magento 2 a PHP warning (mkdir race, path present as non-directory) becomes an exception via
// the framework's ErrorHandler and would freeze the whole update run.
$maxMindGeoIpFolder = KenedoPlatform::p()->getDirDataStore().'/private/maxmind/';
if (!is_dir($maxMindGeoIpFolder)) {
	@mkdir($maxMindGeoIpFolder, 0777, true);
	clearstatcache(true, $maxMindGeoIpFolder);
}

if (is_dir($maxMindGeoIpFolder)) {
	$maxMindGeoIpFolderInfoFile = $maxMindGeoIpFolder.'readme.txt';
	if (!is_file($maxMindGeoIpFolderInfoFile) || is_writable($maxMindGeoIpFolderInfoFile)) {
		$text = 'Copy the uncompressed MaxMind binary database files in this folder. Filename for GeoIp City is "GeoLite2-City.mmdb".';
		$written = @file_put_contents($maxMindGeoIpFolderInfoFile, $text);
		if ($written === false) {
			KLog::log('Update 3.5.0: Could not write '.$maxMindGeoIpFolderInfoFile, 'upgrade_errors');
		}
	}
}
else {
	KLog::log('Update 3.5.0: Could not create folder '.$maxMindGeoIpFolder, 'upgrade_errors');
}