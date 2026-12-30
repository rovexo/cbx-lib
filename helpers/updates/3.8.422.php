<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.422 - the setting "Privacy policy page" (#__configbox_config_privacy.privacy_policy_source, ConfigboxPrivacyLinks):
 * which privacy policy the checkout, the AI assistant's notice and "Your data" link to -
 *
 *   site    the host site's own privacy page (KenedoPlatform::getPrivacyPolicyUrl(); WordPress has one)
 *   store   ConfigBox's privacy text (Store information, page privacypolicy)
 *   url     an address of the store's own (privacy_policy_url)
 *
 * Existing stores: `url` where they gave an address, else `site` where the host names a privacy page, else `store`.
 * Side-table column, so nullable (NULL reads as the same default).
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_privacy')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_privacy', 'privacy_policy_source') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_config_privacy` ADD `privacy_policy_source` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
		$db->query();
	}

	$platform = KenedoPlatform::p();
	$sitePage = method_exists($platform, 'getPrivacyPolicyUrl') ? trim((string) $platform->getPrivacyPolicyUrl()) : '';
	$default = ($sitePage !== '') ? 'site' : 'store';

	$db->setPreparedQuery("UPDATE `#__configbox_config_privacy` SET `privacy_policy_source` = IF(TRIM(COALESCE(`privacy_policy_url`, '')) <> '', 'url', :default) WHERE `privacy_policy_source` IS NULL",
		array('default' => $default));
	$db->query();
}
