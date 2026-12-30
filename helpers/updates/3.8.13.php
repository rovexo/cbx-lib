<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.13 — the vendor relay: a shop can send its vendor-stakeholder recommendations home.
 *
 * The backlog's `vendor` items are, by definition, addressed to the software vendor - feature
 * proposals and capability gaps, each backed by real visitors' words. Until now they reached the
 * vendor only if a shop owner pressed "Write an email about these". The relay sends them to the
 * vendor's collection endpoint automatically after each analysis sweep — **strictly opt-in**
 * (`ai_vendor_relay` defaults to '0'): the payload quotes visitor conversations verbatim, and
 * that never leaves an install without the operator's explicit say-so.
 *
 * `relayed_at` on the recommendation is the transmission watermark: NULL = never sent, older
 * than `updated_at` = changed since last send. Both states make the next relay run pick it up.
 *
 * (Numbered against every live branch on 2026-08-15 - 3.8.12, this branch, was the highest
 * anywhere. Check again at landing time.)
 *
 * @see ConfigboxChatVendorRelayHelper
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_vendor_relay') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_ai`
		ADD `ai_vendor_relay` VARCHAR(1) NOT NULL DEFAULT '0',
		ADD `ai_vendor_relay_url` VARCHAR(255) NOT NULL DEFAULT 'https://insights.rovexo.com'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendations', 'relayed_at') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendations` ADD `relayed_at` DATETIME NULL DEFAULT NULL");
	$db->query();
}
