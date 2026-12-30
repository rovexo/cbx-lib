<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The advisor becomes two features with one configuration: the configuring assistant, and a
 * product-finding assistant on product list pages.
 *
 * They answer different questions. The existing advisor sits inside one product and helps get its
 * configuration right; the new one sits in front of the catalog and helps decide WHICH product,
 * then hands the visitor to that product's configurator or straight to the cart. A store may well
 * want one and not the other - a single-product store has no choice to advise on, and a store
 * whose catalog copy is thin would rather not have an assistant improvising about it - so the
 * switch is separate.
 *
 * Everything else is shared on purpose: the API key, the model, the persona, the house rules, the
 * rate limit and the journal all stay single settings. Two of each would be two things to keep in
 * step for no benefit anybody asked for.
 *
 * DEFAULT '0', including on installs that already run the advisor. The product list surface costs
 * money per conversation and talks about the whole catalog rather than one product, so it is an
 * explicit decision by the store owner - inheriting `ai_advisor_enabled` would switch on a
 * visitor-facing, billable feature on every existing install at update time.
 *
 * @see ConfigboxChatAdvisorHelper::isConfigured()      the per-surface gate this feeds
 * @see ConfigboxChatAdvisorHelper::getCatalogIndex()   what the new surface is briefed with
 * @see docs/technical/com_configbox_chat_advisor.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai') == true
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_catalog_advisor_enabled') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_catalog_advisor_enabled` VARCHAR(1) NOT NULL DEFAULT '0'");
	$db->query();

}
