<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPunchoutOrderHelper - purchase orders from a buyer's system (cXML OrderRequest).
 *
 * After a PunchOut the buyer's system holds a requisition; once it is approved there, the buyer's
 * system (SAP Ariba, Coupa, Oracle, Dynamics 365, Jaggaer ...) sends the purchase order as a cXML
 * OrderRequest. This turns it into a Commerce 2 order - and only one that is EXACTLY the cart that went
 * back: when the cart was transferred it was frozen into a quote (ConfigboxPunchoutHelper::
 * freezeRequisition()), and every line got a random auxiliary id. The order's lines name those ids.
 *
 * WHAT IS CHECKED, line by line: the auxiliary id is one this account sent; the supplier part id, the
 * quantity, the unit price and the currency are what was sent; the order carries every line of that
 * cart and nothing else. Anything else is refused with 406 and the line that differs - the configured
 * product, its price and its configuration cannot drift between the cart and the order.
 *
 * WHO APPROVED IT. A purchase order arrives after the buyer's own approval workflow, so by default the
 * order is placed without the company's order limits (`orders_approved_upstream` on the account). An
 * account whose orders were NOT approved in the buyer's system has the limits of the account it shops
 * as applied: above them the order waits for an approver of the company, and the answer is 201.
 *
 * TYPES. new: the order is placed. update: the same lines with other header data (reference, ship-to,
 * bill-to) are taken; other lines are refused (406: changed lines need a new PunchOut). delete: the
 * order is cancelled while it is pending or confirmed; once shipped it is 409.
 *
 * ONCE. Every document is kept by its payloadID with the answer it got: a resend gets the same answer
 * and never a second order. A second "new" with an orderID that has an order is the same order when
 * its lines are the same (200), a conflict when they are not (409).
 *
 * @see ConfigboxControllerPunchout::cxml()
 * @see docs/technical/com_configbox_punchout.md
 */
class ConfigboxPunchoutOrderHelper {

	/** The statuses an order can still be cancelled or changed in. */
	const OPEN_STATUSES = array('pending', 'confirmed');

	/**
	 * Takes an OrderRequest and answers it.
	 *
	 * @param object           $account The PunchOut account it authenticated as.
	 * @param SimpleXMLElement $doc
	 * @param string           $raw     The document as received, for its content hash.
	 * @return string The cXML Response
	 */
	public static function receive($account, $doc, $raw) {

		$header = ConfigboxPunchoutHelper::parseCxmlHeader($doc);
		$request = $doc->Request->OrderRequest;
		$orderHeader = $request->OrderRequestHeader;

		$payloadId = mb_substr((string) $header['payloadId'], 0, 255);

		if ($payloadId === '') {
			return ConfigboxPunchoutHelper::cxmlResponse(400, 'Bad Request', 'The cXML document has no payloadID.');
		}

		$db = KenedoPlatform::getDb();

		// THE SAME DOCUMENT AGAIN: the same answer.
		$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_order_request` WHERE `account_id` = ? AND `payload_id` = ?", array((int) $account->id, $payloadId));
		$seen = $db->loadObject();

		if ($seen && (string) $seen->response !== '') {
			return (string) $seen->response;
		}

		$type = strtolower(trim((string) $orderHeader['type']));
		$type = in_array($type, array('new', 'update', 'delete'), true) ? $type : 'new';
		$orderRef = mb_substr(trim((string) $orderHeader['orderID']), 0, 190);
		$lines = self::readLines($request);

		$row = new stdClass();
		$row->id = null;
		$row->account_id = (int) $account->id;
		$row->payload_id = $payloadId;
		$row->order_ref = $orderRef;
		$row->request_type = $type;
		$row->content_hash = self::contentHash($lines);
		$row->lines_json = json_encode($lines);
		$row->order_date = mb_substr(trim((string) $orderHeader['orderDate']), 0, 40);
		$row->quote_id = null;
		$row->order_id = null;
		$row->received_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		try {

			if ($orderRef === '') {
				throw new ConfigboxPunchoutOrderRefusal(400, 'Bad Request', 'The OrderRequestHeader has no orderID.');
			}

			if ($type === 'delete') {
				$outcome = self::cancel($account, $orderHeader, $orderRef);
			}
			elseif ($type === 'update') {
				$outcome = self::update($account, $request, $orderHeader, $orderRef, $lines, $row->content_hash);
			}
			else {
				$outcome = self::place($account, $request, $orderHeader, $orderRef, $lines, $row->content_hash);
			}

		}
		catch (ConfigboxPunchoutOrderRefusal $e) {
			$outcome = array('code' => $e->statusCode, 'text' => $e->statusText, 'message' => $e->getMessage(), 'quoteId' => $e->quoteId, 'orderId' => $e->orderId);
		}
		catch (Throwable $e) {
			KLog::log('PunchOut order '.$orderRef.' of account '.(int) $account->id.' failed: '.$e->getMessage(), 'error');
			$outcome = array('code' => 500, 'text' => 'Internal Server Error', 'message' => 'The order could not be processed. The store was told; please try again later.', 'quoteId' => null, 'orderId' => null);
		}

		$row->quote_id = $outcome['quoteId'] ? (int) $outcome['quoteId'] : null;
		$row->order_id = $outcome['orderId'] ? (int) $outcome['orderId'] : null;
		$row->status_code = (int) $outcome['code'];
		$row->status_text = (string) $outcome['text'];
		$row->message = (string) $outcome['message'];
		$row->response = ConfigboxPunchoutHelper::cxmlResponse((int) $outcome['code'], (string) $outcome['text'], (string) $outcome['message']);

		// A 500 is not kept: the buyer's system retries it, and the retry deserves a real attempt.
		if ((int) $outcome['code'] !== 500) {
			try {
				$db->insertObject('#__cbx_punchout_order_request', $row, 'id');
			}
			catch (Exception $e) {
				// Two copies of one document at once: the other one's answer stands.
				$db->setPreparedQuery("SELECT `response` FROM `#__cbx_punchout_order_request` WHERE `account_id` = ? AND `payload_id` = ?", array((int) $account->id, $payloadId));
				$other = (string) $db->loadResult();
				if ($other !== '') {
					return $other;
				}
			}
		}

		return $row->response;
	}

	/**
	 * A ProfileResponse: what this shop takes, and where.
	 *
	 * @return string
	 */
	public static function profileResponse() {

		$url = rtrim(ConfigboxOauthHelper::getIssuer(), '/').'/cbx-api/punchout/cxml';
		$transactions = '';

		$names = array('ProfileRequest', 'PunchOutSetupRequest');
		if (ConfigboxPunchoutHelper::takesPurchaseOrders()) {
			$names[] = 'OrderRequest';
		}

		foreach ($names as $name) {
			$transactions .= '<Transaction requestName="'.$name.'"><URL>'.ConfigboxPunchoutHelper::x($url).'</URL>'
				.($name === 'PunchOutSetupRequest' ? '<Option name="operations">create edit inspect</Option>' : '')
				.'</Transaction>';
		}

		return ConfigboxPunchoutHelper::cxmlHead()
			.'<Response><Status code="200" text="OK"/>'
			.'<ProfileResponse effectiveDate="'.date('c').'">'.$transactions.'</ProfileResponse>'
			.'</Response></cXML>';
	}

	// ================================================================================================
	// new
	// ================================================================================================

	/**
	 * @return array code, text, message, quoteId, orderId
	 * @throws ConfigboxPunchoutOrderRefusal
	 */
	protected static function place($account, $request, $orderHeader, $orderRef, array $lines, $contentHash) {

		if (!ConfigboxPunchoutHelper::takesPurchaseOrders()) {
			throw new ConfigboxPunchoutOrderRefusal(450, 'Not Implemented', 'This shop does not take purchase orders from purchasing systems. Please send the order the way you agreed with the store.');
		}

		// The same orderID once more.
		$earlier = self::findOrderRequest($account, $orderRef);

		if ($earlier) {
			if ((string) $earlier->content_hash === (string) $contentHash) {
				return array('code' => 200, 'text' => 'OK', 'message' => 'This purchase order was received already.', 'quoteId' => $earlier->quote_id, 'orderId' => $earlier->order_id);
			}
			throw new ConfigboxPunchoutOrderRefusal(409, 'Conflict', 'A purchase order '.$orderRef.' with other lines was received already. Send a change as type="update", or use a new order number.', $earlier->quote_id, $earlier->order_id);
		}

		$quoteId = self::matchQuote($account, $lines);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = ".(int) $quoteId);
		$quote = $db->loadObject();

		// Placed by this very order in a request that died before its answer was kept: that is the answer.
		if (!empty($quote->converted_order_id) && (string) $quote->customer_reference === (string) $orderRef && !self::isAnswered($quoteId)) {
			return self::placed($quoteId, (int) $quote->converted_order_id);
		}

		if (!empty($quote->converted_order_id)) {
			throw new ConfigboxPunchoutOrderRefusal(409, 'Conflict', 'The cart behind these lines was ordered already, with another order number.', $quoteId, (int) $quote->converted_order_id);
		}

		$partyId = (int) $quote->author_party_id;

		self::applyAddresses($quote, $request, $orderHeader);

		$approvedUpstream = !isset($account->orders_approved_upstream) || (int) $account->orders_approved_upstream === 1;

		self::$placingQuoteId = (int) $quoteId;

		try {
			$orderId = Commerce2QuoteService::accept($quoteId, $partyId, $orderRef, $approvedUpstream);
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			return array('code' => 201, 'text' => 'Accepted', 'message' => 'The order is above what this account may order alone. It waits for an approver of the company; the order confirmation follows the decision.', 'quoteId' => $quoteId, 'orderId' => null);
		}
		catch (ConfigboxHostOrderUnavailable $e) {
			// Nothing about the order is wrong: answered 500, which the purchasing system sends again.
			throw new Exception($e->getMessage());
		}
		catch (KenedoValidationException $e) {
			throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', $e->getMessage(), $quoteId);
		}
		finally {
			self::$placingQuoteId = 0;
		}

		return self::placed($quoteId, (int) $orderId);
	}

	/**
	 * @param int $quoteId
	 * @param int $orderId
	 * @return array The outcome of place()
	 */
	protected static function placed($quoteId, $orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `source` = 'punchout' WHERE `id` = ?", array((int) $orderId));
		$db->query();
		ConfigboxCommerceTouch::order((int) $orderId);

		return array('code' => 200, 'text' => 'OK', 'message' => '', 'quoteId' => (int) $quoteId, 'orderId' => (int) $orderId);
	}

	/** @var int The quote place() is turning into an order right now, 0 for none */
	protected static $placingQuoteId = 0;

	/**
	 * Whether a purchase order was taken for the quote (200) or waits for the customer's approver (201).
	 *
	 * @param int $quoteId
	 * @return bool
	 */
	protected static function isAnswered($quoteId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_punchout_order_request` WHERE `quote_id` = ".(int) $quoteId." AND `request_type` = 'new' AND `status_code` IN (200, 201)");
		return (int) $db->loadResult() > 0;
	}

	/**
	 * Where the host shop runs checkout: whether this quote becomes a host order because a purchasing
	 * system ordered it - now, or earlier and an approver of the customer decides it now.
	 *
	 * @param object $quote
	 * @return bool
	 */
	public static function placesHostOrderFor($quote) {

		if (!isset($quote->source) || $quote->source !== 'punchout' || !ConfigboxPunchoutHelper::takesPurchaseOrders()) {
			return false;
		}

		return (int) $quote->id === self::$placingQuoteId || self::isAnswered((int) $quote->id);
	}

	/**
	 * The one frozen cart all lines of the order come from.
	 *
	 * @param object  $account
	 * @param array[] $lines
	 * @return int The quote id
	 * @throws ConfigboxPunchoutOrderRefusal
	 */
	protected static function matchQuote($account, array $lines) {

		if (!$lines) {
			throw new ConfigboxPunchoutOrderRefusal(400, 'Bad Request', 'The order has no ItemOut lines.');
		}

		$frozen = ConfigboxPunchoutHelper::getLinesByAuxId((int) $account->id, array_column($lines, 'auxId'));
		$quoteIds = array();

		foreach ($lines as $line) {

			$label = 'Line '.$line['lineNumber'];

			if (!isset($frozen[$line['auxId']])) {
				throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', $label.': the item '.($line['auxId'] !== '' ? $line['auxId'] : $line['partId']).' is not one this shop sent to your purchasing system. Order configured products through PunchOut.');
			}

			$sent = $frozen[$line['auxId']];

			if ($line['partId'] !== '' && $line['partId'] !== (string) $sent->part_id) {
				throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', $label.': the supplier part id '.$line['partId'].' is not the one sent ('.$sent->part_id.').');
			}

			if ((int) $line['quantity'] !== (int) $sent->quantity) {
				throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', $label.': the quantity '.$line['quantity'].' is not the one in the cart ('.(int) $sent->quantity.'). To order another quantity, change it in the shop through PunchOut (edit).');
			}

			if ($line['unitPrice'] === null || abs((float) $line['unitPrice'] - (float) $sent->unit_price_net) >= 0.005) {
				throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', $label.': the unit price '.($line['unitPrice'] === null ? '(none)' : $line['unitPrice']).' is not the price in the cart ('.number_format((float) $sent->unit_price_net, 2, '.', '').' '.$sent->currency.').');
			}

			if ($line['currency'] !== '' && strcasecmp($line['currency'], (string) $sent->currency) !== 0) {
				throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', $label.': the currency '.$line['currency'].' is not the cart\'s ('.$sent->currency.').');
			}

			$quoteIds[(int) $sent->quote_id] = true;
		}

		if (count($quoteIds) > 1) {
			throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', 'The lines come from '.count($quoteIds).' different PunchOut carts. Send one purchase order per cart.');
		}

		$quoteId = (int) key($quoteIds);

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_punchout_line` WHERE `quote_id` = ".$quoteId." AND `account_id` = ".(int) $account->id);
		$cartLines = (int) $db->loadResult();

		if ($cartLines !== count($lines)) {
			throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', 'The order carries '.count($lines).' of the '.$cartLines.' lines of the cart. Order the whole cart, or change the cart in the shop through PunchOut (edit) first.', $quoteId);
		}

		return $quoteId;
	}

	/**
	 * Writes the order's ship-to and bill-to as addresses of the customer and puts them on the quote.
	 * An address the shop cannot use (no street, city or country) keeps the customer's default one.
	 *
	 * @param object           $quote
	 * @param SimpleXMLElement $request
	 * @param SimpleXMLElement $orderHeader
	 * @return void
	 */
	protected static function applyAddresses($quote, $request, $orderHeader) {

		$ids = array();

		foreach (array('ShipTo' => 'shipping', 'BillTo' => 'billing') as $element => $kind) {

			$node = isset($orderHeader->$element->Address) ? $orderHeader->$element->Address : null;

			// cXML may also carry the ship-to on the lines only.
			if (!$node && $element === 'ShipTo' && isset($request->ItemOut[0]->ShipTo->Address)) {
				$node = $request->ItemOut[0]->ShipTo->Address;
			}

			if (!$node) {
				continue;
			}

			$fields = self::addressFields($node);

			if (ConfigboxStorefrontCommerceHelper::getAddressIssues($fields)) {
				continue;
			}

			try {
				$ids[$kind] = ConfigboxStorefrontCommerceHelper::saveAddressForParty((int) $quote->customer_party_id, $fields);
			}
			catch (Exception $e) {
				KLog::log('PunchOut order: the '.$kind.' address could not be kept: '.$e->getMessage(), 'warning');
			}
		}

		if (!$ids) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$update = new stdClass();
		$update->id = (int) $quote->id;

		if (isset($ids['billing'])) {
			$update->billing_address_id = $ids['billing'];
			$update->billing_address_snapshot = Commerce2FreezeService::addressSnapshot($ids['billing']);
		}

		if (isset($ids['shipping'])) {
			$update->shipping_address_id = $ids['shipping'];
			$update->shipping_address_snapshot = Commerce2FreezeService::addressSnapshot($ids['shipping']);
		}

		$db->updateObject('#__cbx_quote', $update, 'id');
	}

	/**
	 * @param SimpleXMLElement $address A cXML Address
	 * @return array saveAddressForParty() fields
	 */
	public static function addressFields($address) {

		$postal = $address->PostalAddress;
		$streets = array();
		foreach ($postal->Street as $street) {
			if (trim((string) $street) !== '') {
				$streets[] = trim((string) $street);
			}
		}

		$country = strtoupper(trim((string) $postal->Country['isoCountryCode']));
		$state = trim((string) $postal->State['isoStateCode']);
		if ($state === '') {
			$state = trim((string) $postal->State);
		}

		$deliverTo = trim((string) $postal->DeliverTo);
		$name = trim((string) $address->Name);

		return array(
			'label'            => mb_substr(($name !== '' ? $name.', ' : '').trim((string) $postal->City), 0, 100),
			'recipient_name'   => mb_substr($deliverTo !== '' ? $deliverTo : $name, 0, 255),
			'organization'     => mb_substr($name, 0, 255),
			'line1'            => isset($streets[0]) ? mb_substr($streets[0], 0, 255) : '',
			'line2'            => mb_substr(implode(', ', array_slice($streets, 1)), 0, 255),
			'postal_code'      => mb_substr(trim((string) $postal->PostalCode), 0, 32),
			'city'             => mb_substr(trim((string) $postal->City), 0, 128),
			'country_code'     => $country,
			'subdivision_code' => ($state !== '' && $country !== '' && preg_match('/^[A-Z0-9]{1,3}$/i', $state)) ? $country.'-'.strtoupper($state) : '',
			'phone'            => self::phoneNumber($address),
		);
	}

	/**
	 * @param SimpleXMLElement $address A cXML Address
	 * @return string Its phone number in one text, '' without one; saveAddressForParty() formats it
	 */
	protected static function phoneNumber($address) {

		if (!isset($address->Phone->TelephoneNumber)) {
			return '';
		}

		$parts = $address->Phone->TelephoneNumber;
		$number = trim(trim((string) $parts->AreaOrCityCode).' '.trim((string) $parts->Number));

		if ($number === '') {
			return '';
		}

		$code = preg_replace('/\D/', '', (string) $parts->CountryCode);
		$extension = trim((string) $parts->Extension);

		return mb_substr(($code !== '' ? '+'.$code.' ' : '').$number.($extension !== '' ? ' ext. '.$extension : ''), 0, 64);
	}

	// ================================================================================================
	// update and delete
	// ================================================================================================

	/**
	 * @return array
	 * @throws ConfigboxPunchoutOrderRefusal
	 */
	protected static function update($account, $request, $orderHeader, $orderRef, array $lines, $contentHash) {

		$earlier = self::findOrderRequest($account, $orderRef, self::documentReference($orderHeader));

		if (!$earlier || empty($earlier->order_id)) {
			throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', 'There is no order '.$orderRef.' to change.');
		}

		$order = self::getOrder((int) $earlier->order_id);

		if (!$order || !in_array((string) $order->status, self::OPEN_STATUSES, true)) {
			throw new ConfigboxPunchoutOrderRefusal(409, 'Conflict', 'Order '.$orderRef.' is '.($order ? $order->status : 'gone').' and can no longer be changed.', $earlier->quote_id, $earlier->order_id);
		}

		if ((string) $earlier->content_hash !== (string) $contentHash) {
			throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', 'The change has other lines than order '.$orderRef.'. Lines of configured products change in the shop: open the requisition through PunchOut (edit), then send a new order and cancel this one.', $earlier->quote_id, $earlier->order_id);
		}

		// Same lines: the header data of the order may change - where it goes and where the bill goes.
		$ids = array();
		foreach (array('ShipTo' => 'shipping', 'BillTo' => 'billing') as $element => $kind) {
			if (isset($orderHeader->$element->Address)) {
				$fields = self::addressFields($orderHeader->$element->Address);
				if (!ConfigboxStorefrontCommerceHelper::getAddressIssues($fields)) {
					$ids[$kind] = ConfigboxStorefrontCommerceHelper::saveAddressForParty((int) $order->customer_party_id, $fields);
				}
			}
		}

		$update = new stdClass();
		$update->id = (int) $order->id;
		$update->customer_reference = $orderRef;
		foreach ($ids as $kind => $addressId) {
			$update->{$kind.'_address_id'} = $addressId;
			$update->{$kind.'_address_snapshot'} = Commerce2FreezeService::addressSnapshot($addressId);
		}

		self::changeInHost($order, $earlier, $orderRef, 'updateHostOrder', array($update));

		KenedoPlatform::getDb()->updateObject('#__cbx_order', $update, 'id');
		ConfigboxCommerceTouch::order((int) $order->id);

		return array('code' => 200, 'text' => 'OK', 'message' => 'The change was taken.', 'quoteId' => $earlier->quote_id, 'orderId' => (int) $order->id);
	}

	/**
	 * @return array
	 * @throws ConfigboxPunchoutOrderRefusal
	 */
	protected static function cancel($account, $orderHeader, $orderRef) {

		$earlier = self::findOrderRequest($account, $orderRef, self::documentReference($orderHeader));

		if (!$earlier || empty($earlier->order_id)) {
			throw new ConfigboxPunchoutOrderRefusal(406, 'Not Acceptable', 'There is no order '.$orderRef.' to cancel.');
		}

		$order = self::getOrder((int) $earlier->order_id);

		if ($order && (string) $order->status === 'cancelled') {
			return array('code' => 200, 'text' => 'OK', 'message' => 'The order was cancelled already.', 'quoteId' => $earlier->quote_id, 'orderId' => (int) $order->id);
		}

		if (!$order || !in_array((string) $order->status, self::OPEN_STATUSES, true)) {
			throw new ConfigboxPunchoutOrderRefusal(409, 'Conflict', 'Order '.$orderRef.' is '.($order ? $order->status : 'gone').' and can no longer be cancelled. Please contact the store.', $earlier->quote_id, $earlier->order_id);
		}

		self::changeInHost($order, $earlier, $orderRef, 'cancelHostOrder');

		// The host reports its orders' statuses itself (a cancelled one is cancelled here by now).
		if ((string) self::getOrder((int) $order->id)->status !== 'cancelled') {
			self::setStatus((int) $order->id, 'cancelled');
		}

		return array('code' => 200, 'text' => 'OK', 'message' => 'The order is cancelled.', 'quoteId' => $earlier->quote_id, 'orderId' => (int) $order->id);
	}

	/**
	 * Changes the host shop's order first, where the order is one: what it does not let through does not
	 * happen here either.
	 *
	 * @param object $order
	 * @param object $earlier The request that placed it
	 * @param string $orderRef
	 * @param string $method  Platform method taking the host's order number and $args
	 * @param array  $args
	 * @return void
	 * @throws ConfigboxPunchoutOrderRefusal 409 with the host's reason
	 */
	protected static function changeInHost($order, $earlier, $orderRef, $method, array $args = array()) {

		if (empty($order->host_order_ref) || !method_exists(KenedoPlatform::p(), $method)) {
			return;
		}

		try {
			KenedoPlatform::p()->$method((string) $order->host_order_ref, ...$args);
		}
		catch (KenedoValidationException $e) {
			throw new ConfigboxPunchoutOrderRefusal(409, 'Conflict', 'Order '.$orderRef.': '.$e->getMessage(), $earlier->quote_id, $earlier->order_id);
		}
	}

	/**
	 * Sets an order's status the way the back office does, so webhooks and the documents back to the
	 * buyer's system follow.
	 *
	 * @param int    $orderId
	 * @param string $status
	 * @return void
	 */
	public static function setStatus($orderId, $status) {

		$before = ConfigboxApiRepresentation::get('order', (int) $orderId);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `status` = ?, `updated_at` = ? WHERE `id` = ?", array((string) $status, gmdate('Y-m-d H:i:s'), (int) $orderId));
		$db->query();
		ConfigboxCommerceTouch::order((int) $orderId);

		if ($before && $before['status'] !== $status) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ORDER_STATUS_CHANGED, (int) $orderId, array('status' => array($before['status'], $status)), array(), $status.':'.time());
			ConfigboxPunchoutDocuments::onOrderChanged((int) $orderId, (string) $before['status'], (string) $status, !empty($before['paid']), !empty($before['paid']));
		}
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * @param SimpleXMLElement $request OrderRequest
	 * @return array[] lineNumber, quantity, partId, auxId, unitPrice (string|null), currency
	 */
	public static function readLines($request) {

		$lines = array();
		$n = 0;

		foreach ($request->ItemOut as $itemOut) {

			$n++;
			$money = isset($itemOut->ItemDetail->UnitPrice->Money) ? $itemOut->ItemDetail->UnitPrice->Money : null;

			$lines[] = array(
				'lineNumber' => (trim((string) $itemOut['lineNumber']) !== '') ? trim((string) $itemOut['lineNumber']) : (string) $n,
				'quantity'   => (float) $itemOut['quantity'] == (int) $itemOut['quantity'] ? (int) $itemOut['quantity'] : (float) $itemOut['quantity'],
				'partId'     => trim((string) $itemOut->ItemID->SupplierPartID),
				'auxId'      => trim((string) $itemOut->ItemID->SupplierPartAuxiliaryID),
				'unitPrice'  => ($money !== null && trim((string) $money) !== '') ? trim((string) $money) : null,
				'currency'   => $money !== null ? strtoupper(trim((string) $money['currency'])) : '',
			);
		}

		return $lines;
	}

	/**
	 * What makes two orders the same order: their lines (aux id, quantity, unit price), in any order.
	 *
	 * @param array[] $lines
	 * @return string
	 */
	protected static function contentHash(array $lines) {
		$parts = array();
		foreach ($lines as $line) {
			$parts[] = $line['auxId'].'|'.$line['quantity'].'|'.number_format((float) $line['unitPrice'], 2, '.', '');
		}
		sort($parts);
		return hash('sha256', implode("\n", $parts));
	}

	/**
	 * @param SimpleXMLElement $orderHeader
	 * @return string The payloadID an update or delete refers to, '' when none.
	 */
	protected static function documentReference($orderHeader) {
		return isset($orderHeader->DocumentReference) ? trim((string) $orderHeader->DocumentReference['payloadID']) : '';
	}

	/**
	 * The "new" request that placed (or tried to place) an order: by the payloadID an update refers to,
	 * else by the order number.
	 *
	 * @param object $account
	 * @param string $orderRef
	 * @param string $payloadId
	 * @return object|null
	 */
	protected static function findOrderRequest($account, $orderRef, $payloadId = '') {

		$db = KenedoPlatform::getDb();

		if ($payloadId !== '') {
			$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_order_request` WHERE `account_id` = ? AND `payload_id` = ? AND `request_type` = 'new' AND `status_code` IN (200, 201)", array((int) $account->id, $payloadId));
			$row = $db->loadObject();
			if ($row) {
				return $row;
			}
		}

		$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_order_request` WHERE `account_id` = ? AND `order_ref` = ? AND `request_type` = 'new' AND `status_code` IN (200, 201) ORDER BY `id` DESC LIMIT 1", array((int) $account->id, (string) $orderRef));
		$row = $db->loadObject();

		if ($row && empty($row->order_id) && !empty($row->quote_id)) {
			// A 201 waited for an approver: the order may be there by now.
			$db->setQuery("SELECT `converted_order_id` FROM `#__cbx_quote` WHERE `id` = ".(int) $row->quote_id);
			$orderId = (int) $db->loadResult();
			if ($orderId) {
				$row->order_id = $orderId;
			}
		}

		return $row ? $row : null;
	}

	/**
	 * @param int $orderId
	 * @return object|null
	 */
	protected static function getOrder($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();
		return $order ? $order : null;
	}

	/**
	 * The PunchOut account an order came through, if it came through one.
	 *
	 * @param int $orderId
	 * @return object|null The account row
	 */
	public static function getAccountForOrder($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT r.`account_id` FROM `#__cbx_punchout_order_request` AS r
			LEFT JOIN `#__cbx_quote` AS q ON q.`id` = r.`quote_id`
			WHERE r.`request_type` = 'new' AND r.`status_code` IN (200, 201) AND (r.`order_id` = ".(int) $orderId." OR q.`converted_order_id` = ".(int) $orderId.")
			ORDER BY r.`id` DESC LIMIT 1");
		$accountId = (int) $db->loadResult();

		if (!$accountId) {
			return null;
		}

		$db->setQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `id` = ".$accountId);
		$account = $db->loadObject();

		return $account ? $account : null;
	}

	/**
	 * The purchase order number and date the buyer's system gave an order.
	 *
	 * @param int $orderId
	 * @return object|null order_ref, payload_id, received_at
	 */
	public static function getOrderRequestForOrder($orderId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT r.* FROM `#__cbx_punchout_order_request` AS r
			LEFT JOIN `#__cbx_quote` AS q ON q.`id` = r.`quote_id`
			WHERE r.`request_type` = 'new' AND r.`status_code` IN (200, 201) AND (r.`order_id` = ".(int) $orderId." OR q.`converted_order_id` = ".(int) $orderId.")
			ORDER BY r.`id` DESC LIMIT 1");
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/**
	 * The order requests of one account, newest first - for the back office.
	 *
	 * @param int $accountId 0 = every account
	 * @param int $limit
	 * @return object[]
	 */
	public static function getOrderRequests($accountId = 0, $limit = 50) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT r.`id`, r.`account_id`, a.`title` AS `account_title`, r.`payload_id`, r.`order_ref`, r.`request_type`, r.`order_id`, r.`quote_id`, r.`status_code`, r.`status_text`, r.`message`, r.`received_at`
			FROM `#__cbx_punchout_order_request` AS r
			LEFT JOIN `#__cbx_punchout_account` AS a ON a.`id` = r.`account_id`
			".((int) $accountId ? "WHERE r.`account_id` = ".(int) $accountId : "")."
			ORDER BY r.`id` DESC LIMIT ".max(1, (int) $limit));
		$rows = $db->loadObjectList();
		return $rows ? $rows : array();
	}

}

/**
 * An OrderRequest that is answered with something other than 200: the cXML status and why.
 */
class ConfigboxPunchoutOrderRefusal extends Exception {

	/** @var int */
	public $statusCode;

	/** @var string */
	public $statusText;

	/** @var int|null */
	public $quoteId;

	/** @var int|null */
	public $orderId;

	/**
	 * @param int      $code
	 * @param string   $text
	 * @param string   $message
	 * @param int|null $quoteId
	 * @param int|null $orderId
	 */
	public function __construct($code, $text, $message, $quoteId = null, $orderId = null) {
		parent::__construct($message);
		$this->statusCode = (int) $code;
		$this->statusText = (string) $text;
		$this->quoteId = $quoteId ? (int) $quoteId : null;
		$this->orderId = $orderId ? (int) $orderId : null;
	}

}
