<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.472 - what came out of a conversation with the assistant.
 *
 *   #__configbox_chat_conversation_documents   the quote or the order a conversation's cart line went into, one row
 *                                              per document (ConfigboxChatOutcomeHelper). Goes with the conversation
 *                                              and with the document.
 *   chat_conversations.in_cart_at              when the conversation's line entered the cart, whoever pressed the
 *                                              button (`added_to_cart` says the assistant did it)
 *
 * Kept from now on. Of older conversations only what a closed cart still says is filled in. Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'in_cart_at') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `in_cart_at` DATETIME NULL DEFAULT NULL AFTER `added_to_cart`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations') && ConfigboxUpdateHelper::keyExists('#__configbox_chat_conversations', 'cart_position_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD KEY `cart_position_id` (`cart_position_id`)");
	$db->query();
}

$hasTables = (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations')
	&& ConfigboxUpdateHelper::tableExists('#__cbx_quote') && ConfigboxUpdateHelper::tableExists('#__cbx_order'));

if ($hasTables && ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversation_documents') == false) {

	$db->setQuery("
		CREATE TABLE `#__configbox_chat_conversation_documents` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`conversation_id` INT UNSIGNED NOT NULL,
			`quote_id` INT UNSIGNED NULL DEFAULT NULL,
			`order_id` INT UNSIGNED NULL DEFAULT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `conversation_quote` (`conversation_id`, `quote_id`),
			UNIQUE KEY `conversation_order` (`conversation_id`, `order_id`),
			KEY `quote_id` (`quote_id`),
			KEY `order_id` (`order_id`),
			FOREIGN KEY (`conversation_id`) REFERENCES `#__configbox_chat_conversations` (`id`) ON DELETE CASCADE,
			FOREIGN KEY (`quote_id`) REFERENCES `#__cbx_quote` (`id`) ON DELETE CASCADE,
			FOREIGN KEY (`order_id`) REFERENCES `#__cbx_order` (`id`) ON DELETE CASCADE
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

// A cart that became a quote or an order says so as long as it exists
if ($hasTables && ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_closed_doc_type')) {

	foreach (array('quote' => '#__cbx_quote', 'order' => '#__cbx_order') as $type => $table) {
		$db->setQuery("
			INSERT IGNORE INTO `#__configbox_chat_conversation_documents` (`conversation_id`, `".$type."_id`, `created_at`)
			SELECT c.`id`, d.`id`, k.`cbx_closed_at`
			FROM `#__configbox_chat_conversations` AS c
			INNER JOIN `#__configbox_cart_positions` AS p ON p.`id` = c.`cart_position_id`
			INNER JOIN `#__configbox_carts` AS k ON k.`id` = p.`cart_id`
			INNER JOIN `".$table."` AS d ON d.`id` = k.`cbx_closed_doc_id`
			WHERE k.`cbx_closed_doc_type` = '".$type."' AND p.`finished` = '1' AND c.`cart_position_id` > 0 AND c.`created_at` <= k.`cbx_closed_at`");
		$db->query();
	}
}
