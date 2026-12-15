<?php
defined('CB_VALID_ENTRY') or die();

/*
 * Fresh-install file/folder setup, complete at version 3.6.3.
 * Based on the 3.3.3.10 files script plus the file work the update scripts through 3.6.3
 * introduced (the MaxMind folder from 3.5.0).
 */

// Prepare new ones
$htaccessPublic = "allow from all

<IfModule mod_expires.c>
	ExpiresActive on
	ExpiresDefault \"access plus 1 years\"
</IfModule>

<IfModule mod_headers.c>
	Header set Cache-Control \"public\"
	Header always set Access-Control-Allow-Origin *
</IfModule>";

$htaccessPrivate = "deny from all";

$privateFolders = array(
	KenedoPlatform::p()->getDirDataCustomer().'/private',
	KenedoPlatform::p()->getDirDataStore().'/private',
);

$publicFolders = array(
	KenedoPlatform::p()->getDirAssets(),
	KenedoPlatform::p()->getDirDataCustomer().'/public',
	KenedoPlatform::p()->getDirDataStore().'/public',
);

// All file ops here run suppressed with the outcome checked afterwards: on Magento 2 the framework's
// ErrorHandler turns PHP warnings into exceptions, so an unsuppressed mkdir() hitting a race or a
// path that exists as a non-directory (e.g. a symlink) would abort the whole fresh install.
// Failures get logged instead of thrown - same effective behaviour as on the other platforms.

foreach ($privateFolders as $folder) {

	if (is_dir($folder) == false) {
		@mkdir($folder, 0775, true);
		clearstatcache(true, $folder);
	}

	if (is_dir($folder)) {
		$written = @file_put_contents($folder.'/.htaccess', $htaccessPrivate);
		if ($written === false) {
			KLog::log('Fresh install files step: Could not write '.$folder.'/.htaccess', 'upgrade_errors');
		}
	}
	else {
		KLog::log('Fresh install files step: Could not create folder '.$folder, 'upgrade_errors');
	}
}

foreach ($publicFolders as $folder) {

	if (is_dir($folder) == false) {
		@mkdir($folder, 0775, true);
		clearstatcache(true, $folder);
	}

	if (is_dir($folder)) {
		$written = @file_put_contents($folder.'/.htaccess', $htaccessPublic);
		if ($written === false) {
			KLog::log('Fresh install files step: Could not write '.$folder.'/.htaccess', 'upgrade_errors');
		}
	}
	else {
		KLog::log('Fresh install files step: Could not create folder '.$folder, 'upgrade_errors');
	}
}

$defaultImageDir = KenedoPlatform::p()->getDirDataStore().'/public/default_images';

// In case the default product image is not there, copy it from the system's image folder
if (!is_file($defaultImageDir.'/default_prod_image.jpg')) {
	$src = KenedoPlatform::p()->getDirAssets().'/images/default_prod_image.jpg';
	if (!is_dir($defaultImageDir)) {
		@mkdir($defaultImageDir, 0775, true);
		clearstatcache(true, $defaultImageDir);
	}
	if (is_file($src) && is_dir($defaultImageDir)) {
		$copied = @copy($src, $defaultImageDir.'/default_prod_image.jpg');
		if ($copied == false) {
			KLog::log('Fresh install files step: Could not copy default product image to '.$defaultImageDir, 'upgrade_errors');
		}
	}
	else {
		KLog::log('Fresh install files step: Skipped default product image (source or target folder missing).', 'upgrade_errors');
	}
}

// From update 3.5.0: the MaxMind GeoIP database folder with its readme.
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
			KLog::log('Fresh install files step: Could not write '.$maxMindGeoIpFolderInfoFile, 'upgrade_errors');
		}
	}
}
else {
	KLog::log('Fresh install files step: Could not create folder '.$maxMindGeoIpFolder, 'upgrade_errors');
}
