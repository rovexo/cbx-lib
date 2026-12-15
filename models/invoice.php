<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The invoices of classic-checkout orders: numbering, storing the PDF (generated or uploaded) and
 * sending it. The PDF itself is made by ConfigboxInvoiceDocument - nowhere else.
 *
 * Files live in <customer data>/private/invoices/<number>_<unique>.pdf; the row in
 * `#__cbcheckout_order_invoices` names the file. The customer and the back office download it through
 * `controller=invoice&order_id=…` as `Invoice_<number>.pdf`.
 */
class ConfigboxModelInvoice extends KenedoModel {

	/**
	 * @param int $orderId
	 * @return object|null The invoice row, with `invoice_number` (prefix and serial) added
	 */
	function getInvoiceData($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT *, CONCAT(`invoice_number_prefix`, `invoice_number_serial`) AS `invoice_number`
			FROM `#__cbcheckout_order_invoices`
			WHERE `order_id` = :orderId", array('orderId' => (int) $orderId));
		return $db->loadObject();
	}

	/**
	 * Stores an uploaded invoice file for an order (invoice generation 'After Manual Upload').
	 *
	 * @param int $orderId
	 * @param int $userId Who released it
	 * @param string $customInvoicePath The uploaded file
	 * @param string $invoiceNumberPrefix
	 * @param string $invoiceNumberSerial
	 * @return object The invoice row
	 * @throws KenedoSystemException|KenedoValidationException
	 */
	function insertInvoice($orderId, $userId, $customInvoicePath, $invoiceNumberPrefix, $invoiceNumberSerial) {

		if (!is_file($customInvoicePath)) {
			throw KenedoSystemException::logged('Could not find custom invoice file in "'.$customInvoicePath.'".');
		}

		if (!$invoiceNumberSerial) {
			throw $this->refuse('invoice_number_serial', KText::_('No invoice number serial entered.'));
		}

		$file = $this->getNewFilePath($invoiceNumberPrefix.$invoiceNumberSerial, pathinfo($customInvoicePath, PATHINFO_EXTENSION));

		if (!rename($customInvoicePath, $file)) {
			throw KenedoSystemException::logged('Could not store invoice file to "'.$file.'".');
		}
		chmod($file, 0755);

		return $this->insertRecord($orderId, $userId, $invoiceNumberPrefix, $invoiceNumberSerial, $file, KenedoTimeHelper::getFormattedOnly('NOW', 'datetime'));
	}

	/**
	 * @param string|null $prefix
	 * @return string The invoice number prefix (the setting, unless one is given)
	 */
	function getInvoicePrefix($prefix = NULL) {
		if (!$prefix) {
			$prefix = CbSettings::getInstance()->get('invoice_number_prefix');
		}
		return (string) $prefix;
	}

	/**
	 * @return int The next serial for the current prefix: one above the highest, at least the start
	 * number of the settings.
	 */
	function getNextInvoiceSerial() {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT MAX(`invoice_number_serial`)
			FROM `#__cbcheckout_order_invoices`
			WHERE `invoice_number_prefix` = :prefix", array('prefix' => $this->getInvoicePrefix()));
		$maxNumber = intval($db->loadResult());

		return max($maxNumber + 1, (int) CbSettings::getInstance()->get('invoice_number_start'));
	}

	/**
	 * Generates the order's invoice: the next number, the PDF, the row - and the e-mail to the customer
	 * when the store sends invoices. An order that has an invoice keeps it (an invoice is never made
	 * again).
	 *
	 * @param int $orderId
	 * @param int $userId Who released it (0: released automatically)
	 * @return object The invoice row
	 * @throws KenedoSystemException
	 */
	function generateInvoice($orderId, $userId = 0) {

		$invoiceData = $this->getInvoiceData($orderId);
		if ($invoiceData) {
			return $invoiceData;
		}

		$prefix = $this->getInvoicePrefix();
		$serial = $this->getNextInvoiceSerial();

		// The invoice date is the moment of release: printed on the invoice and stored with it
		$releasedOn = KenedoTimeHelper::getFormattedOnly('NOW', 'datetime');

		$file = $this->writeInvoice($orderId, $prefix.$serial, $releasedOn);

		$record = $this->insertRecord($orderId, $userId, $prefix, $serial, $file, $releasedOn);

		if (CbSettings::getInstance()->get('send_invoice')) {
			$this->sendInvoiceEmail($record);
		}

		return $record;
	}

	/**
	 * Sends the invoice to the order's billing e-mail address, in the customer's language.
	 *
	 * @param object $invoiceRecord
	 * @return bool
	 */
	function sendInvoiceEmail($invoiceRecord) {

		$orderId = (int) $invoiceRecord->order_id;

		return ConfigboxInvoiceDocument::inOrderLanguage($orderId, function() use ($invoiceRecord, $orderId) {

			$orderRecord = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord($orderId);

			$view = KenedoView::getView('ConfigboxViewEmailinvoice');
			$view->prepareTemplateVars();
			$view->invoiceRecord = $invoiceRecord;
			$view->orderRecord = $orderRecord;
			$emailContent = $view->getViewOutput();

			$emailView = KenedoView::getView('ConfigboxViewEmailtemplate');
			$emailView->prepareTemplateVars();
			$emailView->emailContent = $emailContent;
			$emailBody = $emailView->getViewOutput('default');

			$shopData = ConfigboxStoreHelper::getStoreRecord($orderRecord->store_id);

			return KenedoPlatform::p()->sendEmail(
				$shopData->shopemailsales,
				$shopData->shopname,
				$orderRecord->orderAddress->billing_email,
				KText::sprintf('EMAIL_INVOICE_SUBJECT', $orderRecord->id),
				$emailBody,
				true,
				NULL,
				NULL,
				array($this->getDirInvoices().'/'.$invoiceRecord->file)
			);

		});
	}

	/**
	 * Makes the invoice PDF and stores it.
	 *
	 * @param int $orderId
	 * @param string $invoiceNumber
	 * @param string $invoiceDate UTC 'Y-m-d H:i:s' - the issue date, the same as the invoice record's released_on
	 * @return string The file's path
	 * @throws KenedoSystemException
	 */
	function writeInvoice($orderId, $invoiceNumber, $invoiceDate) {

		$document = ConfigboxInvoiceDocument::render($orderId, $invoiceNumber, $invoiceDate);

		$file = $this->getNewFilePath($invoiceNumber, 'pdf');

		if (file_put_contents($file, $document['pdf']) === false) {
			throw KenedoSystemException::logged('Could not write the generated invoice PDF to "'.$file.'". Check that the folder exists and is writable.');
		}

		return $file;
	}

	/**
	 * @return string The folder the invoice files are stored in
	 */
	function getDirInvoices() {
		return KenedoPlatform::p()->getDirDataCustomer().'/private/invoices';
	}

	/**
	 * A free file name for an invoice: <number>_<unique>.<extension>, the folder created when missing.
	 */
	protected function getNewFilePath($invoiceNumber, $extension) {

		$dir = $this->getDirInvoices();

		if (!is_dir($dir)) {
			mkdir($dir, 0777, true);
		}

		do {
			$file = $dir.'/'.$invoiceNumber.'_'.uniqid().'.'.$extension;
		} while (is_file($file));

		return $file;
	}

	/**
	 * @return object The inserted row
	 * @throws KenedoSystemException
	 */
	protected function insertRecord($orderId, $userId, $prefix, $serial, $file, $releasedOn) {

		$record = new stdClass();
		$record->invoice_number_prefix = $prefix;
		$record->invoice_number_serial = $serial;
		$record->order_id = $orderId;
		$record->file = basename($file);
		$record->original_file = $record->file;
		$record->changed = 0;
		$record->changed_by = 0;
		$record->changed_on = NULL;
		$record->released_by = $userId;
		$record->released_on = $releasedOn;

		$db = KenedoPlatform::getDb();
		if (!$db->insertObject('#__cbcheckout_order_invoices', $record)) {
			throw KenedoSystemException::logged('Could not insert invoice data because of a SQL error: "'.$db->getErrorMsg().'"');
		}

		return $record;
	}

}
