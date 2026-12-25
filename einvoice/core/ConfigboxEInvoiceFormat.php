<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEInvoiceFormat - one e-invoice format (ZUGFeRD / Factur-X, XRechnung, Peppol BIS, or a store's own).
 *
 * The formats are an open set (ConfigboxEInvoice::getFormats()): the shipped ones are in einvoice/formats/<key>/
 * format.php, a store adds one - or replaces a shipped one under the same key - in its customization folder as
 * einvoice_formats/<key>/format.php with a class ConfigboxEInvoiceFormat<Key> extending this one. Its key appears in
 * the setting "E-invoice format" at once.
 *
 * A format gets the invoice in EN 16931 terms (ConfigboxEInvoiceData) and writes the file. It may be embedded into the
 * invoice PDF (isEmbedded(): the PDF becomes PDF/A-3 with the XML inside, as ZUGFeRD / Factur-X want it) or be a file
 * of its own that the back office and the customer download next to the PDF.
 *
 * @see docs/customization/com_configbox_invoices_and_refunds.md
 */
abstract class ConfigboxEInvoiceFormat {

	/** @var string The format's key - its folder name */
	public $key = '';

	/**
	 * @return string What the setting's list calls it
	 */
	abstract public function getLabel();

	/**
	 * @return string One line under the setting's list while this format is chosen: who it is for ('' for none)
	 */
	public function getDescription() {
		return '';
	}

	/**
	 * @return string The format's name alone, where the screen names the file (E-invoice XML (XRechnung))
	 */
	public function getShortLabel() {
		return $this->getLabel();
	}

	/**
	 * @param array $data ConfigboxEInvoiceData::fromDocument()
	 * @return string The file's content (XML)
	 */
	abstract public function build(array $data);

	/**
	 * @return bool true: the file goes into the invoice PDF (PDF/A-3); false: a download of its own
	 */
	public function isEmbedded() {
		return false;
	}

	/**
	 * @param array $data
	 * @return string The file name, in the PDF or as a download
	 */
	public function getFileName(array $data) {
		return 'Invoice_'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $data['number']).'.xml';
	}

	/**
	 * @return string
	 */
	public function getMimeType() {
		return 'application/xml';
	}

	/**
	 * Why this invoice cannot be written in the format - '' when it can. The default: what EN 16931 cannot carry
	 * (ConfigboxEInvoiceData's problems).
	 *
	 * @param array $data
	 * @return string
	 */
	public function getProblem(array $data) {
		return !empty($data['problems']) ? implode(' ', $data['problems']) : '';
	}

	/**
	 * For an embedded format: the RDF the PDF's XMP metadata carries about the attachment ('' for none).
	 *
	 * @param array $data
	 * @return string
	 */
	public function getXmpRdf(array $data) {
		return '';
	}

	/**
	 * For an embedded format: how the attachment relates to the PDF (ISO 32000-2 AFRelationship).
	 *
	 * @return string
	 */
	public function getAfRelationship() {
		return 'Alternative';
	}

	// --- Helpers for the writers ---------------------------------------------------------------------------------

	/**
	 * @param string|float $value
	 * @return string XML-escaped text
	 */
	protected function x($value) {
		return htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}

	/**
	 * @param float $amount
	 * @param int $decimals
	 * @return string An amount as the syntaxes want it: dot, no grouping
	 */
	protected function amount($amount, $decimals = 2) {
		$text = number_format((float) $amount, $decimals, '.', '');
		return ($text === '-0.00' || $text === '-0.0000') ? ltrim($text, '-') : $text;
	}

	/**
	 * @param float $rate
	 * @return string A percentage without trailing zeros
	 */
	protected function percent($rate) {
		$text = rtrim(rtrim(number_format(round((float) $rate, 4), 4, '.', ''), '0'), '.');
		return ($text === '') ? '0' : $text;
	}

	/**
	 * An element with text, or nothing when the text is empty - neither syntax wants empty elements.
	 */
	protected function el($name, $value, $attributes = array()) {
		if ($value === null || (string) $value === '') {
			return '';
		}
		$attr = '';
		foreach ($attributes as $key => $attrValue) {
			if ((string) $attrValue !== '') {
				$attr .= ' '.$key.'="'.$this->x($attrValue).'"';
			}
		}
		return '<'.$name.$attr.'>'.$this->x($value).'</'.$name.'>';
	}

}
