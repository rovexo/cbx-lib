<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxOrderRefund - refunds the store records on a Commerce order, and the credit notes it uploads.
 *
 * CBX MOVES NO MONEY. The store refunds through its bank or payment service and records it here ("Mark as refunded" on
 * the back-office order): it ticks the order lines it took back with their quantity (all of them = a full refund), the
 * date, a note the customer sees and its own reference. The amounts follow from the frozen order: each line's net and
 * tax per rate, with its share of a discount on the whole order. A refund that takes back the rest of an order takes
 * exactly what is left of the order's totals, so cents never stay behind. An order can have several refunds.
 *
 * TAX RETURNS. Each refund is recorded as a tax reversal on its date (ConfigboxTaxReport::markReversed() with its taxes
 * per rate): the One-Stop Shop return of the refund's quarter carries it as a correction of the quarter the order was
 * in (or reduces that quarter's figures when both are the same).
 *
 * ONLY WHAT WAS PAID. A refund gives back money the store received, so an order is refunded only once it is paid in
 * full or in part (getPaidAmount(): the whole order when it is marked paid, else its settled payments), and the
 * refunds together never exceed what was paid. An order not paid at all has nothing to refund and no credit note:
 * the store cancels it instead (status Cancelled). getRefusal() says why a refund is not offered.
 *
 * CREDIT NOTES. The store makes its credit note in its accounting software and uploads the PDF to the refund. It is
 * stored privately (<customer data>/private/credit_notes - not served by the web server), downloaded through the
 * back office and through the customer's order page only, and can be replaced or removed.
 *
 * PRIVACY (ConfigboxPrivacy area `refunds`): the export carries the refunds, their lines and the credit note files;
 * anonymising keeps them - they are tax records.
 *
 * Events:
 *   onConfigboxBeforeMarkRefunded($orderId, &$lineQuantities, &$details)  throw a KenedoValidationException to stop it;
 *                                                     details: refundedOn, note, reference, userId
 *   onConfigboxAfterMarkRefunded($refund, $orderId)  the stored refund with its lines
 *   onConfigboxBeforeCreditNoteUpload($refund, $path, $fileName)  throw a KenedoValidationException to refuse the file
 *   onConfigboxAfterCreditNoteUpload($refund)        the refund with its new credit note
 *   onConfigboxAfterRefundRemoved($refund, $orderId) a refund was taken back (a mistake undone)
 *   onConfigboxBeforeRefundMail($refund, $order, &$recipient)  the refund mail; null as recipient sends nothing
 *
 * @see docs/admin-guide/orders/refunds-and-credit-notes.md, docs/customization/com_configbox_invoices_and_refunds.md
 */
class ConfigboxOrderRefund {

	const TYPE_ORDER = 'order';

	/** The largest credit note accepted, in bytes */
	const MAX_FILE_SIZE = 10485760;

	/**
	 * @param int $orderId
	 * @return object[] The order's refunds, oldest first, each with `lines` (object[])
	 */
	public static function getForOrder($orderId) {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_order_refund')) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_refund` WHERE `order_type` = :type AND `order_id` = :id ORDER BY `refunded_on`, `id`",
			array('type' => self::TYPE_ORDER, 'id' => (int) $orderId));
		$refunds = (array) $db->loadObjectList();

		foreach ($refunds as $refund) {
			$refund->lines = self::getLines((int) $refund->id);
		}

		return $refunds;
	}

	/**
	 * @param int $refundId
	 * @return object|null The refund with its lines
	 */
	public static function get($refundId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_refund` WHERE `id` = :id", array('id' => (int) $refundId));
		$refund = $db->loadObject();
		if (!$refund) {
			return null;
		}
		$refund->lines = self::getLines((int) $refund->id);
		return $refund;
	}

	protected static function getLines($refundId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_refund_line` WHERE `refund_id` = :id ORDER BY `id`", array('id' => (int) $refundId));
		return (array) $db->loadObjectList();
	}

	/**
	 * The order's lines as the refund form lists them.
	 *
	 * @param int $orderId
	 * @return object[] lineId, title, quantity, refunded, remaining, unitGross (what one piece costs with its tax and its
	 *                  share of a discount)
	 */
	public static function getRefundableLines($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order_line` WHERE `order_id` = :id ORDER BY `ordering`, `id`", array('id' => (int) $orderId));
		$lines = (array) $db->loadObjectList();

		$refunded = array();
		if (ConfigboxUpdateHelper::tableExists('#__cbx_order_refund_line')) {
			$db->setPreparedQuery("SELECT rl.`line_id`, SUM(rl.`quantity`) AS `quantity` FROM `#__cbx_order_refund_line` AS rl
				JOIN `#__cbx_order_refund` AS r ON r.`id` = rl.`refund_id`
				WHERE r.`order_type` = :type AND r.`order_id` = :id GROUP BY rl.`line_id`", array('type' => self::TYPE_ORDER, 'id' => (int) $orderId));
			foreach ((array) $db->loadObjectList() as $row) {
				$refunded[(int) $row->line_id] = (int) $row->quantity;
			}
		}

		$shares = self::getLineShares($orderId);
		$out = array();

		foreach ($lines as $line) {
			$snapshot = json_decode((string) $line->product_snapshot, true);
			$quantity = max(1, (int) $line->quantity);
			$done = isset($refunded[(int) $line->id]) ? $refunded[(int) $line->id] : 0;
			$gross = 0.0;
			foreach ((isset($shares[(int) $line->id]) ? $shares[(int) $line->id] : array()) as $share) {
				$gross += $share['taxable'] + $share['tax'];
			}
			$out[] = (object) array(
				'lineId' => (int) $line->id,
				'title' => (is_array($snapshot) && !empty($snapshot['title'])) ? (string) $snapshot['title'] : '#'.(int) $line->id,
				'quantity' => $quantity,
				'refunded' => $done,
				'remaining' => max(0, $quantity - $done),
				'unitGross' => round($gross / $quantity, 2),
			);
		}

		return $out;
	}

	/**
	 * Where the order stands: none, partial or full - with the refunded total.
	 *
	 * @param int $orderId
	 * @return object state (none|partial|full), amount, currency, refunds (count), lastDate
	 */
	public static function getState($orderId) {

		$refunds = self::getForOrder($orderId);
		$state = (object) array('state' => 'none', 'amount' => 0.0, 'currency' => '', 'refunds' => count($refunds), 'lastDate' => '');

		if (!$refunds) {
			return $state;
		}

		foreach ($refunds as $refund) {
			$state->amount += (float) $refund->amount;
			$state->currency = (string) $refund->currency;
			$state->lastDate = (string) $refund->refunded_on;
		}
		$state->amount = round($state->amount, 2);

		$state->state = 'full';
		foreach (self::getRefundableLines($orderId) as $line) {
			if ($line->remaining > 0) {
				$state->state = 'partial';
				break;
			}
		}

		return $state;
	}

	/**
	 * What the customer has paid for the order: the whole of it once it is marked paid, else the payments that settled
	 * (an order paid in part).
	 *
	 * @param object $order The cbx_order row
	 * @return float
	 */
	public static function getPaidAmount($order) {

		if (!$order) {
			return 0.0;
		}
		if ((int) $order->paid === 1) {
			return round((float) $order->total_gross, 2);
		}
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_payment')) {
			return 0.0;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT SUM(`amount`) FROM `#__cbx_payment` WHERE `order_id` = :id AND `status` = 'paid'", array('id' => (int) $order->id));

		return round(min((float) $db->loadResult(), (float) $order->total_gross), 2);
	}

	/**
	 * Why the order cannot be refunded (any more), '' when it can: not paid at all, or the refunds already add up to what
	 * was paid. The back office shows it in place of "Mark as refunded", and markRefunded() refuses with it.
	 *
	 * @param object $order The cbx_order row
	 * @return string
	 */
	public static function getRefusal($order) {

		if (!$order) {
			return KText::_('ORDER_NOT_FOUND', 'There is no such order.');
		}

		$paid = self::getPaidAmount($order);
		if ($paid <= 0) {
			return KText::_('ORDER_REFUND_NOT_PAID', 'This order is not paid yet, so there is nothing to refund and no credit note to make. To call it off, set its status to Cancelled under Edit the order.');
		}

		if (self::getState((int) $order->id)->amount >= $paid - 0.004) {
			return sprintf(KText::_('ORDER_REFUND_ALL_PAID_BACK', 'Everything paid for this order (%s) is refunded already.'), ConfigboxCurrencyHelper::getFormattedIn($paid, (string) $order->currency));
		}

		return '';
	}

	/**
	 * @param object $order The cbx_order row
	 * @return float How much can still be refunded: what was paid less what was refunded
	 */
	public static function getRefundableAmount($order) {
		if (!$order) {
			return 0.0;
		}
		return max(0.0, round(self::getPaidAmount($order) - self::getState((int) $order->id)->amount, 2));
	}

	/**
	 * Records a refund. Only for an order that is paid, fully or in part, and never for more than was paid
	 * (getRefusal()).
	 *
	 * @param int    $orderId
	 * @param int[]  $lineQuantities line id => how many pieces were taken back
	 * @param string $refundedOn Y-m-d
	 * @param string $note       What the customer reads on their order page
	 * @param string $reference  The store's own reference (its credit note number, the bank's transaction)
	 * @param int    $userId     Who recorded it
	 * @return object The refund with its lines
	 * @throws KenedoValidationException
	 */
	public static function markRefunded($orderId, array $lineQuantities, $refundedOn, $note = '', $reference = '', $userId = 0) {

		$order = ConfigboxCommerce2OrderMail::getOrder($orderId);
		if (!$order || !empty($order->awaiting_payment)) {
			throw new KenedoValidationException(KText::_('ORDER_NOT_FOUND', 'There is no such order.'));
		}

		// Nothing paid, or all of it refunded already: there is no money to give back
		$refusal = self::getRefusal($order);
		if ($refusal !== '') {
			throw new KenedoValidationException($refusal);
		}
		$refundableAmount = self::getRefundableAmount($order);

		$details = array('refundedOn' => (string) $refundedOn, 'note' => trim((string) $note), 'reference' => trim((string) $reference), 'userId' => (int) $userId);
		KenedoObserver::triggerEvent('onConfigboxBeforeMarkRefunded', array((int) $orderId, &$lineQuantities, &$details));

		$date = DateTime::createFromFormat('!Y-m-d', $details['refundedOn']);
		if (!$date || $date->format('Y-m-d') !== $details['refundedOn']) {
			throw new KenedoValidationException(KText::_('REFUND_DATE_INVALID', 'Enter the date of the refund.'));
		}

		$refundable = array();
		foreach (self::getRefundableLines($orderId) as $line) {
			$refundable[$line->lineId] = $line;
		}

		$wanted = array();
		foreach ($lineQuantities as $lineId => $quantity) {
			$quantity = (int) $quantity;
			if ($quantity <= 0) {
				continue;
			}
			if (!isset($refundable[(int) $lineId]) || $quantity > $refundable[(int) $lineId]->remaining) {
				throw new KenedoValidationException(KText::_('REFUND_QUANTITY_TOO_HIGH', 'A line can\'t be refunded more often than it was ordered.'));
			}
			$wanted[(int) $lineId] = $quantity;
		}

		if (!$wanted) {
			throw new KenedoValidationException(KText::_('REFUND_NO_LINES', 'Tick at least one line that was refunded.'));
		}

		// Does this refund take back everything that is left?
		$completes = true;
		foreach ($refundable as $lineId => $line) {
			if ($line->remaining !== (isset($wanted[$lineId]) ? $wanted[$lineId] : 0)) {
				$completes = false;
				break;
			}
		}
		$isFull = $completes && count(self::getForOrder($orderId)) === 0;

		$shares = self::getLineShares($orderId);
		$lines = array();
		$byRate = array();

		foreach ($wanted as $lineId => $quantity) {
			$factor = $quantity / max(1, $refundable[$lineId]->quantity);
			$net = 0.0;
			$tax = 0.0;
			$rate = 0.0;
			foreach ((isset($shares[$lineId]) ? $shares[$lineId] : array()) as $rateKey => $share) {
				$shareNet = round($share['taxable'] * $factor, 2);
				$shareTax = round($share['tax'] * $factor, 2);
				$net += $shareNet;
				$tax += $shareTax;
				$rate = $share['rate'];
				if (!isset($byRate[$rateKey])) {
					$byRate[$rateKey] = array('rate' => $share['rate'], 'taxable' => 0.0, 'tax' => 0.0);
				}
				$byRate[$rateKey]['taxable'] += $shareNet;
				$byRate[$rateKey]['tax'] += $shareTax;
			}
			$lines[] = (object) array('line_id' => $lineId, 'quantity' => $quantity, 'net' => round($net, 2), 'tax' => round($tax, 2), 'rate' => $rate);
		}

		// The last refund takes exactly what is left of the order's figures per rate
		if ($completes) {
			$byRate = self::getRemainingByRate($orderId);
		}

		$net = 0.0;
		$tax = 0.0;
		foreach ($byRate as $key => $row) {
			$byRate[$key]['taxable'] = round($row['taxable'], 2);
			$byRate[$key]['tax'] = round($row['tax'], 2);
			$net += $byRate[$key]['taxable'];
			$tax += $byRate[$key]['tax'];
		}

		// An order paid in part: the refund gives back at most what was paid and not refunded yet
		if (round($net + $tax, 2) > $refundableAmount + 0.004) {
			throw new KenedoValidationException(sprintf(KText::_('ORDER_REFUND_MORE_THAN_PAID', 'This refund comes to %1$s, but only %2$s was paid and not refunded yet. Tick fewer lines or pieces.'),
				ConfigboxCurrencyHelper::getFormattedIn(round($net + $tax, 2), (string) $order->currency), ConfigboxCurrencyHelper::getFormattedIn($refundableAmount, (string) $order->currency)));
		}

		$now = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
		$refund = (object) array(
			'order_type' => self::TYPE_ORDER,
			'order_id' => (int) $orderId,
			'refunded_on' => $details['refundedOn'],
			'amount' => round($net + $tax, 2),
			'net' => round($net, 2),
			'tax' => round($tax, 2),
			'currency' => (string) $order->currency,
			'is_full' => $isFull ? 1 : 0,
			'note' => ($details['note'] !== '') ? $details['note'] : null,
			'reference' => ($details['reference'] !== '') ? $details['reference'] : null,
			'marked_by' => (int) $details['userId'],
			'marked_at' => $now,
		);

		$db = KenedoPlatform::getDb();
		$db->startTransaction();
		try {
			$db->insertObject('#__cbx_order_refund', $refund, 'id');
			foreach ($lines as $line) {
				$line->refund_id = (int) $refund->id;
				$db->insertObject('#__cbx_order_refund_line', $line, 'id');
			}
			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		ConfigboxTaxReport::markReversed('order', (int) $orderId, $details['refundedOn'].' 12:00:00', array_values($byRate), 'refund', (int) $refund->id);

		$refund = self::get((int) $refund->id);
		// What the sales partner earned on the refunded lines, where the store takes that back
		\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\RefundDeductions::class)->recordOfRefund($refund);
		ConfigboxCommerceTouch::order((int) $orderId);

		KenedoObserver::triggerEvent('onConfigboxAfterMarkRefunded', array($refund, (int) $orderId));

		return $refund;
	}

	/**
	 * Tells the customer about a refund by e-mail ("Tell the customer by e-mail"), in their language - not for an order
	 * from a purchasing system or one without a customer address. Event onConfigboxBeforeRefundMail($refund, $order,
	 * &$recipient): set $recipient to null to send nothing.
	 *
	 * @param object $refund ConfigboxOrderRefund::get()
	 * @return bool whether it went out
	 */
	public static function mailCustomer($refund) {

		$order = ConfigboxCommerce2OrderMail::getOrder((int) $refund->order_id);
		$recipient = $order ? ConfigboxCommerce2OrderMail::getCustomerRecipient($order) : null;
		if (!$recipient || ConfigboxCommerce2OrderMail::isSilent($order)) {
			return false;
		}

		KenedoObserver::triggerEvent('onConfigboxBeforeRefundMail', array($refund, $order, &$recipient));
		if (!$recipient) {
			return false;
		}

		try {
			return (bool) ConfigboxCommerce2OrderMail::inLanguage($recipient['language'], function () use ($refund, $order, $recipient) {
				$view = KenedoView::getView('ConfigboxViewEmailcommercerefund');
				$view->refund = $refund;
				$view->order = $order;
				$view->recipient = $recipient;
				$view->prepareTemplateVars();
				$content = $view->getViewOutput();

				$frame = KenedoView::getView('ConfigboxViewEmailtemplate');
				$frame->prepareTemplateVars();
				$frame->emailContent = $content;

				$store = ConfigboxStoreHelper::getStoreRecord();
				return KenedoPlatform::p()->sendEmail($store->shopemailsales, $store->shopname, $recipient['email'],
					KText::sprintf('EMAIL_REFUND_SUBJECT', $order->order_number), $frame->getViewOutput('default'), true);
			});
		}
		catch (Throwable $e) {
			KLog::log('The refund mail of order '.(int) $refund->order_id.' could not be sent: '.$e->getMessage(), 'error');
			return false;
		}
	}

	/**
	 * Takes a refund back (a mistake): the refund, its lines, its tax reversal and its credit note go.
	 *
	 * @param int $refundId
	 * @return bool
	 */
	public static function remove($refundId) {

		$refund = self::get($refundId);
		if (!$refund) {
			return false;
		}

		self::deleteCreditNoteFile($refund);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("DELETE FROM `#__cbx_order_refund` WHERE `id` = :id", array('id' => (int) $refundId));
		$db->query();
		ConfigboxTaxReport::forgetReversal('refund', (int) $refundId);
		\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Commission\RefundDeductions::class)->forget(\Rovexo\CbxCore\Sales\Commission\RefundDeductions::SOURCE_REFUND, (string) (int) $refundId);
		ConfigboxCommerceTouch::order((int) $refund->order_id);

		KenedoObserver::triggerEvent('onConfigboxAfterRefundRemoved', array($refund, (int) $refund->order_id));

		return true;
	}

	/**
	 * Stores the store's credit note PDF for a refund, replacing the one it had.
	 *
	 * @param int    $refundId
	 * @param string $path     The uploaded file
	 * @param string $fileName Its name on the uploader's computer
	 * @param int    $userId
	 * @return object The refund
	 * @throws KenedoValidationException
	 */
	public static function storeCreditNote($refundId, $path, $fileName, $userId = 0) {

		$refund = self::get($refundId);
		if (!$refund) {
			throw new KenedoValidationException(KText::_('REFUND_NOT_FOUND', 'There is no such refund.'));
		}

		if (!is_file($path) || filesize($path) === 0) {
			throw new KenedoValidationException(KText::_('CREDIT_NOTE_NO_FILE', 'Choose the credit note PDF.'));
		}
		if (filesize($path) > self::MAX_FILE_SIZE) {
			throw new KenedoValidationException(KText::_('CREDIT_NOTE_TOO_LARGE', 'The file is larger than 10 MB.'));
		}
		$handle = fopen($path, 'rb');
		$head = $handle ? (string) fread($handle, 5) : '';
		if ($handle) {
			fclose($handle);
		}
		if ($head !== '%PDF-') {
			throw new KenedoValidationException(KText::_('CREDIT_NOTE_NOT_PDF', 'The credit note must be a PDF file.'));
		}

		KenedoObserver::triggerEvent('onConfigboxBeforeCreditNoteUpload', array($refund, $path, (string) $fileName));

		$dir = self::getDir();
		$stored = 'credit_note_'.(int) $refund->order_id.'_'.(int) $refund->id.'_'.bin2hex(random_bytes(8)).'.pdf';

		if (!copy($path, $dir.'/'.$stored)) {
			throw new KenedoSystemException('Could not store the credit note in "'.$dir.'".');
		}

		self::deleteCreditNoteFile($refund);

		$name = preg_replace('/[^\p{L}\p{N}._ -]/u', '_', basename((string) $fileName));
		if ($name === '' || strtolower(substr($name, -4)) !== '.pdf') {
			$name = rtrim($name, '.').'.pdf';
		}

		$row = (object) array(
			'id' => (int) $refund->id,
			'credit_note_file' => $stored,
			'credit_note_name' => $name,
			'credit_note_uploaded_at' => KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'),
			'credit_note_uploaded_by' => (int) $userId,
			'updated_at' => KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'),
		);
		KenedoPlatform::getDb()->updateObject('#__cbx_order_refund', $row, 'id');

		$refund = self::get($refundId);
		KenedoObserver::triggerEvent('onConfigboxAfterCreditNoteUpload', array($refund));

		return $refund;
	}

	/**
	 * Removes a refund's credit note.
	 *
	 * @param int $refundId
	 * @return bool
	 */
	public static function removeCreditNote($refundId) {
		$refund = self::get($refundId);
		if (!$refund || empty($refund->credit_note_file)) {
			return false;
		}
		self::deleteCreditNoteFile($refund);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_order_refund` SET `credit_note_file` = NULL, `credit_note_name` = NULL, `credit_note_uploaded_at` = NULL, `credit_note_uploaded_by` = NULL, `updated_at` = :now WHERE `id` = :id",
			array('now' => KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'), 'id' => (int) $refundId));
		$db->query();
		return true;
	}

	/**
	 * @param object $refund
	 * @return string The credit note's path, '' when there is none
	 */
	public static function getCreditNotePath($refund) {
		if (empty($refund->credit_note_file)) {
			return '';
		}
		$path = self::getDir().'/'.basename((string) $refund->credit_note_file);
		return is_file($path) ? $path : '';
	}

	/**
	 * Sends a refund's credit note and ends the request. Callers check who may read it.
	 *
	 * @param object $refund
	 * @return bool false when there is none
	 */
	public static function sendCreditNote($refund) {
		$path = self::getCreditNotePath($refund);
		if ($path === '') {
			return false;
		}
		ConfigboxCommerceInvoice::sendFile($path, (string) $refund->credit_note_name, 'application/pdf');
		return true;
	}

	/**
	 * @return string The private folder of the credit notes - inside the customer data's private folder, which the web
	 *                server does not serve
	 */
	public static function getDir() {
		$dir = KenedoPlatform::p()->getDirDataCustomer().'/private/credit_notes';
		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}
		return $dir;
	}

	protected static function deleteCreditNoteFile($refund) {
		$path = self::getCreditNotePath($refund);
		if ($path !== '') {
			unlink($path);
		}
	}

	/**
	 * Each line's net and tax per rate, with its share of a discount on the whole order (the discount's rows per rate,
	 * spread over the lines of that rate by their net).
	 *
	 * @param int $orderId
	 * @return array[] line id => rate key => rate, taxable, tax
	 */
	protected static function getLineShares($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `line_id`, `rate`, SUM(`taxable_amount`) AS `taxable`, SUM(`tax_amount`) AS `tax` FROM `#__cbx_order_tax_rate`
			WHERE `order_id` = :id GROUP BY `line_id`, `rate`", array('id' => (int) $orderId));
		$rows = (array) $db->loadObjectList();

		$shares = array();
		$discounts = array();
		$sums = array();

		foreach ($rows as $row) {
			$key = number_format((float) $row->rate, 4, '.', '');
			if ($row->line_id === null) {
				$discounts[$key] = array('taxable' => (float) $row->taxable, 'tax' => (float) $row->tax);
				continue;
			}
			$shares[(int) $row->line_id][$key] = array('rate' => (float) $row->rate, 'taxable' => (float) $row->taxable, 'tax' => (float) $row->tax);
			$sums[$key] = (isset($sums[$key]) ? $sums[$key] : 0.0) + (float) $row->taxable;
		}

		// An order without tax rows (VAT-free): its lines' nets, tax 0
		if (!$rows) {
			$db->setPreparedQuery("SELECT `id`, `line_total_net` FROM `#__cbx_order_line` WHERE `order_id` = :id", array('id' => (int) $orderId));
			foreach ((array) $db->loadObjectList() as $line) {
				$shares[(int) $line->id]['0.0000'] = array('rate' => 0.0, 'taxable' => (float) $line->line_total_net, 'tax' => 0.0);
			}
			$db->setPreparedQuery("SELECT `total_discount` FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
			$discount = (float) $db->loadResult();
			if ($discount != 0.0) {
				$sum = 0.0;
				foreach ($shares as $lineShares) {
					$sum += $lineShares['0.0000']['taxable'];
				}
				foreach ($shares as $lineId => $lineShares) {
					$shares[$lineId]['0.0000']['taxable'] -= ($sum != 0.0) ? $discount * $lineShares['0.0000']['taxable'] / $sum : 0.0;
				}
			}
			return $shares;
		}

		foreach ($discounts as $key => $discount) {
			if (empty($sums[$key])) {
				continue;
			}
			foreach ($shares as $lineId => $lineShares) {
				if (isset($lineShares[$key])) {
					$part = $lineShares[$key]['taxable'] / $sums[$key];
					$shares[$lineId][$key]['taxable'] += $discount['taxable'] * $part;
					$shares[$lineId][$key]['tax'] += $discount['tax'] * $part;
				}
			}
		}

		return $shares;
	}

	/**
	 * What is left of the order's figures per rate: its tax rows, less what its refunds took back already.
	 *
	 * @param int $orderId
	 * @return array[] rate key => rate, taxable, tax
	 */
	protected static function getRemainingByRate($orderId) {

		$left = array();
		foreach (self::getLineShares($orderId) as $lineShares) {
			foreach ($lineShares as $key => $share) {
				if (!isset($left[$key])) {
					$left[$key] = array('rate' => $share['rate'], 'taxable' => 0.0, 'tax' => 0.0);
				}
				$left[$key]['taxable'] += $share['taxable'];
				$left[$key]['tax'] += $share['tax'];
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT tr.`rate`, SUM(tr.`taxable`) AS `taxable`, SUM(tr.`tax`) AS `tax` FROM `#__cbx_tax_reversal` AS tr
			WHERE tr.`doc_type` = 'order' AND tr.`order_id` = :id AND tr.`source` = 'refund' GROUP BY tr.`rate`", array('id' => (int) $orderId));
		foreach ((array) $db->loadObjectList() as $row) {
			$key = number_format((float) $row->rate, 4, '.', '');
			if (isset($left[$key])) {
				$left[$key]['taxable'] -= (float) $row->taxable;
				$left[$key]['tax'] -= (float) $row->tax;
			}
		}

		return $left;
	}

	// =================================================================================================================
	// Privacy (ConfigboxPrivacy area `refunds`)
	// =================================================================================================================

	/**
	 * The subject's refunds with their lines, the invoices of their Commerce orders, and the credit note and invoice
	 * files.
	 *
	 * @param array $subject ConfigboxPrivacy subject
	 * @return array rows, files
	 */
	public static function collectForPrivacy($subject) {

		$partyIds = array_map('intval', (array) $subject['partyIds']);
		if (!$partyIds) {
			return array('rows' => array(), 'files' => array());
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_order` WHERE `customer_party_id` IN (:ids) OR `author_party_id` IN (:ids2)", array('ids' => $partyIds, 'ids2' => $partyIds));
		$orderIds = array_map('intval', (array) $db->loadResultList());
		if (!$orderIds) {
			return array('rows' => array(), 'files' => array());
		}

		$rows = array();
		$files = array();

		if (ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			$db->setPreparedQuery("SELECT 'invoice' AS `record`, i.* FROM `#__cbx_invoice` AS i WHERE i.`order_id` IN (:ids) ORDER BY i.`id`", array('ids' => $orderIds));
			foreach ((array) $db->loadAssocList() as $row) {
				if (!empty($row['file']) && is_file(ConfigboxCommerceInvoice::getDir().'/'.$row['file'])) {
					$files[] = ConfigboxCommerceInvoice::getDir().'/'.$row['file'];
				}
				$rows[] = $row;
			}
		}

		if (ConfigboxUpdateHelper::tableExists('#__cbx_order_refund')) {
			$db->setPreparedQuery("SELECT 'refund' AS `record`, r.* FROM `#__cbx_order_refund` AS r WHERE r.`order_type` = 'order' AND r.`order_id` IN (:ids) ORDER BY r.`id`", array('ids' => $orderIds));
			foreach ((array) $db->loadAssocList() as $row) {
				$row['lines'] = array_map(function ($line) { return (array) $line; }, self::getLines((int) $row['id']));
				$path = self::getCreditNotePath((object) $row);
				if ($path !== '') {
					$files[] = $path;
				}
				$rows[] = $row;
			}
		}

		return array('rows' => $rows, 'files' => $files);
	}

	/**
	 * Invoices, refunds and credit notes are tax records: anonymising keeps them unchanged.
	 *
	 * @param array $subject
	 * @param array $options
	 * @return array changed, kept, note
	 */
	public static function anonymiseForPrivacy($subject, $options) {
		$collected = self::collectForPrivacy($subject);
		$kept = count($collected['rows']);
		return array(
			'changed' => 0,
			'kept' => $kept,
			'note' => $kept ? KText::_('PRIVACY_REFUNDS_KEPT_NOTE', 'Invoices, refunds and credit notes are tax records and are kept') : '',
		);
	}

}
