<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What came out of a conversation with the assistant: its configuration entered the cart, went into a quote request,
 * became an order.
 *
 * Written on the server where it happens, so it does not matter whether the assistant or the visitor pressed the button:
 *   noteInCart()    ConfigboxModelCartposition::editPosition() - the line is in the cart (chat_conversations.in_cart_at)
 *   noteDocument()  Commerce2FreezeService - the line went into a quote or an order (chat_conversation_documents)
 *   noteHostOrder() the platform - the line went into an order of the host shop's own checkout (Magento's, for one),
 *                   kept by the shop's order number; setHostOrderAwaitingPayment() and forgetHostOrder() follow the
 *                   shop's order (its online payment, a cancellation, a deletion), as the shop has no foreign key here
 *
 * Only the bare fact is kept. What is said in the checkout and on the quote request is not (ConfigboxChatCheckoutHelper).
 *
 * WHAT IT CANNOT KNOW: a conversation that never came to a configuration has no cart line and so no link, and an order
 * of the classic checkout, or of a host shop whose platform does not call noteHostOrder(), does not pass here. No link
 * is no proof that nobody bought.
 *
 * An order that waits for its online payment is linked at once and counts from the moment it is paid. An order a linked
 * quote became counts too (#__cbx_order.origin_quote_id).
 *
 * Event: onConfigboxChatConversationDocument($conversationId, $type, $documentId), type quote | order | host_order (then
 * $documentId is the shop's order number) - once per conversation and document, also for an order that still waits
 * for its payment.
 */
class ConfigboxChatOutcomeHelper {

	const QUOTE = 'quote';
	const ORDER = 'order';
	/** Only the event's type: getDocuments() lists a host shop's order as an ORDER, with hostOrder true. */
	const HOST_ORDER = 'host_order';

	/** How far a visitor got. Each step includes the ones after it. */
	const STAGE_ASKED = 1;
	const STAGE_CONFIGURED = 2;
	const STAGE_CART = 3;
	const STAGE_ONWARD = 4;

	/**
	 * A cart line entered the cart. Never throws: the cart matters more than the record of it.
	 *
	 * @param int $positionId
	 */
	public static function noteInCart($positionId) {

		if (!(int) $positionId) {
			return;
		}

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_chat_conversations` SET `in_cart_at` = :now WHERE `cart_position_id` = :position AND `in_cart_at` IS NULL",
				array('now' => KenedoTimeHelper::nowUtc(), 'position' => (int) $positionId));
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('Could not note on the conversation of cart position '.(int) $positionId.' that it is in the cart: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Cart lines went into a quote or an order. Never throws: the document stands either way. Called after the
	 * document's transaction, so that a failure here cannot take it back.
	 *
	 * @param string $type QUOTE | ORDER
	 * @param int    $documentId
	 * @param int[]  $positionIds
	 */
	public static function noteDocument($type, $documentId, array $positionIds) {

		$positionIds = array_values(array_unique(array_filter(array_map('intval', $positionIds))));

		if (!$positionIds || !(int) $documentId) {
			return;
		}

		try {

			$db = KenedoPlatform::getDb();
			$column = ($type === self::QUOTE) ? 'quote_id' : 'order_id';

			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_chat_conversations` WHERE `cart_position_id` IN (:positions)", array('positions' => $positionIds));

			foreach (array_map('intval', (array) $db->loadResultList()) as $conversationId) {

				$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_chat_conversation_documents` (`conversation_id`, `".$column."`, `created_at`) VALUES (:conversation, :document, :now)",
					array('conversation' => $conversationId, 'document' => (int) $documentId, 'now' => KenedoTimeHelper::nowUtc()));
				$db->query();

				if ((int) $db->getAffectedRows() === 1) {
					KenedoObserver::triggerEvent('onConfigboxChatConversationDocument', array($conversationId, $type, (int) $documentId));
				}
			}
		}
		catch (Throwable $e) {
			KLog::log('Could not link '.$type.' '.(int) $documentId.' to its conversations: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Cart lines went into an order of the host shop's own checkout. Never throws: the order stands either way.
	 *
	 * @param string $hostOrderRef    the shop's order number (as cbx_order.host_order_ref)
	 * @param int[]  $positionIds     the ConfigBox lines (cart positions) in it
	 * @param bool   $awaitingPayment the shop waits for its online payment: linked now, counted once it is paid
	 */
	public static function noteHostOrder($hostOrderRef, array $positionIds, $awaitingPayment = false) {

		$hostOrderRef = trim((string) $hostOrderRef);
		$positionIds = array_values(array_unique(array_filter(array_map('intval', $positionIds))));

		if (!$positionIds || $hostOrderRef === '') {
			return;
		}

		try {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id` FROM `#__configbox_chat_conversations` WHERE `cart_position_id` IN (:positions)", array('positions' => $positionIds));

			foreach (array_map('intval', (array) $db->loadResultList()) as $conversationId) {

				$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_chat_conversation_documents` (`conversation_id`, `host_order_ref`, `host_awaiting_payment`, `created_at`)
					VALUES (:conversation, :ref, :awaiting, :now)",
					array('conversation' => $conversationId, 'ref' => $hostOrderRef, 'awaiting' => $awaitingPayment ? 1 : 0, 'now' => KenedoTimeHelper::nowUtc()));
				$db->query();

				if ((int) $db->getAffectedRows() === 1) {
					KenedoObserver::triggerEvent('onConfigboxChatConversationDocument', array($conversationId, self::HOST_ORDER, $hostOrderRef));
				}
			}
		}
		catch (Throwable $e) {
			KLog::log('Could not link host order '.$hostOrderRef.' to its conversations: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * The shop's order waits for its online payment, or does not any more. Never throws.
	 *
	 * @param string $hostOrderRef
	 * @param bool   $awaitingPayment
	 */
	public static function setHostOrderAwaitingPayment($hostOrderRef, $awaitingPayment) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_chat_conversation_documents` SET `host_awaiting_payment` = :awaiting WHERE `host_order_ref` = :ref",
				array('awaiting' => $awaitingPayment ? 1 : 0, 'ref' => (string) $hostOrderRef));
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('Could not note the payment of host order '.$hostOrderRef.' on its conversations: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * The shop's order was cancelled or deleted: it no longer counts as what came out of a conversation. Never throws.
	 *
	 * @param string $hostOrderRef
	 */
	public static function forgetHostOrder($hostOrderRef) {

		try {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("DELETE FROM `#__configbox_chat_conversation_documents` WHERE `host_order_ref` = :ref", array('ref' => (string) $hostOrderRef));
			$db->query();
		}
		catch (Throwable $e) {
			KLog::log('Could not unlink host order '.$hostOrderRef.' from its conversations: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * The quotes and orders that came out of conversations, the earliest first. An order that waits for its payment is
	 * left out.
	 *
	 * @param int[] $conversationIds
	 * @return array[] conversation id => list of: type (quote | order), id, number, at (UTC), hostOrder (true for an order of
	 *                 the host shop's own checkout: its id is 0 and its number the shop's)
	 */
	public static function getDocuments(array $conversationIds) {

		$conversationIds = array_values(array_unique(array_filter(array_map('intval', $conversationIds))));

		if (!$conversationIds) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT l.`conversation_id`, 'quote' AS `type`, q.`id`, q.`quote_number` AS `number`, l.`created_at` AS `at`
			FROM `#__configbox_chat_conversation_documents` AS l
			INNER JOIN `#__cbx_quote` AS q ON q.`id` = l.`quote_id`
			WHERE l.`conversation_id` IN (:quoted)
			UNION
			SELECT l.`conversation_id`, 'order' AS `type`, o.`id`, o.`order_number` AS `number`, o.`created_at` AS `at`
			FROM `#__configbox_chat_conversation_documents` AS l
			INNER JOIN `#__cbx_order` AS o ON o.`id` = l.`order_id` OR (l.`quote_id` IS NOT NULL AND o.`origin_quote_id` = l.`quote_id`)
			WHERE l.`conversation_id` IN (:ordered) AND o.`awaiting_payment` = 0
			UNION
			SELECT l.`conversation_id`, 'host_order' AS `type`, 0 AS `id`, l.`host_order_ref` AS `number`, l.`created_at` AS `at`
			FROM `#__configbox_chat_conversation_documents` AS l
			WHERE l.`conversation_id` IN (:hosted) AND l.`host_order_ref` IS NOT NULL AND l.`host_awaiting_payment` = 0
			ORDER BY `at`, `type` DESC, `id`", array('quoted' => $conversationIds, 'ordered' => $conversationIds, 'hosted' => $conversationIds));

		$documents = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$host = ((string) $row->type === self::HOST_ORDER);
			$documents[(int) $row->conversation_id][] = array('type' => $host ? self::ORDER : (string) $row->type, 'id' => (int) $row->id, 'number' => (string) $row->number,
				'at' => (string) $row->at, 'hostOrder' => $host);
		}

		return $documents;
	}

	/**
	 * A condition over #__configbox_chat_conversations: whether a conversation got at least as far as a stage.
	 *
	 * @param int    $stage STAGE_*
	 * @param string $alias of the conversations table, with its dot
	 * @return string SQL
	 */
	public static function getStageCondition($stage, $alias = 'c.') {

		$linked = "EXISTS (SELECT 1 FROM `#__configbox_chat_conversation_documents` AS sd
				LEFT JOIN `#__cbx_order` AS so ON so.`id` = sd.`order_id`
				WHERE sd.`conversation_id` = ".$alias."`id` AND (sd.`quote_id` IS NOT NULL OR so.`awaiting_payment` = 0
					OR (sd.`host_order_ref` IS NOT NULL AND sd.`host_awaiting_payment` = 0)))";

		$onward = "(".$linked." OR EXISTS (SELECT 1 FROM `#__configbox_chat_events` AS se
				WHERE se.`conversation_id` = ".$alias."`id` AND se.`event_type` = 'open_checkout' AND se.`accepted` = '1'))";

		$cart = "(".$alias."`added_to_cart` = '1' OR ".$alias."`in_cart_at` IS NOT NULL OR ".$onward.")";

		switch ((int) $stage) {
			case self::STAGE_ONWARD:
				return $onward;
			case self::STAGE_CART:
				return $cart;
			case self::STAGE_CONFIGURED:
				return "(".$alias."`selection_count` > 0 OR ".$cart.")";
			default:
				return '1 = 1';
		}
	}

	/**
	 * @param string $alias of the conversations table, with its dot
	 * @return string SQL expression: the stage a conversation got to, 1 to 4
	 */
	public static function getStageSql($alias = 'c.') {
		return "(CASE WHEN ".self::getStageCondition(self::STAGE_ONWARD, $alias)." THEN 4
			WHEN ".self::getStageCondition(self::STAGE_CART, $alias)." THEN 3
			WHEN ".self::getStageCondition(self::STAGE_CONFIGURED, $alias)." THEN 2 ELSE 1 END)";
	}

	/**
	 * @return string[] stage => what the lists call it
	 */
	public static function getStageLabels() {
		return array(
			self::STAGE_ASKED      => KText::_('CHAT_STAGE_ASKED', 'Asked'),
			self::STAGE_CONFIGURED => KText::_('CHAT_STAGE_CONFIGURED', 'Configured'),
			self::STAGE_CART       => KText::_('CHAT_STAGE_CART', 'In the cart'),
			self::STAGE_ONWARD     => KText::_('CHAT_STAGE_ONWARD', 'On to checkout or quote'),
		);
	}

}
