<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSavedCarts - "Save cart for later": what is kept, how it is listed and how it comes back.
 *
 * WHAT IS KEPT. Saving copies the cart: its lines with their quantities and selections (uploaded files too) go into a
 * cart of their own, and an order record with the status "Saved" (8) holds the figures of that day. The kept cart is a
 * closed one (`cbx_closed_at`, with `cbx_closed_doc_type` = 'saved' and the record's id): no session works in it, nothing
 * is added to it, it is not checked out. So the cart on the page can change, be emptied or be ordered - the saved one
 * stays as it was saved.
 *
 * OPENING copies again: a new cart with the same lines becomes the visitor's cart, at today's prices and rules. The saved
 * one stays and can be opened any number of times. A line that cannot come back (its product is gone or no longer
 * offered, its configuration is not possible any more) is left out and named.
 *
 * CARTS SAVED BEFORE THEY WERE COPIED (an update keeps them) point at the live cart they were saved from. They are listed and opened the same way; removing
 * one removes the record only, as it did.
 *
 * Events: onConfigBoxAfterSaveCart($orderId, $cartId, $customerId), onConfigboxSavedCartLineCopied($fromPositionId,
 * $toPositionId) for data a store keeps beside a cart line, onConfigboxSavedCartOpened($orderId, $cartId, $report).
 *
 * @see docs/customization/storefront/cart.md
 */
class ConfigboxSavedCarts {

	/** The order record status of a saved cart */
	const STATUS = 8;

	/** `cbx_closed_doc_type` of the kept copy */
	const DOC_TYPE = 'saved';

	/** How many products of a saved cart the list names before "and 4 more". */
	const LINES_SHOWN = 3;

	/** @var bool[] Memo of isKeptCopy(), by cart id */
	protected static $keptCopies = array();

	/**
	 * Whether the areas have the tab "Saved carts" for the current person: their customer group may save carts, or one
	 * is there already. Never on Magento: the cart there is Magento's, and nothing of ConfigBox's saves or opens it.
	 *
	 * @return bool
	 */
	public static function isOffered() {

		if (KenedoPlatform::getName() === 'magento2') {
			return false;
		}

		return ConfigboxPermissionHelper::canSaveOrder() || self::count() > 0;
	}

	/**
	 * @return string Where the current person finds their saved carts, before routing: the tab of their area, with
	 *                Commerce off the account page
	 */
	public static function getListLink() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return 'index.php?option=com_configbox&view=user';
		}

		return ConfigboxCommerce2Partner::isCurrentUserInArea()
			? ConfigboxCommerce2Partner::getAreaLink('savedcarts')
			: ConfigboxCommerce2CustomerArea::getAreaLink('savedcarts');
	}

	/**
	 * Whether a cart is the kept copy of a saved cart - to be opened (open()), never worked in.
	 *
	 * @param int $cartId
	 * @return bool
	 */
	public static function isKeptCopy($cartId) {

		$cartId = (int) $cartId;

		if (!$cartId || ConfigboxModelCart::hasClosedAtColumn() == false) {
			return false;
		}

		if (!isset(self::$keptCopies[$cartId])) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `cbx_closed_doc_type` FROM `#__configbox_carts` WHERE `id` = :id", array('id' => $cartId));
			self::$keptCopies[$cartId] = ((string) $db->loadResult() === self::DOC_TYPE);
		}

		return self::$keptCopies[$cartId];
	}

	// ================================================================================================
	// Saving
	// ================================================================================================

	/**
	 * Saves a cart of the current customer. Who may do it, and that they have an account, is the caller's check.
	 *
	 * @param int $cartId
	 * @param int $onlyPositionId Only this line; 0 for the whole cart
	 * @return int The saved cart's order record; 0 where there was nothing to save or it could not be written
	 */
	public static function save($cartId, $onlyPositionId = 0) {

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$source = $cartModel->getCartDetails((int) $cartId);
		$positionIds = array();

		if ($source && !empty($source->positions)) {
			foreach ($source->positions as $position) {
				if (!$onlyPositionId || (int) $position->id === (int) $onlyPositionId) {
					$positionIds[] = (int) $position->id;
				}
			}
		}

		if (!$positionIds) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$copyId = (int) $cartModel->createCart();

		try {

			foreach ($positionIds as $positionId) {
				self::copyLine($positionId, $copyId);
			}

			self::copyCustomer((int) $cartId, $copyId);
			$cartModel->forgetMemoizedData();

			$orderId = self::createRecord($copyId);

			if (!$orderId) {
				throw new Exception('the order record could not be written');
			}

			$db->setPreparedQuery("UPDATE `#__configbox_carts` SET `cbx_closed_at` = :now, `cbx_closed_doc_type` = :type, `cbx_closed_doc_id` = :order WHERE `id` = :id",
				array('now' => gmdate('Y-m-d H:i:s'), 'type' => self::DOC_TYPE, 'order' => $orderId, 'id' => $copyId));
			$db->query();
			self::$keptCopies[$copyId] = true;
		}
		catch (Throwable $e) {
			KLog::log('Cart '.(int) $cartId.' could not be saved: '.$e->getMessage(), 'error');
			self::deleteCart($copyId);
			$cartModel->forgetMemoizedData();
			return 0;
		}

		$cartModel->forgetMemoizedData();

		// For a store that reacts to a saved cart (a mail of its own, a CRM entry)
		KenedoObserver::triggerEvent('onConfigBoxAfterSaveCart', array($orderId, (int) $cartId, (int) ConfigboxUserHelper::getUserId()));

		return $orderId;
	}

	/**
	 * The order record of a kept copy. It writes to many tables in one transaction, and two people who save in the same
	 * moment can stand in each other's way there: the database takes one of them back, whose save is tried again.
	 *
	 * @param int $copyId
	 * @return int
	 * @throws Exception when it failed three times
	 */
	protected static function createRecord($copyId) {

		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($copyId);

		for ($try = 1; ; $try++) {
			try {
				return (int) KenedoModel::getModel('ConfigboxModelOrderrecord')->createOrderRecord($cart, self::STATUS);
			}
			catch (Exception $e) {
				if ($try === 3) {
					throw $e;
				}
				usleep(random_int(50000, 200000) * $try);
			}
		}
	}

	// ================================================================================================
	// The list
	// ================================================================================================

	/**
	 * @return int How many carts the current person has saved
	 */
	public static function count() {

		$userId = (int) ConfigboxUserHelper::getUserId();

		if (!$userId) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbcheckout_order_records` WHERE `user_id` = :user AND `status` = :status AND `cart_id` IS NOT NULL", array('user' => $userId, 'status' => self::STATUS));

		return (int) $db->loadResult();
	}

	/**
	 * The current person's saved carts, the newest first - theirs alone, not their colleagues'.
	 *
	 * @param int $limit 0 for all
	 * @return object[] orderId, cartId, savedAt (UTC), lines (array of title, quantity, selections: the main ones in one line of text), itemCount, total (in the base
	 *                  currency, with delivery and payment; null where prices are not shown)
	 */
	public static function getList($limit = 0) {

		$userId = (int) ConfigboxUserHelper::getUserId();

		if (!$userId) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbcheckout_order_records` WHERE `user_id` = :user AND `status` = :status AND `cart_id` IS NOT NULL
			ORDER BY `created_on` DESC, `id` DESC".($limit ? " LIMIT ".(int) $limit : ''), array('user' => $userId, 'status' => self::STATUS));

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$list = array();

		foreach ((array) $db->loadResultList() as $orderId) {

			$record = $orderModel->getOrderRecord((int) $orderId);

			if (!$record) {
				continue;
			}

			$saved = new stdClass();
			$saved->orderId = (int) $record->id;
			$saved->cartId = (int) $record->cart_id;
			$saved->savedAt = (string) $record->created_on;
			$saved->lines = array();

			foreach ((array) $record->positions as $position) {
				$saved->lines[] = array('title' => (string) $position->productTitle, 'quantity' => (int) $position->quantity, 'selections' => static::getSelectionsText((int) $record->id, (int) $position->id));
			}

			$saved->itemCount = count($saved->lines);
			$saved->total = ConfigboxConfiguratorApiHelper::mayShowRecordPrices($record) ? (float) $record->payableAmount : null;

			$list[] = $saved;
		}

		return $list;
	}

	/**
	 * @param int $orderId
	 * @return object|null The record's id, cart_id and created_on, null unless it is a saved cart of the current person
	 */
	public static function getOwn($orderId) {

		$userId = (int) ConfigboxUserHelper::getUserId();

		if (!$userId || !$orderId) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `cart_id`, `created_on` FROM `#__cbcheckout_order_records` WHERE `id` = :id AND `user_id` = :user AND `status` = :status AND `cart_id` IS NOT NULL",
			array('id' => (int) $orderId, 'user' => $userId, 'status' => self::STATUS));

		return $db->loadObject() ?: null;
	}

	/**
	 * @param int $cartId
	 * @return int The saved cart (order record) a kept copy belongs to, 0 for none
	 */
	public static function getOrderIdOfCopy($cartId) {

		if (self::isKeptCopy($cartId) == false) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `cbx_closed_doc_id` FROM `#__configbox_carts` WHERE `id` = :id", array('id' => (int) $cartId));

		return (int) $db->loadResult();
	}

	/**
	 * A saved line's main selections in one line of text ("Oak · 1,400 mm"), as they were saved: the ones the store shows
	 * in overviews. An answer's name is in the shopper's language of now, as the product's is.
	 *
	 * @param int $orderId The order record
	 * @param int $positionId The order record's position
	 * @return string Plain text, '' for a line without selections
	 */
	protected static function getSelectionsText($orderId, $positionId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `answer_id`, `output_value` FROM `#__cbcheckout_order_configurations` WHERE `position_id` = :position AND `show_in_overviews` = 1 ORDER BY `id`", array('position' => (int) $positionId));

		$values = array();

		foreach ((array) $db->loadObjectList() as $selection) {
			$value = $selection->answer_id ? (string) ConfigboxCacheHelper::getOrderTranslation($orderId, 'configbox_strings', 5, $selection->answer_id) : '';
			$value = ($value !== '') ? $value : (string) $selection->output_value;
			// HTML already: back to text
			$value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES, 'UTF-8'));
			if ($value !== '') {
				$values[] = $value;
			}
		}

		// No break before the dot: it ends a line, it never starts one
		return implode("\u{00A0}· ", $values);
	}

	/**
	 * What the tab "Saved carts" of both areas shows (views/commerce2customer/tmpl/list_savedcarts.php).
	 *
	 * @param callable $getLink function(array $params): the tab's link before routing
	 * @param int      $show    How many
	 * @return object carts (getList(), each with linesShown, moreLines (a number), urlOpen and urlRemove), total, currentLines, confirm (the saved cart
	 *                somebody without JavaScript is asked about: its order id, 0 for none), urlMore, urlTab
	 */
	public static function getTabData($getLink, $show) {

		$data = new stdClass();
		$data->total = self::count();
		$data->carts = self::getList($show);
		$data->currentLines = self::countCurrentLines();
		$data->confirm = $data->currentLines ? KRequest::getInt('confirm') : 0;
		$data->urlTab = KLink::getRoute($getLink(array()), false);
		$data->urlMore = ($data->total > count($data->carts)) ? KLink::getRoute($getLink(array('show' => $show * 2)), false) : '';

		foreach ($data->carts as $cart) {
			// The last one is named rather than counted
			$shown = (count($cart->lines) > static::LINES_SHOWN + 1) ? static::LINES_SHOWN : count($cart->lines);
			$cart->linesShown = array_slice($cart->lines, 0, $shown);
			$cart->moreLines = count($cart->lines) - $shown;
			$cart->urlOpen = KLink::getRoute($getLink(array('saved_id' => $cart->orderId, 'act' => 'open')), false);
			$cart->urlRemove = KLink::getRoute($getLink(array('saved_id' => $cart->orderId, 'act' => 'delete')), false);
		}

		return $data;
	}

	// ================================================================================================
	// Opening and removing
	// ================================================================================================

	/**
	 * @return int How many lines the cart on the page holds - opening a saved cart takes its place
	 */
	public static function countCurrentLines() {

		$cartId = (int) KenedoModel::getModel('ConfigboxModelCart')->getSessionCartId();

		if (!$cartId) {
			return 0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_cart_positions` WHERE `cart_id` = :id AND `finished` = 1", array('id' => $cartId));

		return (int) $db->loadResult();
	}

	/**
	 * Puts a saved cart into a new cart, which becomes the visitor's. The one they had is let go of.
	 *
	 * @param int $orderId
	 * @return array cartId, copied (number of lines), leftOut (array of title, reason)
	 * @throws KenedoValidationException where nothing of it can come back; the visitor's cart is as it was
	 */
	public static function open($orderId) {

		$saved = self::getOwn($orderId);

		if (!$saved) {
			throw new KenedoValidationException(KText::_('SAVED_CART_NOT_FOUND', 'This saved cart is not there any more.'));
		}

		$db = KenedoPlatform::getDb();
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		$db->setPreparedQuery("SELECT `id`, `prod_id` FROM `#__configbox_cart_positions` WHERE `cart_id` = :id AND `finished` = 1 ORDER BY `id`", array('id' => (int) $saved->cart_id));
		$lines = (array) $db->loadObjectList();

		$leftOut = self::isKeptCopy((int) $saved->cart_id) ? self::getDeletedLines((int) $saved->id, $lines) : array();
		$newCartId = (int) $cartModel->createCart();
		$copied = 0;

		foreach ($lines as $line) {

			$positionId = 0;
			$product = ConfigboxCacheHelper::getProduct((int) $line->prod_id);

			try {
				if (!$product || empty($product->published)) {
					throw new KenedoValidationException(KText::_('QUOTE_COPY_PRODUCT_GONE', 'This product is no longer offered.'));
				}

				$positionId = self::copyLine((int) $line->id, $newCartId);

				if (self::isStillPossible($positionId, (int) $line->id) == false) {
					throw new KenedoValidationException(KText::_('SAVED_CART_LINE_CHANGED', 'This configuration is no longer possible. Please configure the product again.'));
				}

				$copied++;
			}
			catch (KenedoValidationException $e) {

				if ($positionId) {
					KenedoModel::getModel('ConfigboxModelCartposition')->removePosition($positionId);
				}

				$leftOut[] = array('title' => $product ? (string) $product->title : self::getSavedTitle((int) $saved->id, (int) $line->prod_id), 'reason' => $e->getMessage());
			}
		}

		if ($copied === 0) {
			self::deleteCart($newCartId);
			$cartModel->forgetMemoizedData();
			$text = KText::_('SAVED_CART_NOTHING_LEFT', 'Nothing of this saved cart can be ordered any more.');
			throw new KenedoValidationException(trim($text.' '.self::describeLeftOut($leftOut)));
		}

		self::copyCustomer((int) $saved->cart_id, $newCartId);

		$cartModel->setSessionCartId($newCartId);
		$cartModel->forgetMemoizedData();

		$report = array('cartId' => $newCartId, 'copied' => $copied, 'leftOut' => $leftOut);
		KenedoObserver::triggerEvent('onConfigboxSavedCartOpened', array((int) $saved->id, $newCartId, $report));

		return $report;
	}

	/**
	 * @param array $report open()'s answer
	 * @return string What the cart says after a saved cart was opened
	 */
	public static function getOpenedMessage(array $report) {
		return trim(KText::_('SAVED_CART_OPENED', 'Your saved cart is open. Prices are those of today.').' '.self::describeLeftOut($report['leftOut']));
	}

	/**
	 * Removes a saved cart of the current person.
	 *
	 * @param int $orderId
	 * @return bool false where it is not theirs or not there
	 */
	public static function remove($orderId) {

		if (!self::getOwn($orderId)) {
			return false;
		}

		// Takes the kept copy with it (deleteCopyOf())
		return (bool) KenedoModel::getModel('ConfigboxModelOrders')->delete(array((int) $orderId));
	}

	/**
	 * The kept copy goes with its order record, whoever deletes that (ConfigboxModelOrders::delete()).
	 *
	 * @param int $orderId
	 */
	public static function deleteCopyOf($orderId) {

		if (!$orderId || ConfigboxModelCart::hasClosedAtColumn() == false) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_carts` WHERE `cbx_closed_doc_type` = :type AND `cbx_closed_doc_id` = :order", array('type' => self::DOC_TYPE, 'order' => (int) $orderId));

		foreach ((array) $db->loadResultList() as $cartId) {
			self::deleteCart((int) $cartId);
		}
	}

	// ================================================================================================
	// Parts
	// ================================================================================================

	/**
	 * Copies one line into another cart, finished, with its quantity. Each question type says what its copy holds
	 * (ConfigboxQuestion::onSelectionCopied(): an upload gets a file of its own).
	 *
	 * @param int $positionId
	 * @param int $cartId
	 * @return int The new line
	 * @throws Exception
	 */
	protected static function copyLine($positionId, $cartId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__configbox_cart_positions` WHERE `id` = :id", array('id' => (int) $positionId));
		$source = $db->loadObject();

		if (!$source) {
			throw new Exception('Cart line '.(int) $positionId.' is gone.');
		}

		$line = new stdClass();
		$line->cart_id = (int) $cartId;
		$line->prod_id = (int) $source->prod_id;
		$line->quantity = max(1, (int) $source->quantity);
		$line->created = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
		$line->finished = 1;
		$db->insertObject('#__configbox_cart_positions', $line);
		$newId = (int) $db->insertid();

		$configuration = ConfigboxConfiguration::getInstance($newId);

		foreach (ConfigboxConfiguration::getInstance((int) $positionId)->getSelections(false) as $questionId => $selection) {
			$copied = ConfigboxQuestion::getQuestion($questionId)->onSelectionCopied($selection, (int) $positionId, $newId);
			if ($copied !== null) {
				$configuration->setSelection($questionId, $copied);
			}
		}

		$configuration->storeSelectionsInDb();

		// A question that drives the quantity may have written its own meanwhile: the line's is the one to keep
		$db->setPreparedQuery("UPDATE `#__configbox_cart_positions` SET `quantity` = :quantity WHERE `id` = :id", array('quantity' => $line->quantity, 'id' => $newId));
		$db->query();

		KenedoObserver::triggerEvent('onConfigboxSavedCartLineCopied', array((int) $positionId, $newId));

		return $newId;
	}

	/**
	 * Who a sales partner's person configures for goes with the cart; the quote a cart amends does not.
	 *
	 * @param int $fromCartId
	 * @param int $toCartId
	 */
	protected static function copyCustomer($fromCartId, $toCartId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_carts` AS t JOIN `#__configbox_carts` AS f ON f.`id` = :from
			SET t.`cbx_author_party_id` = f.`cbx_author_party_id`, t.`cbx_customer_party_id` = f.`cbx_customer_party_id`
			WHERE t.`id` = :to", array('from' => (int) $fromCartId, 'to' => (int) $toCartId));
		$db->query();
	}

	/**
	 * Whether a line that came back still fits the product as it is today: every selection is there (its question still
	 * asked, its answer still offered and allowed by the rules) and nothing required is missing.
	 *
	 * @param int $positionId       The new line
	 * @param int $savedPositionId  The line it was copied from
	 * @return bool
	 */
	protected static function isStillPossible($positionId, $savedPositionId) {

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$previousId = (int) $positionModel->getId();

		// The rules look at the line the model stands on
		$positionModel->setId((int) $positionId, false);

		try {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_cart_position_configurations` WHERE `cart_position_id` = :id", array('id' => (int) $savedPositionId));
			$selections = ConfigboxConfiguration::getInstance((int) $positionId)->getSelections(false);

			if (count($selections) < (int) $db->loadResult()) {
				return false;
			}

			foreach ($selections as $questionId => $selection) {

				$question = ConfigboxQuestion::getQuestion($questionId);

				if ($question->applies() == false) {
					return false;
				}

				if (!empty($question->answers) && ctype_digit((string) $selection)
					&& (!isset($question->answers[$selection]) || $question->answers[$selection]->applies() == false)) {
					return false;
				}
			}

			return count($positionModel->getMissingSelections(NULL, (int) $positionId)) === 0;
		}
		finally {
			if ($previousId) {
				$positionModel->setId($previousId, false);
			}
		}
	}

	/**
	 * The lines a saved cart had whose product was deleted since: the database took them out of the kept copy, the order
	 * record still has them.
	 *
	 * @param int      $orderId
	 * @param object[] $lines   What the kept copy still holds
	 * @return array[] title, reason
	 */
	protected static function getDeletedLines($orderId, array $lines) {

		$left = array();
		foreach ($lines as $line) {
			$left[(int) $line->prod_id] = (isset($left[(int) $line->prod_id]) ? $left[(int) $line->prod_id] : 0) + 1;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_id` FROM `#__cbcheckout_order_positions` WHERE `order_id` = :order ORDER BY `id`", array('order' => (int) $orderId));
		$deleted = array();

		foreach ((array) $db->loadResultList() as $productId) {
			if (!empty($left[(int) $productId])) {
				$left[(int) $productId]--;
				continue;
			}
			$deleted[] = array('title' => self::getSavedTitle($orderId, (int) $productId), 'reason' => KText::_('QUOTE_COPY_PRODUCT_GONE', 'This product is no longer offered.'));
		}

		return $deleted;
	}

	/**
	 * @param int $orderId
	 * @param int $productId
	 * @return string What the product was called when the cart was saved
	 */
	protected static function getSavedTitle($orderId, $productId) {

		$record = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord((int) $orderId);

		foreach ($record ? (array) $record->positions : array() as $position) {
			if ((int) $position->product_id === (int) $productId && (string) $position->productTitle !== '') {
				return (string) $position->productTitle;
			}
		}

		return '#'.(int) $productId;
	}

	/**
	 * @param array[] $leftOut title, reason
	 * @return string
	 */
	protected static function describeLeftOut(array $leftOut) {

		if (!$leftOut) {
			return '';
		}

		$sentences = array();
		foreach ($leftOut as $line) {
			$sentences[] = $line['title'].': '.$line['reason'];
		}

		return KText::_('SAVED_CART_LEFT_OUT', 'Not in the cart:').' '.implode(' ', $sentences);
	}

	/**
	 * A cart made here, with its lines and what their selections own.
	 *
	 * @param int $cartId
	 */
	protected static function deleteCart($cartId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_cart_positions` WHERE `cart_id` = :id", array('id' => (int) $cartId));

		foreach ((array) $db->loadResultList() as $positionId) {
			ConfigboxConfiguration::getInstance((int) $positionId)->discardSelections();
		}

		$db->setPreparedQuery("DELETE FROM `#__configbox_carts` WHERE `id` = :id", array('id' => (int) $cartId));
		$db->query();
		unset(self::$keptCopies[(int) $cartId]);
	}

}
