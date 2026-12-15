<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPunchoutDocuments - the documents back to a buyer's system, for orders that came in as a
 * cXML OrderRequest (ConfigboxPunchoutOrderHelper):
 *
 *   ConfirmationRequest  type="accept" when the store confirms the order, type="reject" when it is
 *                        cancelled (by the store, or by the buyer's own delete).
 *   ShipNoticeRequest    when the order is shipped (or completed without having been shipped), with
 *                        the carrier and tracking number when the order has them.
 *   InvoiceDetailRequest when the order is paid - a payment recorded by a provider, or the order
 *                        marked paid in the back office. Commerce 2 keeps no invoice document of its
 *                        own; the invoice sent is the order's lines and totals, numbered as the order.
 *                        The back office can also send it by hand (sendNow()).
 *
 * WHERE THEY GO. Per PunchOut account: its document address (`outbound_url`), the identity the store
 * is known by there (`outbound_identity`) and the shared secret it signs with (`outbound_secret`,
 * kept encrypted). An account whose buyer is on the store's supplier network (`network_id`) and has no
 * address of its own sends through the network instead: the network's document URL, the store's ANID
 * as From and Sender, the buyer's ANID as To, the network's shared secret.
 *
 * HOW. Queued in #__cbx_punchout_document, once per occasion (`dedupe_key`), attempted right after the
 * change is stored and retried on a backoff (1 min, 5 min, 30 min, 2 h, 6 h, 24 h) by the scheduled
 * webhook delivery. A cXML answer of 2xx is delivered; 4xx other than 429 is a refusal that is not
 * retried; everything else is retried. The back office lists every attempt (the PunchOut accounts'
 * delivery log), and a test send checks an address without an order.
 *
 * @see ConfigboxPunchoutOrderHelper
 */
class ConfigboxPunchoutDocuments {

	const TYPE_CONFIRMATION = 'confirmation';
	const TYPE_SHIP_NOTICE = 'shipnotice';
	const TYPE_INVOICE = 'invoice';
	const TYPE_TEST = 'test';

	const STATUS_PENDING = 'pending';
	const STATUS_SENT = 'sent';
	const STATUS_RETRYING = 'retrying';
	const STATUS_FAILED = 'failed';

	/** Seconds to wait before attempt n+1. After the last one the document is failed. */
	const BACKOFF = array(60, 300, 1800, 7200, 21600, 86400);

	/**
	 * @return string[] Every document type an account can send.
	 */
	public static function getTypes() {
		return array(self::TYPE_CONFIRMATION, self::TYPE_SHIP_NOTICE, self::TYPE_INVOICE);
	}

	/**
	 * @return array type => label
	 */
	public static function getTypeLabels() {
		return array(
			self::TYPE_CONFIRMATION => KText::_('PUNCHOUT_DOC_CONFIRMATION', 'Order confirmation'),
			self::TYPE_SHIP_NOTICE  => KText::_('PUNCHOUT_DOC_SHIP_NOTICE', 'Ship notice'),
			self::TYPE_INVOICE      => KText::_('PUNCHOUT_DOC_INVOICE', 'Invoice'),
			self::TYPE_TEST         => KText::_('PUNCHOUT_DOC_TEST', 'Test'),
		);
	}

	// ================================================================================================
	// When
	// ================================================================================================

	/**
	 * Called where an order's status or payment changes (ConfigboxModelSalesOrder::store(), the
	 * payment service, the buyer's own delete). Never throws.
	 *
	 * @param int    $orderId
	 * @param string $fromStatus
	 * @param string $toStatus
	 * @param bool   $wasPaid
	 * @param bool   $isPaid
	 * @return void
	 */
	public static function onOrderChanged($orderId, $fromStatus, $toStatus, $wasPaid, $isPaid) {

		try {

			$account = ConfigboxPunchoutOrderHelper::getAccountForOrder((int) $orderId);

			if (!$account || !self::getEndpoint($account)) {
				return;
			}

			$wanted = self::getWantedTypes($account);

			if ($fromStatus !== $toStatus) {

				if ($toStatus === 'confirmed' && in_array(self::TYPE_CONFIRMATION, $wanted, true)) {
					self::queue($account, (int) $orderId, self::TYPE_CONFIRMATION, 'accept');
				}

				if ($toStatus === 'cancelled' && in_array(self::TYPE_CONFIRMATION, $wanted, true)) {
					self::queue($account, (int) $orderId, self::TYPE_CONFIRMATION, 'reject');
				}

				if (($toStatus === 'shipped' || $toStatus === 'completed') && in_array(self::TYPE_SHIP_NOTICE, $wanted, true)) {
					self::queue($account, (int) $orderId, self::TYPE_SHIP_NOTICE, 'shipped');
				}
			}

			if ($isPaid && !$wasPaid && in_array(self::TYPE_INVOICE, $wanted, true)) {
				self::queue($account, (int) $orderId, self::TYPE_INVOICE, 'paid');
			}

		}
		catch (Throwable $e) {
			KLog::log('PunchOut documents for order '.(int) $orderId.' could not be queued: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * @param object $account
	 * @return string[] The document types the account sends.
	 */
	public static function getWantedTypes($account) {
		$raw = trim((string) (isset($account->outbound_documents) ? $account->outbound_documents : ''));
		if ($raw === '') {
			return self::getTypes();
		}
		return array_values(array_intersect(self::getTypes(), array_map('trim', explode(',', $raw))));
	}

	/**
	 * Sends a document of an order now, whatever happened before - the back office's button. A
	 * document already sent for that occasion is sent again (a new payloadID).
	 *
	 * @param int    $orderId
	 * @param string $type
	 * @return array The document row after the attempt
	 * @throws KenedoValidationException
	 */
	public static function sendNow($orderId, $type) {

		$account = ConfigboxPunchoutOrderHelper::getAccountForOrder((int) $orderId);

		if (!$account) {
			throw new KenedoValidationException(KText::_('PUNCHOUT_DOC_NOT_PUNCHOUT', 'This order did not come from a purchasing system.'));
		}

		if (!self::getEndpoint($account)) {
			throw new KenedoValidationException(KText::_('PUNCHOUT_DOC_NO_ENDPOINT', 'The PunchOut account has no address for documents yet.'));
		}

		if (!in_array($type, self::getTypes(), true)) {
			throw new KenedoValidationException('Unknown document type '.$type.'.');
		}

		$order = self::getOrder((int) $orderId);
		$occasion = ($type === self::TYPE_CONFIRMATION) ? (((string) $order->status === 'cancelled') ? 'reject' : 'accept') : 'byhand';

		$id = self::queue($account, (int) $orderId, $type, $occasion, 'byhand:'.microtime(true), false);

		return self::attempt($id);
	}

	/**
	 * Sends a test document (a ProfileRequest - harmless, and every cXML endpoint answers it) to the
	 * account's address, to check address and secret.
	 *
	 * @param int $accountId
	 * @return array The document row after the attempt
	 * @throws KenedoValidationException
	 */
	public static function sendTest($accountId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `id` = ".(int) $accountId);
		$account = $db->loadObject();

		if (!$account || !self::getEndpoint($account)) {
			throw new KenedoValidationException(KText::_('PUNCHOUT_DOC_NO_ENDPOINT', 'The PunchOut account has no address for documents yet.'));
		}

		$id = self::queue($account, null, self::TYPE_TEST, 'test', 'test:'.microtime(true), false);

		return self::attempt($id);
	}

	// ================================================================================================
	// The queue
	// ================================================================================================

	/**
	 * Puts a document in the queue, once per occasion, and attempts it once the change is committed.
	 *
	 * @param object   $account
	 * @param int|null $orderId
	 * @param string   $type
	 * @param string   $occasion accept, reject, shipped, paid, byhand, test
	 * @param string   $dedupe   '' = "<type>:<order>:<occasion>"
	 * @param bool     $deferAttempt Attempt after the commit (true) or leave it to the caller (false)
	 * @return int The document id (the existing one for an occasion that was queued already)
	 */
	public static function queue($account, $orderId, $type, $occasion, $dedupe = '', $deferAttempt = true) {

		$db = KenedoPlatform::getDb();
		$dedupe = ($dedupe !== '') ? $dedupe : $type.':'.(int) $orderId.':'.$occasion;
		$dedupe = 'a'.(int) $account->id.':'.$dedupe;

		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_punchout_document` WHERE `dedupe_key` = ?", array(mb_substr($dedupe, 0, 190)));
		$existing = (int) $db->loadResult();

		if ($existing) {
			return $existing;
		}

		$row = new stdClass();
		$row->id = null;
		$row->account_id = (int) $account->id;
		$row->order_id = $orderId ? (int) $orderId : null;
		$row->document_type = $type;
		$row->occasion = $occasion;
		$row->dedupe_key = mb_substr($dedupe, 0, 190);
		$row->payload_id = '';
		$row->body = null;
		$row->status = self::STATUS_PENDING;
		$row->attempts = 0;
		$row->next_attempt_at = gmdate('Y-m-d H:i:s');
		$row->created_at = gmdate('Y-m-d H:i:s');
		$db->insertObject('#__cbx_punchout_document', $row, 'id');

		$id = (int) $row->id;

		if ($deferAttempt) {
			$db->deferUntilCommit(function () use ($id) {
				ConfigboxPunchoutDocuments::attempt($id);
			});
		}

		return $id;
	}

	/**
	 * The documents whose time has come - run with the scheduled webhook delivery.
	 *
	 * @param int $limit
	 * @return array attempted, sent, retrying, failed
	 */
	public static function deliverDue($limit = 100) {

		$report = array('attempted' => 0, 'sent' => 0, 'retrying' => 0, 'failed' => 0);

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_punchout_document')) {
			return $report;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_punchout_document` WHERE `status` IN ('pending', 'retrying') AND `next_attempt_at` <= ? ORDER BY `id` LIMIT ".max(1, (int) $limit), array(gmdate('Y-m-d H:i:s')));

		foreach ($db->loadResultList() ?: array() as $id) {
			$row = self::attempt((int) $id);
			$report['attempted']++;
			if (isset($report[$row['status']])) {
				$report[$row['status']]++;
			}
		}

		return $report;
	}

	/**
	 * Builds (first time) and sends one document, and records what happened.
	 *
	 * @param int $id
	 * @return array The row after the attempt
	 */
	public static function attempt($id) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_punchout_document` WHERE `id` = ".(int) $id);
		$doc = $db->loadObject();

		if (!$doc) {
			return array('status' => self::STATUS_FAILED);
		}

		if ($doc->status === self::STATUS_SENT) {
			return (array) $doc;
		}

		$db->setQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `id` = ".(int) $doc->account_id);
		$account = $db->loadObject();
		$endpoint = $account ? self::getEndpoint($account) : null;

		$now = gmdate('Y-m-d H:i:s');
		$update = new stdClass();
		$update->id = (int) $doc->id;
		$update->attempts = (int) $doc->attempts + 1;
		$update->last_attempt_at = $now;

		try {

			if (!$endpoint) {
				throw new Exception('The account has no address for documents.');
			}

			if ((string) $doc->body === '') {
				$built = self::build($doc, $account, $endpoint);
				$update->body = $built['body'];
				$update->payload_id = $built['payloadId'];
				$doc->body = $built['body'];
			}

			$result = self::post($endpoint['url'], (string) $doc->body);

			$update->http_status = $result['http'];
			$update->cxml_status = $result['cxml'];
			$update->response_excerpt = $result['excerpt'];

			$code = $result['cxml'] ? $result['cxml'] : $result['http'];

			if ($result['http'] >= 200 && $result['http'] < 300 && $code >= 200 && $code < 300) {
				$update->status = self::STATUS_SENT;
				$update->sent_at = $now;
				$update->next_attempt_at = null;
			}
			elseif ($code >= 400 && $code < 500 && $code !== 429) {
				// The buyer's system refused the document as it is: sending it again changes nothing.
				$update->status = self::STATUS_FAILED;
				$update->next_attempt_at = null;
			}
			else {
				self::scheduleRetry($update);
			}

		}
		catch (Throwable $e) {
			$update->response_excerpt = mb_substr($e->getMessage(), 0, 1000);
			self::scheduleRetry($update);
		}

		$db->updateObject('#__cbx_punchout_document', $update, 'id');

		if (property_exists($update, 'next_attempt_at') && $update->next_attempt_at === null) {
			// updateObject() skips NULLs.
			$db->setQuery("UPDATE `#__cbx_punchout_document` SET `next_attempt_at` = NULL WHERE `id` = ".(int) $doc->id);
			$db->query();
		}

		$db->setQuery("SELECT * FROM `#__cbx_punchout_document` WHERE `id` = ".(int) $doc->id);

		return (array) $db->loadObject();
	}

	/**
	 * @param object $update
	 * @return void
	 */
	protected static function scheduleRetry($update) {
		$index = (int) $update->attempts - 1;
		if ($index >= count(self::BACKOFF)) {
			$update->status = self::STATUS_FAILED;
			$update->next_attempt_at = null;
			return;
		}
		$update->status = self::STATUS_RETRYING;
		$update->next_attempt_at = gmdate('Y-m-d H:i:s', time() + self::BACKOFF[$index]);
	}

	/**
	 * Posts a cXML document and reads the status out of the answer.
	 *
	 * @param string $url
	 * @param string $body
	 * @return array http, cxml (0 when the answer carries none), excerpt
	 * @throws Exception On a connection failure
	 */
	protected static function post($url, $body) {

		$handle = curl_init();
		curl_setopt_array($handle, array(
			CURLOPT_URL            => $url,
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_HTTPHEADER     => array('Content-Type: text/xml; charset=UTF-8', 'User-Agent: ConfigBox-PunchOut'),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_TIMEOUT        => 30,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS | CURLPROTO_HTTP,
		));

		$response = curl_exec($handle);
		$http = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = ($response === false) ? (string) curl_error($handle) : '';
		curl_close($handle);

		if ($response === false) {
			throw new Exception('Could not reach '.$url.': '.$error);
		}

		$cxml = 0;
		if (preg_match('/<Status[^>]*\scode="(\d{3})"/i', (string) $response, $match)) {
			$cxml = (int) $match[1];
		}

		return array('http' => $http, 'cxml' => $cxml, 'excerpt' => mb_substr((string) $response, 0, 1000));
	}

	// ================================================================================================
	// Where to
	// ================================================================================================

	/**
	 * Where an account's documents go and how they are signed.
	 *
	 * @param object $account
	 * @return array|null url, from, to, sender, secret, viaNetwork - null when there is nowhere to send
	 */
	public static function getEndpoint($account) {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$shop = !empty($store->shopname) ? (string) $store->shopname : 'ConfigBox';

		if (!empty($account->outbound_url)) {
			$secret = !empty($account->outbound_secret) ? (string) ConfigboxSecretStore::decrypt((string) $account->outbound_secret) : '';
			$us = trim((string) $account->outbound_identity) !== '' ? trim((string) $account->outbound_identity) : $shop;
			return array(
				'url'        => (string) $account->outbound_url,
				'from'       => $us,
				'to'         => trim((string) $account->network_id) !== '' ? trim((string) $account->network_id) : (string) $account->identity,
				'sender'     => $us,
				'secret'     => $secret,
				'domain'     => 'NetworkID',
				'viaNetwork' => false,
			);
		}

		$network = ConfigboxPunchoutHelper::getNetworkSettings();

		if (trim((string) $account->network_id) !== '' && $network['enabled'] && $network['orderUrl'] !== '' && $network['anid'] !== '') {
			return array(
				'url'        => $network['orderUrl'],
				'from'       => $network['anid'],
				'to'         => trim((string) $account->network_id),
				'sender'     => $network['anid'],
				'secret'     => ConfigboxPunchoutHelper::getNetworkSecret(),
				'domain'     => 'NetworkID',
				'viaNetwork' => true,
			);
		}

		return null;
	}

	// ================================================================================================
	// The documents
	// ================================================================================================

	/**
	 * @param object $doc
	 * @param object $account
	 * @param array  $endpoint
	 * @return array body, payloadId
	 * @throws Exception
	 */
	public static function build($doc, $account, array $endpoint) {

		$payloadId = time().'.'.bin2hex(random_bytes(6)).'@'.(parse_url((string) KenedoPlatform::p()->getUrlBase(), PHP_URL_HOST) ?: 'configbox');

		$head = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
			.'<!DOCTYPE cXML SYSTEM "http://xml.cxml.org/schemas/cXML/1.2.050/'.($doc->document_type === self::TYPE_INVOICE ? 'InvoiceDetail' : ($doc->document_type === self::TYPE_SHIP_NOTICE ? 'Fulfill' : ($doc->document_type === self::TYPE_CONFIRMATION ? 'Fulfill' : 'cXML'))).'.dtd">'."\n"
			.'<cXML payloadID="'.self::x($payloadId).'" timestamp="'.gmdate('Y-m-d\TH:i:s\Z').'">'
			.'<Header>'
			.'<From><Credential domain="'.self::x($endpoint['domain']).'"><Identity>'.self::x($endpoint['from']).'</Identity></Credential></From>'
			.'<To><Credential domain="'.self::x($endpoint['domain']).'"><Identity>'.self::x($endpoint['to']).'</Identity></Credential></To>'
			.'<Sender><Credential domain="'.self::x($endpoint['domain']).'"><Identity>'.self::x($endpoint['sender']).'</Identity><SharedSecret>'.self::x($endpoint['secret']).'</SharedSecret></Credential><UserAgent>ConfigBox</UserAgent></Sender>'
			.'</Header>';

		if ($doc->document_type === self::TYPE_TEST) {
			return array('body' => $head.'<Request><ProfileRequest/></Request></cXML>', 'payloadId' => $payloadId);
		}

		$order = self::getOrder((int) $doc->order_id);

		if (!$order) {
			throw new Exception('The order '.(int) $doc->order_id.' is gone.');
		}

		$request = ConfigboxPunchoutOrderHelper::getOrderRequestForOrder((int) $order->id);
		$reference = '<OrderReference orderID="'.self::x($request ? $request->order_ref : $order->customer_reference).'"'
			.(($request && (string) $request->order_date !== '') ? ' orderDate="'.self::x($request->order_date).'"' : '').'>'
			.'<DocumentReference payloadID="'.self::x($request ? $request->payload_id : '').'"/></OrderReference>';

		$lines = self::getLines($order, $request);
		$currency = (string) $order->currency;
		$now = gmdate('Y-m-d\TH:i:s\Z');

		switch ($doc->document_type) {

			case self::TYPE_CONFIRMATION:
				$type = ($doc->occasion === 'reject') ? 'reject' : 'accept';
				$body = '<Request><ConfirmationRequest>'
					.'<ConfirmationHeader type="'.$type.'" noticeDate="'.$now.'" operation="new" confirmID="'.self::x($order->order_number).'">'
					.'<Total><Money currency="'.self::x($currency).'">'.self::money($order->total_net).'</Money></Total>'
					.'</ConfirmationHeader>'
					.$reference
					.'</ConfirmationRequest></Request>';
				break;

			case self::TYPE_SHIP_NOTICE:
				$shipped = !empty($order->shipped_at) ? gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $order->shipped_at.' UTC')) : $now;
				$control = '';
				if (trim((string) $order->carrier) !== '' || trim((string) $order->tracking_number) !== '') {
					$control = '<ShipControl>'
						.'<CarrierIdentifier domain="companyName">'.self::x(trim((string) $order->carrier) !== '' ? $order->carrier : 'unknown').'</CarrierIdentifier>'
						.(trim((string) $order->tracking_number) !== '' ? '<ShipmentIdentifier>'.self::x($order->tracking_number).'</ShipmentIdentifier>' : '')
						.'</ShipControl>';
				}
				$items = '';
				foreach ($lines as $line) {
					$items .= '<ShipNoticeItem quantity="'.(int) $line['quantity'].'" lineNumber="'.self::x($line['lineNumber']).'"><UnitOfMeasure>'.self::x($line['unit']).'</UnitOfMeasure></ShipNoticeItem>';
				}
				$body = '<Request><ShipNoticeRequest>'
					.'<ShipNoticeHeader shipmentID="'.self::x($order->order_number).'-1" operation="new" noticeDate="'.$now.'" shipmentDate="'.$shipped.'"/>'
					.$control
					.'<ShipNoticePortion>'.$reference.$items.'</ShipNoticePortion>'
					.'</ShipNoticeRequest></Request>';
				break;

			case self::TYPE_INVOICE:
				$items = '';
				$n = 0;
				foreach ($lines as $line) {
					$n++;
					$items .= '<InvoiceDetailItem invoiceLineNumber="'.$n.'" quantity="'.(int) $line['quantity'].'">'
						.'<UnitOfMeasure>'.self::x($line['unit']).'</UnitOfMeasure>'
						.'<UnitPrice><Money currency="'.self::x($currency).'">'.self::money($line['unitNet']).'</Money></UnitPrice>'
						.'<InvoiceDetailItemReference lineNumber="'.self::x($line['lineNumber']).'">'
						.'<ItemID><SupplierPartID>'.self::x($line['partId']).'</SupplierPartID>'.($line['auxId'] !== '' ? '<SupplierPartAuxiliaryID>'.self::x($line['auxId']).'</SupplierPartAuxiliaryID>' : '').'</ItemID>'
						.'<Description xml:lang="en">'.self::x($line['description']).'</Description>'
						.'</InvoiceDetailItemReference>'
						.'<SubtotalAmount><Money currency="'.self::x($currency).'">'.self::money($line['totalNet']).'</Money></SubtotalAmount>'
						.'</InvoiceDetailItem>';
				}
				$store = ConfigboxStoreHelper::getStoreRecord();
				$totals = self::getInvoiceTotals($order);
				$body = '<Request><InvoiceDetailRequest>'
					.'<InvoiceDetailRequestHeader invoiceID="'.self::x($totals['number']).'" purpose="standard" operation="new" invoiceDate="'.$now.'">'
					.'<InvoiceDetailHeaderIndicator/><InvoiceDetailLineIndicator/>'
					.'<InvoicePartner><Contact role="remitTo"><Name xml:lang="en">'.self::x(!empty($store->shopname) ? $store->shopname : 'ConfigBox').'</Name></Contact></InvoicePartner>'
					.'</InvoiceDetailRequestHeader>'
					.'<InvoiceDetailOrder><InvoiceDetailOrderInfo>'.$reference.'</InvoiceDetailOrderInfo>'.$items.'</InvoiceDetailOrder>'
					.'<InvoiceDetailSummary>'
					.'<SubtotalAmount><Money currency="'.self::x($currency).'">'.self::money($order->total_net).'</Money></SubtotalAmount>'
					.'<Tax><Money currency="'.self::x($currency).'">'.self::money($totals['tax']).'</Money><Description xml:lang="en">VAT</Description></Tax>'
					.($totals['shippingNet'] > 0 ? '<ShippingAmount><Money currency="'.self::x($currency).'">'.self::money($totals['shippingNet']).'</Money></ShippingAmount>' : '')
					.'<GrossAmount><Money currency="'.self::x($currency).'">'.self::money($totals['gross']).'</Money></GrossAmount>'
					.'<NetAmount><Money currency="'.self::x($currency).'">'.self::money($totals['gross']).'</Money></NetAmount>'
					.'<DueAmount><Money currency="'.self::x($currency).'">'.(((string) $order->paid === '1') ? '0.00' : self::money($totals['gross'])).'</Money></DueAmount>'
					.'</InvoiceDetailSummary>'
					.'</InvoiceDetailRequest></Request>';
				break;

			default:
				throw new Exception('Unknown document type '.$doc->document_type.'.');
		}

		return array('body' => $head.$body.'</cXML>', 'payloadId' => $payloadId);
	}

	/**
	 * The invoice's number and totals. Where the host shop invoices (Magento) it is the host's number, and what
	 * the host charged for shipping on top of the purchase order is on it.
	 *
	 * @param object $order
	 * @return array number, tax, shippingNet, gross
	 */
	protected static function getInvoiceTotals($order) {

		$out = array('number' => (string) $order->order_number, 'tax' => (float) $order->total_tax, 'shippingNet' => 0.0, 'gross' => (float) $order->total_gross);
		$platform = KenedoPlatform::p();
		$host = (!empty($order->host_order_ref) && method_exists($platform, 'getHostOrderInvoice')) ? $platform->getHostOrderInvoice((string) $order->host_order_ref) : null;

		if ($host) {
			$out['number'] = (string) $host['number'];
			$out['shippingNet'] = (float) $host['shippingNet'];
			$out['tax'] += (float) $host['shippingTax'];
			$out['gross'] += (float) $host['shippingNet'] + (float) $host['shippingTax'];
		}

		return $out;
	}

	/**
	 * The order's lines with the buyer's line numbers and the ids that were sent for them.
	 *
	 * @param object      $order
	 * @param object|null $request
	 * @return array[] lineNumber, quantity, unit, unitNet, totalNet, partId, auxId, description
	 */
	protected static function getLines($order, $request) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order_line` WHERE `order_id` = ".(int) $order->id." ORDER BY `ordering`, `id`");
		$orderLines = $db->loadObjectList() ?: array();

		$sent = array();
		if (!empty($order->origin_quote_id)) {
			$db->setQuery("SELECT * FROM `#__cbx_punchout_line` WHERE `quote_id` = ".(int) $order->origin_quote_id." ORDER BY `id`");
			$sent = $db->loadObjectList() ?: array();
		}

		$requested = ($request && (string) $request->lines_json !== '') ? json_decode((string) $request->lines_json, true) : array();
		$numberByAux = array();
		foreach (is_array($requested) ? $requested : array() as $line) {
			$numberByAux[(string) $line['auxId']] = (string) $line['lineNumber'];
		}

		// At what the cart was transferred for, as the purchase order has it: the document's discount is in it,
		// so the lines add up to the total.
		$discounts = ConfigboxDocumentDiscount::getByLine('order', (int) $order->id);
		$out = array();

		foreach ($orderLines as $index => $line) {
			$totalNet = round((isset($line->line_total_net) ? (float) $line->line_total_net : 0.0) - (isset($discounts[(int) $line->id]) ? (float) $discounts[(int) $line->id] : 0.0), 2);
			$snapshot = json_decode((string) $line->product_snapshot, true);
			$auxId = isset($sent[$index]) ? (string) $sent[$index]->aux_id : '';
			$out[] = array(
				'lineNumber'  => isset($numberByAux[$auxId]) ? $numberByAux[$auxId] : (string) ($index + 1),
				'quantity'    => (int) $line->quantity,
				'unit'        => (is_array($snapshot) && !empty($snapshot['order_unit'])) ? strtoupper((string) $snapshot['order_unit']) : 'C62',
				'unitNet'     => isset($sent[$index]) ? (float) $sent[$index]->unit_price_net : round($totalNet / max(1, (int) $line->quantity), 2),
				'totalNet'    => $totalNet,
				'partId'      => isset($sent[$index]) ? (string) $sent[$index]->part_id : (string) $line->configuration_code,
				'auxId'       => $auxId,
				'description' => (is_array($snapshot) && isset($snapshot['title'])) ? (string) $snapshot['title'] : '',
			);
		}

		return $out;
	}

	// ================================================================================================
	// Reading, for the back office
	// ================================================================================================

	/**
	 * @param int $accountId 0 = every account
	 * @param int $limit
	 * @return object[] Newest first, without the bodies
	 */
	public static function getLog($accountId = 0, $limit = 100) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT d.`id`, d.`account_id`, a.`title` AS `account_title`, d.`order_id`, o.`order_number`, d.`document_type`, d.`occasion`, d.`status`, d.`attempts`, d.`next_attempt_at`, d.`last_attempt_at`, d.`http_status`, d.`cxml_status`, d.`response_excerpt`, d.`created_at`, d.`sent_at`
			FROM `#__cbx_punchout_document` AS d
			LEFT JOIN `#__cbx_punchout_account` AS a ON a.`id` = d.`account_id`
			LEFT JOIN `#__cbx_order` AS o ON o.`id` = d.`order_id`
			".((int) $accountId ? "WHERE d.`account_id` = ".(int) $accountId : "")."
			ORDER BY d.`id` DESC LIMIT ".max(1, (int) $limit));
		$rows = $db->loadObjectList();
		return $rows ? $rows : array();
	}

	/**
	 * A failed or waiting document once more, now.
	 *
	 * @param int $id
	 * @return array
	 */
	public static function retry($id) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_punchout_document` SET `status` = 'retrying', `next_attempt_at` = '".gmdate('Y-m-d H:i:s')."' WHERE `id` = ".(int) $id." AND `status` <> 'sent'");
		$db->query();
		return self::attempt((int) $id);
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
	 * @param mixed $value
	 * @return string
	 */
	protected static function money($value) {
		return number_format(round((float) $value, 2), 2, '.', '');
	}

	/**
	 * @param string $value
	 * @return string
	 */
	protected static function x($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

}
