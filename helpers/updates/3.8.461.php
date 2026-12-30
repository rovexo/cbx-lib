<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.461 - the setting "Assistant may help in the checkout" (#__configbox_config_ai.ai_may_assist_checkout,
 * ConfigboxChatCheckoutHelper): the storefront assistant in the Commerce checkout and on the quote request.
 *
 * On by default like the permissions beside it. It matters only where the store runs the assistant at all; the terms and
 * the order button stay with the visitor either way. Side-table column, so nullable (NULL reads as on).
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_may_assist_checkout') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_may_assist_checkout` VARCHAR(1) NULL DEFAULT '1'");
	$db->query();
}
