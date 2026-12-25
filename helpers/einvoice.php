<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEInvoice - e-invoices to EN 16931 for the store's invoices: which formats there are, which one the store
 * chose (setting "E-invoice format"), and the file of one invoice.
 *
 * FORMATS ARE AN OPEN SET. The shipped ones live in einvoice/formats/<key>/format.php:
 *   facturx    ZUGFeRD 2.x / Factur-X 1.0, profile EN 16931 - CII inside the PDF/A-3 invoice
 *   xrechnung  XRechnung 3.0, CII syntax - a file of its own
 *   peppol     Peppol BIS Billing 3.0, UBL syntax - a file of its own, for the store's Peppol access point
 * A store adds one (or replaces one under the same key) as <customization>/einvoice_formats/<key>/format.php with a
 * class ConfigboxEInvoiceFormat<Key> extending ConfigboxEInvoiceFormat (or ConfigboxEInvoiceCii / ConfigboxEInvoiceUbl).
 * The event onConfigboxEInvoiceFormats(&$formats) adds or removes formats in code.
 *
 * WHAT EN 16931 CANNOT CARRY: it is a VAT standard. An invoice with a second tax that is not VAT (PST, QST, a
 * sales tax) gets no e-invoice (getProblem()); the PDF is made as always and the back office says why there is no XML.
 *
 * SENDING is not CBX's job: the files are made, stored with the invoice and offered for download; Peppol delivery goes
 * through the store's access point.
 *
 * @see docs/admin-guide/orders/issue-invoices.md, docs/customization/com_configbox_invoices_and_refunds.md
 */
class ConfigboxEInvoice {

	/** @var ConfigboxEInvoiceFormat[]|null */
	protected static $formats = null;

	/**
	 * @return ConfigboxEInvoiceFormat[] key => format; the store's own first, then the shipped ones
	 */
	public static function getFormats() {

		if (self::$formats !== null) {
			return self::$formats;
		}

		$formats = array();

		$dirs = array(
			KenedoPlatform::p()->getDirCustomization().'/einvoice_formats',
			KenedoPlatform::p()->getComponentDir('com_configbox').'/einvoice/formats',
		);

		foreach ($dirs as $base) {
			if (!is_dir($base)) {
				continue;
			}
			foreach (scandir($base) as $key) {
				if ($key[0] === '.' || isset($formats[$key]) || !is_file($base.'/'.$key.'/format.php')) {
					continue;
				}
				$className = 'ConfigboxEInvoiceFormat'.ucfirst($key);
				if (!class_exists($className, false)) {
					require_once($base.'/'.$key.'/format.php');
				}
				if (class_exists($className, false) && is_subclass_of($className, 'ConfigboxEInvoiceFormat')) {
					$format = new $className();
					$format->key = $key;
					$formats[$key] = $format;
				}
				else {
					KLog::log('E-invoice: format folder "'.$key.'" has no class '.$className.' extending ConfigboxEInvoiceFormat.', 'error');
				}
			}
		}

		KenedoObserver::triggerEvent('onConfigboxEInvoiceFormats', array(&$formats));

		self::$formats = $formats;
		return self::$formats;
	}

	/**
	 * @param string $key
	 * @return ConfigboxEInvoiceFormat|null
	 */
	public static function getFormat($key) {
		$formats = self::getFormats();
		return ($key !== '' && isset($formats[$key])) ? $formats[$key] : null;
	}

	/**
	 * @return string[] The setting's choices: '' none, then each format
	 */
	public static function getFormatChoices() {
		$choices = array('' => KText::_('EINVOICE_FORMAT_NONE', 'None - PDF only'));
		foreach (self::getFormats() as $key => $format) {
			$choices[$key] = $format->getLabel();
		}
		return $choices;
	}

	/**
	 * @return ConfigboxEInvoiceFormat|null The format the store chose, null for none
	 */
	public static function getActiveFormat() {
		// Switched off (Settings, Legal and tax: "E-invoices", or the invoices it needs): the format is kept
		if (!ConfigboxComplianceRules::isFeatureOn('invoices') || !ConfigboxComplianceRules::isFeatureOn('einvoices')) {
			return null;
		}
		return self::getFormat((string) CbSettings::getInstance()->get('einvoice_format'));
	}

	/**
	 * Whether the customer's order page offers the XML: a format that is a file of its own (an embedded one is in the
	 * PDF already) and the setting on.
	 *
	 * @param ConfigboxEInvoiceFormat|null $format
	 * @return bool
	 */
	public static function offersCustomerDownload($format) {
		return $format && CbSettings::getInstance()->get('einvoice_customer_download') == '1';
	}

	/**
	 * The e-invoice of an invoice document.
	 *
	 * @param ConfigboxEInvoiceFormat $format
	 * @param array $document ConfigboxCommerceInvoice::asDocument() / ConfigboxInvoiceDocument::asDocument()
	 * @param array $context  see ConfigboxEInvoiceData::fromDocument()
	 * @return array xml (string, '' when the invoice cannot be written in the format), fileName, problem, data
	 */
	public static function build($format, array $document, array $context) {

		$data = ConfigboxEInvoiceData::fromDocument($document, $context);
		$problem = $format->getProblem($data);

		return array(
			'xml' => ($problem === '') ? $format->build($data) : '',
			'fileName' => $format->getFileName($data),
			'problem' => $problem,
			'data' => $data,
		);
	}

	/**
	 * Forgets the formats found (tests, after a customization change).
	 */
	public static function reset() {
		self::$formats = null;
	}

}
