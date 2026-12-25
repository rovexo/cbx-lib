<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The One-Stop Shop return as a spreadsheet (semicolon-separated, with a header row and a BOM): period, member state,
 * rate, taxable amount, VAT, and for a correction the period it corrects (ConfigboxTaxReport::ossReportCsv()).
 */
class ConfigboxOssExportFormatCsv extends ConfigboxOssExportFormat {

	public function getKey() {
		return 'csv';
	}

	public function getLabel() {
		return KText::_('OSS_EXPORT_CSV_LABEL', 'Export CSV');
	}

	public function getFileName($report) {
		return 'oss-return-'.(int) $report->year.'-q'.(int) $report->quarter.'.csv';
	}

	public function getPrefix() {
		// A BOM, so spreadsheet programs read the file as UTF-8
		return "\xEF\xBB\xBF";
	}

	public function render($report) {
		return ConfigboxTaxReport::ossReportCsv($report);
	}

	public function getOrdering() {
		return 10;
	}

}
