<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.331 - the neutral default product picture.
 *
 * Products without a picture of their own showed a crossed-out camera. A store that still has that picture
 * gets the new one (a plain box, transparent around it, so it sits on light and dark pages alike). A store
 * that uploaded its own is left alone - and since an upload takes the same file name, it is told by the
 * file's content, not by the setting: the camera has only ever shipped as this one file. The old file stays
 * where it is, pages and search engines may still point at it.
 */

$db = KenedoPlatform::getDb();

$db->setQuery("SELECT `defaultprodimage` FROM `#__configbox_config` WHERE `id` = 1");

if ($db->loadResult() === 'default_prod_image.jpg') {

	$dir = KenedoPlatform::p()->getDirDataStore().'/public/default_images';
	$inUse = $dir.'/default_prod_image.jpg';
	$new = KenedoPlatform::p()->getDirAssets().'/images/default_prod_image.png';

	if (is_file($inUse) == false || md5_file($inUse) === '88543e07413cece6aa24fc026af656cf') {

		if (is_dir($dir) == false) {
			@mkdir($dir, 0775, true);
		}

		// Without the new file in place the setting stays as it is: an old picture beats a missing one
		if (@copy($new, $dir.'/default_prod_image.png')) {
			$db->setQuery("UPDATE `#__configbox_config` SET `defaultprodimage` = 'default_prod_image.png' WHERE `id` = 1");
			$db->query();
			ConfigboxCacheHelper::purgeCache();
		}
		else {
			KLog::log('Update 3.8.331: Could not copy the new default product picture to '.$dir.'. The store keeps the one it has.', 'upgrade_errors');
		}

	}

}
