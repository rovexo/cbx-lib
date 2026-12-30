<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * Turns what happens to orders and quotes into conversion events (ConfigboxTracking): purchase, refund, generate_lead
 * and quote_accepted. They come from the server because only it knows that money arrived.
 *
 * A purchase counts when it is paid. For a payment that does not come online (bank transfer, on account) the store
 * chooses: when the order is placed, or when it is marked paid (tracking_offline_purchase). Either way it counts once.
 */
class ObserverConversionTracking {

	/** A line is in the cart, whoever put it there: a button, the assistant, "Buy again". Once per line. */
	function onConfigboxCartPositionFinished($positionId) {
		$this->reportCartLine('add_to_cart', $positionId);
	}

	/** Only a line that was in the cart leaves it; an unfinished configuration was never there. */
	function onConfigboxBeforeCartPositionRemoved($positionId) {
		$this->reportCartLine('remove_from_cart', $positionId);
	}

	function onCustomerRegistration($customer) {
		ConfigboxTracking::queueForNextPage('sign_up', array());
	}

	protected function reportCartLine($name, $positionId) {

		if (!ConfigboxTracking::isEnabled() || Cbx::get(Runtime::class)->isConsole()) {
			return;
		}

		try {
			$reported = (array) KSession::get('tracking_cart_lines', array(), 'com_configbox');
			$isReported = in_array((int) $positionId, $reported, true);

			// Changed and put back: no second time
			if ($name === 'add_to_cart' && $isReported) {
				return;
			}

			// On its way into a quote - unless it was in the cart before
			if (!$isReported && ConfigboxTracking::isPassingCartLine($positionId)) {
				return;
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `cart_id`, `prod_id`, `quantity`, `finished` FROM `#__cbx_cart_positions` WHERE `id` = :id", array('id' => (int) $positionId));
			$line = $db->loadObject();
			if (!$line || ($name === 'remove_from_cart' && !$line->finished)) {
				return;
			}

			$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails((int) $line->cart_id);
			$cart = clone $cart;
			$cart->positions = array_filter((array) $cart->positions, function($position) use ($positionId) { return (int) $position->id === (int) $positionId; });
			if (!$cart->positions) {
				return;
			}

			ConfigboxTracking::queueForNextPage($name, ConfigboxTracking::getCartParams($cart));

			$reported = ($name === 'add_to_cart') ? array_merge($reported, array((int) $positionId)) : array_diff($reported, array((int) $positionId));
			KSession::set('tracking_cart_lines', array_slice(array_values($reported), -100), 'com_configbox');
		}
		catch (Throwable $e) {
			KLog::log('Conversion tracking of '.$name.' failed: '.$e->getMessage(), 'error');
		}
	}

	// ---- Classic checkout

	/** Classic order records: the statuses a visitor's request for a quote gives (controllers rfq, quotation) */
	const RECORD_QUOTE_SENT = 11;
	const RECORD_QUOTE_REQUESTED = 14;

	/**
	 * A classic order: its payment provider either reports back (then "paid" counts) or not (then the store's choice for
	 * orders without online payment does).
	 */
	function onConfigBoxSetStatus($orderId, $status) {

		if (!ConfigboxTracking::isEnabled()) {
			return;
		}

		try {
			$record = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord($orderId);
			if (!$record) {
				return;
			}

			// The customer's own request, not the payment provider's or the back office's
			if (!KenedoPlatform::p()->isAdminArea() && (int) $record->user_id === (int) ConfigboxUserHelper::getUserId()) {
				ConfigboxTracking::rememberVisitor('record', (int) $orderId);
			}

			if (in_array((int) $status, array(self::RECORD_QUOTE_SENT, self::RECORD_QUOTE_REQUESTED), true)) {
				// What the back office does with a quote is no new request
				if (!KenedoPlatform::p()->isAdminArea()) {
					$this->reportRecord('generate_lead', $record, (int) $status === self::RECORD_QUOTE_SENT);
				}
				return;
			}

			$paid = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('paid'), true);
			$ordered = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('ordered'), true);
			$isOffline = ($record->payment && $record->payment->connector_name && ConfigboxPspHelper::pspSupportsIpn($record->payment->connector_name) == false);
			$countsWhenPlaced = ($isOffline && CbSettings::getInstance()->get('tracking_offline_purchase', 'paid') === 'placed');

			if ($status != $paid && !($countsWhenPlaced && $status == $ordered)) {
				return;
			}
		}
		catch (Throwable $e) {
			KLog::log('Conversion tracking of classic order '.(int) $orderId.' failed: '.$e->getMessage(), 'error');
			return;
		}

		$this->reportRecord('purchase', $record, true);
	}

	/**
	 * @param string $name       purchase | generate_lead
	 * @param object $record     The classic order record
	 * @param bool   $withPrices false while the store has yet to name its price
	 */
	protected function reportRecord($name, $record, $withPrices) {
		$this->afterCommit(function() use ($name, $record, $withPrices) {
			$orderId = (int) $record->id;
			$params = array('currency' => strtoupper((string) $record->currency->code));
			if ($name === 'purchase') {
				$params['transaction_id'] = (string) $orderId;
			}
			if ($withPrices) {
				$params['value'] = round((float) $record->totalNet, 2);
			}
			$params['items'] = array();
			foreach ((array) $record->positions as $position) {
				$quantity = max(1, (int) $position->quantity);
				$item = ConfigboxTrackingIdentifiers::getItem((int) $position->prod_id, $quantity, $withPrices ? (float) $position->totalReducedNet / $quantity : null);
				if ($item) {
					$params['items'][] = $item;
				}
			}
			$context = ConfigboxTracking::getRememberedVisitor('record', $orderId) + array('sales_channel' => 'direct');
			if (ConfigboxTracking::recordServerEvent($name, 'record', $orderId, $params, $context)) {
				ConfigboxTracking::queueForBrowser('record', $orderId, $name, ConfigboxTracking::getServerEventId($name, 'record', $orderId), $params);
			}
		});
	}

	// ---- Commerce

	/** @param string $how paid | offline | on_account */
	function onConfigboxCommerceOrderPlaced($orderId, $how) {
		if ($how !== 'paid' && CbSettings::getInstance()->get('tracking_offline_purchase', 'paid') !== 'placed') {
			return;
		}
		$this->afterCommit(function() use ($orderId) { $this->reportPurchase((int) $orderId); });
	}

	function onConfigboxCommerceOrderPaid($orderId, $providerKey) {
		$this->afterCommit(function() use ($orderId) { $this->reportPurchase((int) $orderId); });
	}

	function onConfigboxAfterMarkRefunded($refund, $orderId) {
		$this->afterCommit(function() use ($refund, $orderId) {
			$order = $this->getDocument('order', (int) $orderId);
			if (!$order) {
				return;
			}
			$params = array(
				'transaction_id' => (string) $order->order_number,
				'currency'       => (string) $order->currency,
				'value'          => round((float) $refund->net, 2),
				'tax'            => round((float) $refund->tax, 2),
			);
			$context = $this->getContext('order', $order);
			// A refund's own id: an order can be refunded in parts
			ConfigboxTracking::recordServerEvent('refund', 'refund', (int) $refund->id, $params, $context);
		});
	}

	/** @see ConfigboxWebhookEvents::emit() */
	function onConfigboxCommerceEvent($event, $id, $context) {

		$names = array(
			ConfigboxWebhookEvents::QUOTE_REQUESTED => 'generate_lead',
			ConfigboxWebhookEvents::QUOTE_ACCEPTED  => 'quote_accepted',
		);

		// Asked for again after changes: still one lead
		if (!isset($names[$event]) || isset($context['revision'])) {
			return;
		}

		if ($event === ConfigboxWebhookEvents::QUOTE_REQUESTED && !KenedoPlatform::p()->isAdminArea()) {
			ConfigboxTracking::rememberVisitor('quote', (int) $id);
		}

		$name = $names[$event];
		$this->afterCommit(function() use ($name, $id) {
			$quote = $this->getDocument('quote', (int) $id);
			if ($quote) {
				$this->report($name, 'quote', $quote, array());
			}
		});
	}

	/**
	 * Tracking never stands in the way of an order.
	 *
	 * @param callable $work
	 */
	protected function afterCommit($work) {
		if (!ConfigboxTracking::isEnabled()) {
			return;
		}
		KenedoPlatform::getDb()->deferUntilCommit(function() use ($work) {
			try {
				$work();
			}
			catch (Throwable $e) {
				KLog::log('Conversion tracking failed: '.$e->getMessage().' in '.$e->getFile().':'.$e->getLine(), 'error');
			}
		});
	}

	protected function reportPurchase($orderId) {

		$order = $this->getDocument('order', $orderId);
		if (!$order) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_order` WHERE `customer_party_id` = :party AND `id` < :id AND `awaiting_payment` = 0 AND `status` != 'cancelled'",
			array('party' => (int) $order->customer_party_id, 'id' => (int) $order->id));

		$this->report('purchase', 'order', $order, array(
			'transaction_id' => (string) $order->order_number,
			'tax'            => round((float) $order->total_tax, 2),
			'customer_type'  => ((int) $db->loadResult() > 0) ? 'returning' : 'new',
			'payment_type'   => (string) $order->payment_provider_key,
		));
	}

	/**
	 * @param string $name
	 * @param string $type     order | quote
	 * @param object $document
	 * @param array  $extra
	 */
	protected function report($name, $type, $document, array $extra) {

		$showsPrices = ($type === 'order' || $document->pricing_mode === 'auto');
		$params = array('currency' => (string) $document->currency);
		if ($showsPrices) {
			$params['value'] = round((float) $document->total_net, 2);
		}
		$params += array_filter($extra, function($value) { return $value !== ''; });
		$params['items'] = $this->getItems($type, (int) $document->id, $showsPrices);

		if (!ConfigboxTracking::recordServerEvent($name, $type, (int) $document->id, $params, $this->getContext($type, $document))) {
			return;
		}
		ConfigboxTracking::queueForBrowser($type, (int) $document->id, $name, ConfigboxTracking::getServerEventId($name, $type, $document->id), $params);
	}

	/** @return array Columns of the event table */
	protected function getContext($type, $document) {
		$context = ConfigboxTracking::getRememberedVisitor($type, (int) $document->id);
		// An order out of a quote nobody paid for online: whoever asked for the quote
		if (!$context && $type === 'order' && !empty($document->origin_quote_id)) {
			$context = ConfigboxTracking::getRememberedVisitor('quote', (int) $document->origin_quote_id);
		}
		// Whose sale it is stands on the document, whoever clicked
		$context['sales_channel'] = !empty($document->sales_partner_id) ? 'sales_partner' : 'direct';
		if (!empty($document->buyer_type)) {
			$context['buyer_type'] = (string) $document->buyer_type;
		}
		return $context;
	}

	/** @return array[] GA4 items */
	protected function getItems($type, $documentId, $withPrices) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `product_id`, `quantity`, `line_total_net`, `product_snapshot` FROM `#__cbx_".$type."_line` WHERE `".$type."_id` = :id ORDER BY `ordering`, `id`", array('id' => (int) $documentId));

		$items = array();
		foreach ((array) $db->loadObjectList() as $line) {
			$quantity = max(1, (int) $line->quantity);
			$price = $withPrices ? (float) $line->line_total_net / $quantity : null;
			$item = ConfigboxTrackingIdentifiers::getItem((int) $line->product_id, $quantity, $price);
			if (!$item) {
				// The product is gone; the sale is not
				$item = array('item_id' => 'product-'.(int) $line->product_id, 'item_name' => 'Deleted product', 'quantity' => $quantity);
				if ($withPrices) {
					$item['price'] = round($price, 2);
				}
			}
			$items[] = $item;
		}
		return $items;
	}

	/** @return object|null */
	protected function getDocument($type, $id) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_".$type."` WHERE `id` = :id", array('id' => (int) $id));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

}
