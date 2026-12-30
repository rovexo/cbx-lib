<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Responses;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * ConfigboxCommerceInvoice - the invoice of a Commerce order (`#__cbx_order`), the one place it is made.
 *
 * Until 3.8.410 only classic-checkout orders had invoices (ConfigboxModelInvoice, ConfigboxInvoiceDocument); a Commerce
 * order had its order confirmation only. Now:
 *
 * WHEN. Setting "Invoices for orders" (commerce_invoice_mode): `paid` - issued as soon as the order is paid (a payment
 * provider's answer or "Mark as paid", Commerce2PaymentService); `manual` - only with "Issue invoice" on the back-office
 * order; `off` - never. An order that waits for its online payment or is cancelled gets none. An invoice is issued
 * once and never changes: its PDF is stored when it is issued (as the classic invoice's is).
 *
 * NUMBER. The store's one invoice series: prefix + serial of the settings "Invoice Number Prefix" / "Invoice Number
 * Start", shared with the classic invoices - the next serial is one above the highest of both tables, taken under a
 * database lock and unique per prefix, so the series is sequential and without gaps (nothing deletes an invoice).
 *
 * CONTENT. The `invoice` template of ConfigboxViewCommerce2Quotepdf, as the classic invoice: the store's identity and
 * VAT ID (Store information), the customer with their VAT ID, invoice number, issue date and date of supply (the
 * order's shipping date, else the issue date), the lines, net, the tax per rate with its name (GST, PST - package C)
 * or the exemption note with both VAT IDs, the VIES confirmation line (package B), the certificate of a tax-exempt
 * customer (package C), how it is paid. The e-invoice of the store's format (ConfigboxEInvoice) is stored with it -
 * inside the PDF for ZUGFeRD / Factur-X, as a file of its own otherwise.
 *
 * WHO GETS IT. The customer: on their order page (download), and by e-mail with the PDF attached when the store sends
 * invoices (setting "Send invoice via email"). The back office: on the order.
 *
 * Events:
 *   onConfigboxBeforeIssueInvoice($orderId, $userId)  throw a KenedoValidationException to stop it
 *   onConfigboxAfterIssueInvoice($invoice, $orderId)  the invoice row (files written)
 *   onConfigboxEInvoiceReady($invoice, $format, $xml, $fileName)  the e-invoice is stored - where a store's own
 *                                                    code hands it to a Peppol access point or another channel
 *
 * @see docs/admin-guide/orders/issue-invoices.md, docs/customization/com_configbox_invoices_and_refunds.md
 */
class ConfigboxCommerceInvoice {

	const MODE_PAID = 'paid';
	const MODE_MANUAL = 'manual';
	const MODE_OFF = 'off';

	const LOCK = 'cbx_invoice_number';

	/**
	 * @return string paid | manual | off
	 */
	public static function getMode() {
		// Switched off (Settings, Legal and tax: "Invoices for checkout orders"): the mode is kept for switching back on
		if (!ConfigboxComplianceRules::isFeatureOn('invoices')) {
			return self::MODE_OFF;
		}
		$mode = (string) CbSettings::getInstance()->get('commerce_invoice_mode');
		return in_array($mode, array(self::MODE_PAID, self::MODE_MANUAL, self::MODE_OFF), true) ? $mode : self::MODE_MANUAL;
	}

	/**
	 * @param int $orderId
	 * @return object|null The invoice row
	 */
	public static function getForOrder($orderId) {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_invoice` WHERE `order_id` = :id", array('id' => (int) $orderId));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/**
	 * Why the order cannot get an invoice now - '' when it can.
	 *
	 * @param object $order The order row
	 * @return string
	 */
	public static function getRefusal($order) {
		if (!$order) {
			return KText::_('ORDER_NOT_FOUND', 'There is no such order.');
		}
		if (self::getMode() === self::MODE_OFF) {
			return KText::_('INVOICE_COMMERCE_OFF', 'Invoices for orders are switched off in Settings, Invoicing.');
		}
		if (!empty($order->awaiting_payment) || ConfigboxCommerce2Provisional::isProvisional($order)) {
			return KText::_('INVOICE_COMMERCE_PROVISIONAL', 'The order waits for its online payment.');
		}
		if ((string) $order->status === 'cancelled') {
			return KText::_('INVOICE_COMMERCE_CANCELLED', 'The order is cancelled.');
		}
		return '';
	}

	/**
	 * Issues the order's invoice: the next number, the PDF (and e-invoice), the row - and the e-mail to the customer
	 * when the store sends invoices. An order that has an invoice keeps it.
	 *
	 * @param int $orderId
	 * @param int $userId Who issued it (0: automatically)
	 * @return object The invoice row
	 * @throws KenedoValidationException when the order cannot get one
	 */
	public static function issue($orderId, $userId = 0) {

		$existing = self::getForOrder($orderId);
		if ($existing) {
			return $existing;
		}

		$order = ConfigboxCommerce2OrderMail::getOrder($orderId);
		$refusal = self::getRefusal($order);
		if ($refusal !== '') {
			throw new KenedoValidationException($refusal);
		}

		KenedoObserver::triggerEvent('onConfigboxBeforeIssueInvoice', array((int) $orderId, (int) $userId));

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT GET_LOCK('".self::LOCK."', 15)");
		if ((int) $db->loadResult() !== 1) {
			throw new KenedoValidationException(KText::_('INVOICE_COMMERCE_BUSY', 'Another invoice is being issued just now. Please try again in a moment.'));
		}

		try {
			// Again under the lock: a payment's return and its webhook may both have got here
			$existing = self::getForOrder($orderId);
			if ($existing) {
				return $existing;
			}

			$prefix = (string) CbSettings::getInstance()->get('invoice_number_prefix');
			$serial = self::nextSerial($prefix);
			$issuedAt = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');
			$supplyDate = !empty($order->shipped_at) ? substr((string) $order->shipped_at, 0, 10) : substr($issuedAt, 0, 10);

			$row = (object) array(
				'order_id' => (int) $orderId,
				'number_prefix' => $prefix,
				'number_serial' => $serial,
				'invoice_number' => $prefix.$serial,
				'issued_at' => $issuedAt,
				'supply_date' => $supplyDate,
				'issued_by' => (int) $userId,
				'currency' => (string) $order->currency,
				'total_net' => (float) $order->total_net,
				'total_tax' => (float) $order->total_tax,
				'total_gross' => (float) $order->total_gross,
				'file' => '',
			);
			if (!$db->insertObject('#__cbx_invoice', $row, 'id')) {
				throw new KenedoSystemException('The invoice of order '.(int) $orderId.' could not be stored: '.$db->getErrorMsg());
			}
		}
		finally {
			$db->setQuery("SELECT RELEASE_LOCK('".self::LOCK."')");
			$db->loadResult();
		}

		// The number is the order's now. Making the files can fail (a full disk); a download makes them again.
		try {
			$row = self::writeFiles($row);
		}
		catch (Throwable $e) {
			KLog::log('Invoice '.$row->invoice_number.' of order '.(int) $orderId.': the files could not be written: '.$e->getMessage(), 'error');
		}

		KenedoObserver::triggerEvent('onConfigboxAfterIssueInvoice', array($row, (int) $orderId));

		if (CbSettings::getInstance()->get('send_invoice')) {
			self::mail($row);
		}

		return $row;
	}

	/**
	 * The order was paid (Commerce2PaymentService): issued now when the store issues invoices on payment. Never fails
	 * the payment - a problem is logged.
	 *
	 * @param int $orderId
	 */
	public static function onOrderPaid($orderId) {
		if (self::getMode() !== self::MODE_PAID || !ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			return;
		}
		try {
			self::issue($orderId, 0);
		}
		catch (Throwable $e) {
			KLog::log('No invoice for paid order '.(int) $orderId.': '.$e->getMessage(), 'warning');
		}
	}

	/**
	 * The next serial of a prefix: one above the highest of the classic and the Commerce invoices, at least the
	 * setting's start number. Call it under the lock (issue()).
	 *
	 * @param string $prefix
	 * @return int
	 */
	public static function nextSerial($prefix) {

		$db = KenedoPlatform::getDb();
		$max = 0;

		$db->setPreparedQuery("SELECT MAX(`invoice_number_serial`) FROM `#__cbx_classic_order_invoices` WHERE `invoice_number_prefix` = :prefix", array('prefix' => (string) $prefix));
		$max = max($max, (int) $db->loadResult());

		if (ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			$db->setPreparedQuery("SELECT MAX(`number_serial`) FROM `#__cbx_invoice` WHERE `number_prefix` = :prefix", array('prefix' => (string) $prefix));
			$max = max($max, (int) $db->loadResult());
		}

		return max($max + 1, (int) CbSettings::getInstance()->get('invoice_number_start'));
	}

	/**
	 * The order in the shape the document templates read (Commerce2QuoteDocument::orderAsDocument(), the store's
	 * prices), plus what only an invoice has (`invoice`, as ConfigboxInvoiceDocument::asDocument() gives it).
	 *
	 * @param int $orderId
	 * @param object $invoice The invoice row
	 * @return array
	 */
	public static function asDocument($orderId, $invoice) {

		$doc = Commerce2QuoteDocument::orderAsDocument($orderId);
		$order = ConfigboxCommerce2OrderMail::getOrder($orderId);
		$treatment = ConfigboxTaxTreatment::forSalesOrder((int) $orderId);

		$paid = ((int) $order->paid === 1 && !empty($order->paid_on));
		$paymentDays = (int) CbSettings::getInstance()->get('invoice_payment_days');
		$exemptKind = '';
		if ($treatment->exempt) {
			$exemptKind = ($treatment->kind === ConfigboxTaxTreatment::INTRA_EU_EXEMPT) ? 'intra-eu' : (($treatment->kind === ConfigboxTaxTreatment::EXPORT_EXEMPT) ? 'export' : 'customer');
		}

		$doc['quoteNumber'] = (string) $invoice->invoice_number;
		$doc['createdAt'] = (string) $invoice->issued_at;
		$doc['invoice'] = array(
			'kind' => 'commerce',
			'number' => (string) $invoice->invoice_number,
			'date' => (string) $invoice->issued_at,
			'deliveryDate' => !empty($invoice->supply_date) ? $invoice->supply_date.' 12:00:00' : (string) $invoice->issued_at,
			'orderId' => (int) $orderId,
			'orderNumber' => (string) $order->order_number,
			'orderDate' => (string) $order->created_at,
			'customerNumber' => (int) $order->customer_party_id,
			'paymentMethod' => self::paymentMethodTitle($order),
			'paidOn' => $paid ? (string) $order->paid_on : '',
			'paymentKind' => $paid ? 'paid' : self::paymentKind($order),
			'paymentDays' => $paymentDays,
			'dueDate' => (!$paid && $paymentDays > 0) ? gmdate('Y-m-d H:i:s', strtotime($invoice->issued_at.' UTC') + $paymentDays * 86400) : '',
			'taxExempt' => $exemptKind,
			'taxNote' => (string) $treatment->note,
			'customerVatId' => (string) $treatment->buyerVatId,
			'sellerVatId' => (string) $treatment->sellerVatId,
			'vatIdCheck' => !empty($treatment->vatIdCheck) ? array('status' => (string) $treatment->vatIdCheck->status, 'checkedAt' => (string) $treatment->vatIdCheck->checkedAt, 'ref' => (string) $treatment->vatIdCheck->ref) : null,
			'buyerReference' => self::getBuyerReference($order),
			'customerReference' => ($order->customer_reference !== null) ? (string) $order->customer_reference : '',
		);

		return $doc;
	}

	/**
	 * The buyer reference (EN 16931 BT-10, the Leitweg-ID of German authorities): the order's, else the customer's own,
	 * else that of the customer's company.
	 *
	 * @param object $order
	 * @return string
	 */
	public static function getBuyerReference($order) {
		if (isset($order->buyer_reference) && trim((string) $order->buyer_reference) !== '') {
			return trim((string) $order->buyer_reference);
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `buyer_reference` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $order->customer_party_id));
		$own = trim((string) $db->loadResult());
		if ($own !== '') {
			return $own;
		}
		$company = ConfigboxCommerce2Company::getCompanyForParty((int) $order->customer_party_id);
		if ($company && isset($company->buyer_reference) && trim((string) $company->buyer_reference) !== '') {
			return trim((string) $company->buyer_reference);
		}
		return '';
	}

	/**
	 * What the e-invoice formats need besides the document (ConfigboxEInvoiceData::fromDocument()).
	 *
	 * @param int $orderId
	 * @param object $invoice
	 * @param array $document
	 * @return array
	 */
	public static function getEInvoiceContext($orderId, $invoice, array $document) {
		$order = ConfigboxCommerce2OrderMail::getOrder($orderId);
		$recipient = ConfigboxCommerce2OrderMail::getCustomerRecipient($order);
		return array(
			'store' => ConfigboxStoreHelper::getStoreRecord(),
			'treatment' => ConfigboxTaxTreatment::forSalesOrder((int) $orderId),
			'supplyDate' => !empty($invoice->supply_date) ? (string) $invoice->supply_date : substr((string) $invoice->issued_at, 0, 10),
			'buyerReference' => $document['invoice']['buyerReference'],
			'orderReference' => ($document['invoice']['customerReference'] !== '') ? $document['invoice']['customerReference'] : (string) $order->order_number,
			'buyerEmail' => $recipient ? (string) $recipient['email'] : '',
		);
	}

	/**
	 * The invoice's view, prepared - ready for getViewOutput('invoice').
	 *
	 * @param int $orderId
	 * @param object $invoice
	 * @return ConfigboxViewCommerce2Quotepdf
	 */
	public static function getView($orderId, $invoice) {
		/** @var ConfigboxViewCommerce2Quotepdf $view */
		$view = KenedoView::getView('ConfigboxViewCommerce2Quotepdf');
		$view->layout = 'invoice';
		$view->quote = self::asDocument($orderId, $invoice);
		$view->prepareTemplateVars();
		return $view;
	}

	/**
	 * @param object $invoice
	 * @return string The invoice's HTML (what the PDF is made from) in the customer's language
	 */
	public static function getHtml($invoice) {
		$orderId = (int) $invoice->order_id;
		return Commerce2QuoteDocument::inCustomerLanguage('order', $orderId, function () use ($orderId, $invoice) {
			return self::getView($orderId, $invoice)->getViewOutput('invoice');
		});
	}

	/**
	 * Makes the PDF and the e-invoice and stores them - the PDF with the XML inside for an embedded format (PDF/A-3).
	 * A format that cannot carry this invoice (a second tax that is not VAT) leaves the e-invoice out; the PDF is made
	 * as always.
	 *
	 * @param object $invoice
	 * @return object The invoice row, updated
	 * @throws Exception
	 */
	public static function writeFiles($invoice) {

		$orderId = (int) $invoice->order_id;

		$result = Commerce2QuoteDocument::inCustomerLanguage('order', $orderId, function () use ($orderId, $invoice) {

			$view = self::getView($orderId, $invoice);
			$html = $view->getViewOutput('invoice');
			$format = ConfigboxEInvoice::getActiveFormat();
			$einvoice = null;

			if ($format) {
				$document = $view->quote;
				$einvoice = ConfigboxEInvoice::build($format, $document, self::getEInvoiceContext($orderId, $invoice, $document));
				if ($einvoice['problem'] !== '') {
					KLog::log('Invoice '.$invoice->invoice_number.': no '.$format->key.' e-invoice - '.$einvoice['problem'], 'warning');
				}
			}

			if ($format && $einvoice && $einvoice['xml'] !== '' && $format->isEmbedded()) {
				$pdf = ConfigboxDomPdfHelper::renderPdfA($html, $view, array(array(
					'content' => $einvoice['xml'], 'name' => $einvoice['fileName'], 'description' => 'Invoice '.$invoice->invoice_number,
					'mime' => $format->getMimeType(), 'relationship' => $format->getAfRelationship(),
				)), $format->getXmpRdf($einvoice['data']), KText::_('Invoice').' '.$invoice->invoice_number);
			}
			else {
				$pdf = ConfigboxDomPdfHelper::render($html, $view)->output();
			}

			return array('pdf' => $pdf, 'format' => $format, 'einvoice' => $einvoice);
		});

		$dir = self::getDir();
		$base = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $invoice->invoice_number).'_'.bin2hex(random_bytes(6));

		if (file_put_contents($dir.'/'.$base.'.pdf', $result['pdf']) === false) {
			throw new KenedoSystemException('Could not write the invoice PDF to "'.$dir.'".');
		}

		$update = (object) array('id' => (int) $invoice->id, 'file' => $base.'.pdf');
		$invoice->file = $update->file;

		$format = $result['format'];
		$einvoice = $result['einvoice'];
		if ($format && $einvoice && $einvoice['xml'] !== '') {
			file_put_contents($dir.'/'.$base.'.xml', $einvoice['xml']);
			$update->einvoice_format = $format->key;
			$update->einvoice_file = $base.'.xml';
			$invoice->einvoice_format = $update->einvoice_format;
			$invoice->einvoice_file = $update->einvoice_file;
		}

		KenedoPlatform::getDb()->updateObject('#__cbx_invoice', $update, 'id');

		if ($format && $einvoice && $einvoice['xml'] !== '') {
			KenedoObserver::triggerEvent('onConfigboxEInvoiceReady', array($invoice, $format, $einvoice['xml'], $einvoice['fileName']));
		}

		return $invoice;
	}

	/**
	 * @return string The folder of the invoice files (the classic invoices' folder - private, not served)
	 */
	public static function getDir() {
		$dir = KenedoPlatform::p()->getDirDataCustomer().'/private/invoices';
		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}
		return $dir;
	}

	/**
	 * @param object $invoice
	 * @return string The stored PDF's path - written now when it is missing
	 */
	public static function getPdfPath($invoice) {
		if ((string) $invoice->file === '' || !is_file(self::getDir().'/'.$invoice->file)) {
			$invoice = self::writeFiles($invoice);
		}
		return self::getDir().'/'.$invoice->file;
	}

	/**
	 * The e-invoice XML of the invoice: the stored one, else made now in the store's format (and stored). '' when the
	 * store chose none or the format cannot carry this invoice.
	 *
	 * @param object $invoice
	 * @return array xml, fileName, format (key), problem
	 */
	public static function getEInvoice($invoice) {

		$dir = self::getDir();
		if (!empty($invoice->einvoice_file) && is_file($dir.'/'.$invoice->einvoice_file)) {
			$format = ConfigboxEInvoice::getFormat((string) $invoice->einvoice_format);
			$xml = (string) file_get_contents($dir.'/'.$invoice->einvoice_file);
			$name = $format ? $format->getFileName(array('number' => $invoice->invoice_number)) : 'Invoice_'.$invoice->invoice_number.'.xml';
			return array('xml' => $xml, 'fileName' => $name, 'format' => (string) $invoice->einvoice_format, 'problem' => '');
		}

		$format = ConfigboxEInvoice::getActiveFormat();
		if (!$format) {
			return array('xml' => '', 'fileName' => '', 'format' => '', 'problem' => '');
		}

		$orderId = (int) $invoice->order_id;
		$result = Commerce2QuoteDocument::inCustomerLanguage('order', $orderId, function () use ($orderId, $invoice, $format) {
			$document = self::asDocument($orderId, $invoice);
			return ConfigboxEInvoice::build($format, $document, self::getEInvoiceContext($orderId, $invoice, $document));
		});

		// Stored for a format of its own; an embedded one belongs in the PDF, which was made before the format was chosen
		if ($result['xml'] !== '' && !$format->isEmbedded()) {
			$file = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $invoice->invoice_number).'_'.bin2hex(random_bytes(6)).'.xml';
			file_put_contents($dir.'/'.$file, $result['xml']);
			$row = (object) array('id' => (int) $invoice->id, 'einvoice_format' => $format->key, 'einvoice_file' => $file);
			KenedoPlatform::getDb()->updateObject('#__cbx_invoice', $row, 'id');
		}

		return array('xml' => $result['xml'], 'fileName' => $result['fileName'], 'format' => $format->key, 'problem' => $result['problem']);
	}

	/**
	 * Sends the stored PDF to the browser and ends the request.
	 *
	 * @param object $invoice
	 */
	public static function sendPdf($invoice) {
		if (KRequest::getString('document_format') === 'html') {
			header('Content-Type: text/html; charset=utf-8');
			echo self::getHtml($invoice);
			KenedoPlatform::p()->endRequest();
			return;
		}
		self::sendFile(self::getPdfPath($invoice), 'Invoice_'.preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $invoice->invoice_number).'.pdf', 'application/pdf');
	}

	/**
	 * Sends the e-invoice XML to the browser (or a 404 text when there is none) and ends the request.
	 *
	 * @param object $invoice
	 */
	public static function sendXml($invoice) {
		$einvoice = self::getEInvoice($invoice);
		while (ob_get_level()) {
			ob_end_clean();
		}
		if ($einvoice['xml'] === '') {
			http_response_code(404);
			header('Content-Type: text/plain; charset=utf-8');
			echo ($einvoice['problem'] !== '') ? $einvoice['problem'] : 'No e-invoice.';
			KenedoPlatform::p()->endRequest();
			return;
		}
		$response = Cbx::get(Responses::class)->download($einvoice['xml'], preg_replace('/[^A-Za-z0-9._-]/', '_', $einvoice['fileName']), 'application/xml; charset=utf-8')
			->setHeader('Content-Length', (string) strlen($einvoice['xml']))
			->setHeader('Cache-Control', 'private, no-store');

		Cbx::get(Kernel::class)->endTask($response);
	}

	/**
	 * Sends a file as a download. The task ends here (Kernel::endTask()): the call does not come back.
	 *
	 * @param string $path
	 * @param string $fileName
	 * @param string $mime
	 */
	public static function sendFile($path, $fileName, $mime) {

		$response = Cbx::get(Responses::class)->file($path, $fileName, $mime)
			->setHeader('Content-Length', (string) filesize($path))
			->setHeader('Cache-Control', 'private, no-store');

		Cbx::get(Kernel::class)->endTask($response);
	}

	/**
	 * Mails the invoice to the customer with the PDF (and a separate e-invoice file) attached, in their language. The
	 * text is the classic invoice mail's (template emailcommerceinvoice, texts EMAIL_INVOICE_*).
	 *
	 * @param object $invoice
	 * @return bool
	 */
	public static function mail($invoice) {

		$orderId = (int) $invoice->order_id;
		$order = ConfigboxCommerce2OrderMail::getOrder($orderId);
		$recipient = $order ? ConfigboxCommerce2OrderMail::getCustomerRecipient($order) : null;

		if (!$recipient || ConfigboxCommerce2OrderMail::isSilent($order)) {
			return false;
		}

		try {
			$attachments = array(self::getPdfPath($invoice));
			$einvoice = self::getEInvoice($invoice);
			$format = ConfigboxEInvoice::getFormat($einvoice['format']);
			$xmlFile = '';
			if ($einvoice['xml'] !== '' && $format && !$format->isEmbedded()) {
				// A folder of its own, so the attachment carries the format's file name
				$xmlDir = sys_get_temp_dir().'/cbx-einvoice-'.bin2hex(random_bytes(6));
				mkdir($xmlDir, 0700);
				$xmlFile = $xmlDir.'/'.preg_replace('/[^A-Za-z0-9._-]/', '_', $einvoice['fileName']);
				file_put_contents($xmlFile, $einvoice['xml']);
				$attachments[] = $xmlFile;
			}

			$sent = ConfigboxCommerce2OrderMail::inLanguage($recipient['language'], function () use ($invoice, $order, $recipient, $attachments) {

				$view = KenedoView::getView('ConfigboxViewEmailcommerceinvoice');
				$view->invoice = $invoice;
				$view->order = $order;
				$view->recipient = $recipient;
				$view->prepareTemplateVars();
				$content = $view->getViewOutput();

				$frame = KenedoView::getView('ConfigboxViewEmailtemplate');
				$frame->prepareTemplateVars();
				$frame->emailContent = $content;

				$store = ConfigboxStoreHelper::getStoreRecord();

				return KenedoPlatform::p()->sendEmail(
					$store->shopemailsales, $store->shopname, $recipient['email'],
					KText::sprintf('EMAIL_INVOICE_SUBJECT', $order->order_number),
					$frame->getViewOutput('default'), true, null, null, $attachments
				);
			});

			if ($xmlFile !== '' && is_file($xmlFile)) {
				unlink($xmlFile);
				rmdir(dirname($xmlFile));
			}

			if ($sent) {
				$row = (object) array('id' => (int) $invoice->id, 'emailed_at' => KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'));
				KenedoPlatform::getDb()->updateObject('#__cbx_invoice', $row, 'id');
			}
			return (bool) $sent;
		}
		catch (Throwable $e) {
			KLog::log('Invoice '.$invoice->invoice_number.' could not be mailed: '.$e->getMessage(), 'error');
			return false;
		}
	}

	protected static function paymentMethodTitle($order) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `provider_key` FROM `#__cbx_payment` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1", array('id' => (int) $order->id));
		$key = (string) $db->loadResult();
		if ($key === '' && !empty($order->payment_provider_key)) {
			$key = (string) $order->payment_provider_key;
		}
		if ($key === '') {
			return !empty($order->ordered_on_account) ? KText::_('INVOICE_COMMERCE_ON_ACCOUNT', 'On account') : '';
		}
		try {
			return (string) Commerce2PaymentProviderRegistry::getProvider($key)->getTitle();
		}
		catch (Throwable $e) {
			return $key;
		}
	}

	/**
	 * How an unpaid order's invoice asks for the money: transfer (on account, or an offline method: invoice, bank transfer), else unknown - never a transfer request the customer may not owe that way.
	 */
	protected static function paymentKind($order) {
		if (!empty($order->ordered_on_account)) {
			return 'transfer';
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `provider_key` FROM `#__cbx_payment` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1", array('id' => (int) $order->id));
		$key = (string) $db->loadResult();
		if ($key === '') {
			return 'unknown';
		}
		try {
			return Commerce2PaymentProviderRegistry::getProvider($key)->isOffline() ? 'transfer' : 'unknown';
		}
		catch (Throwable $e) {
			return 'unknown';
		}
	}

}
