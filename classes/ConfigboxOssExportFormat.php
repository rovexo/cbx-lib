<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxOssExportFormat - one file format the One-Stop Shop return can be downloaded in (VAT reports screen,
 * ConfigboxTaxReport::ossReport()). The set is open: the component ships `csv` (a spreadsheet of the figures) and
 * `bzst` (the CSV import of Germany's BZSt online portal); a store adds its own country's format with a file in the
 * customization folder - see ConfigboxOssExportFormatRegistry and docs/customization/com_configbox_taxes.md.
 *
 * A format gets the report as the screen shows it and returns the file's content. It never changes the report.
 *
 * Provisional returns: while the ECB has not published the rate of the quarter's last day, a currency is converted at
 * the latest rate and the report says so - $report->provisional (bool), $report->provisionalRates
 * [{currency, rate, date, dueDate}], each row's and converted source's ->provisional, and
 * ConfigboxTaxReport::provisionalCurrencies($report) as one line of text. The screen asks the user to confirm such a
 * download (naming the currencies), and the file name ends in "-provisional" for every format. A format whose file can
 * hold a remark should write one (csv: a warning row under the header); one whose layout is fixed by an authority
 * (bzst) writes the figures only.
 */
abstract class ConfigboxOssExportFormat {

	/**
	 * @return string The key: the file name of the class (lowercase letters, digits, underscores)
	 */
	abstract public function getKey();

	/**
	 * @return string What the download button says ("Download for the BZSt portal")
	 */
	abstract public function getLabel();

	/**
	 * @param object $report ConfigboxTaxReport::ossReport()
	 * @return string The file's content
	 */
	abstract public function render($report);

	/**
	 * @return string One sentence under the button: what the file is for ('' for none)
	 */
	public function getDescription() {
		return '';
	}

	/**
	 * @param object $report
	 * @return string The file name, with its extension
	 */
	public function getFileName($report) {
		return 'oss-return-'.(int) $report->year.'-q'.(int) $report->quarter.'-'.$this->getKey().'.csv';
	}

	/**
	 * @return string The Content-Type of the download
	 */
	public function getContentType() {
		return 'text/csv; charset=utf-8';
	}

	/**
	 * @return string Bytes before the content (a BOM for spreadsheet programs), '' for none
	 */
	public function getPrefix() {
		return '';
	}

	/**
	 * @return bool Whether the screen offers it for this store (e.g. only for a store in that country)
	 */
	public function isOffered() {
		return true;
	}

	/**
	 * @return int Where its button stands, lower first
	 */
	public function getOrdering() {
		return 100;
	}

}
