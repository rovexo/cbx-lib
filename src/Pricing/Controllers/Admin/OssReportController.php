<?php

namespace Rovexo\CbxCore\Pricing\Controllers\Admin;

use ConfigboxEcbRates;
use ConfigboxOssExportFormatRegistry;
use ConfigboxTaxReport;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Controllers\Admin\OssReportController as ConfigboxControllerAdminossreport;
use Rovexo\CbxCore\Pricing\Views\Admin\OssReportView as ConfigboxViewAdminossreport;

use function gmdate;
use function max;
use function min;
use function preg_match;
use function preg_replace;
use function sprintf;
use function str_replace;
use function strrpos;
use function strtolower;
use function strtoupper;
use function substr;
use function trim;
use function urlencode;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * VAT reports: the One-Stop Shop return of a quarter and the EC Sales List, on screen and as CSV; the ECB exchange
 * rates they convert with (fetch, or enter one by hand).
 *
 * @see ConfigboxViewAdminossreport
 * @see ConfigboxTaxReport
 */
#[LegacyName('ConfigboxControllerAdminossreport')]
class OssReportController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminossreport';

	/**
	 * Refused where ConfigBox offers no tax figures (ConfigboxTaxReport::isOffered(), not on Magento 2) - the menu
	 * leaves the screen out there, and a link or bookmark does not open it either.
	 *
	 * @param string $task
	 * @return bool
	 */
	public function isAuthorized($task = '') {
		return static::isOfferedHere() && parent::isAuthorized($task);
	}

	/**
	 * Not where ConfigBox offers no tax figures (TaxFigures::isOffered(): not on Magento 2).
	 *
	 * @return bool
	 */
	public static function isOfferedHere() {
		return \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Pricing\Tax\TaxFigures::class)->isOffered();
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminossreport');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * The screen's address for a period (year, quarter, EC Sales List period).
	 *
	 * @return string
	 */
	protected function backLink() {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminossreport&year='.KRequest::getInt('year', (int) Cbx::get(StoreDays::class)->today())
			.'&quarter='.KRequest::getInt('quarter', 0).'&ecsl_period='.urlencode(KRequest::getString('ecsl_period', ''))
			.'&ecsl_year='.KRequest::getInt('ecsl_year', 0), false);
	}

	/**
	 * The One-Stop Shop return of the quarter in a file format. A provisional return (ConfigboxTaxReport::ossReport() -
	 * a currency converted at the latest rate while the ECB's rate of the quarter's last day is not published) is
	 * refused unless the request confirms it (confirm_provisional=1, sent by the screen after the user confirmed a
	 * notice naming the currencies); its file name then ends in "-provisional", whatever the format.
	 */
	function exportOss() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$year = KRequest::getInt('year', (int) Cbx::get(StoreDays::class)->today());
		$quarter = max(1, min(4, KRequest::getInt('quarter', 1)));
		// The file format (ConfigboxOssExportFormatRegistry - csv, bzst, a store's own); csv where none is named. Named
		// export_format: the download asks for output_mode=view_only, and on Joomla that sets the request's `format` to raw
		// (plg_system_configbox). `format` is still read for older links.
		$formatKey = KRequest::getKeyword('export_format', '');
		if ($formatKey === '') {
			$formatKey = KRequest::getKeyword('format', 'csv');
		}
		$format = ConfigboxOssExportFormatRegistry::getFormat($formatKey);

		if (!$format) {
			$this->setRedirect($this->backLink(), KText::_('OSS_EXPORT_UNKNOWN_FORMAT', 'This file format is not offered.'), 'error');
			return;
		}

		$report = ConfigboxTaxReport::ossReport($year, $quarter);
		$fileName = $format->getFileName($report);

		if (!empty($report->provisional)) {
			if (KRequest::getInt('confirm_provisional', 0) !== 1) {
				$this->setRedirect($this->backLink(), sprintf(KText::_('OSS_PROVISIONAL_EXPORT_REFUSED', 'This return is provisional (%s) – the ECB has not published the rate of the quarter\'s last day yet. Confirm the download on the screen, and do not file it.'), ConfigboxTaxReport::provisionalCurrencies($report)), 'error');
				return;
			}
			$fileName = $this->provisionalFileName($fileName);
		}

		return $this->sendFile($format->getPrefix().$format->render($report), $fileName, $format->getContentType());
	}

	/**
	 * The file name of a provisional return: "-provisional" before the extension.
	 *
	 * @param string $fileName
	 * @return string
	 */
	protected function provisionalFileName($fileName) {
		$dot = strrpos($fileName, '.');
		return ($dot === false) ? $fileName.'-provisional' : substr($fileName, 0, $dot).'-provisional'.substr($fileName, $dot);
	}

	/**
	 * The EC Sales List of the period as CSV.
	 */
	function exportEcSalesList() {

		$this->isAuthorized() or $this->abortUnauthorized();

		// The list's own year (ecsl_year) where the screen sent one, the return's otherwise
		$year = KRequest::getInt('ecsl_year', 0) ?: KRequest::getInt('year', (int) Cbx::get(StoreDays::class)->today());
		$period = KRequest::getString('ecsl_period', 'Q1');
		$withUnconfirmed = (KRequest::getInt('ecsl_unconfirmed', 0) === 1);
		$csv = ConfigboxTaxReport::ecSalesListCsv(ConfigboxTaxReport::ecSalesList($year, $period, $withUnconfirmed));

		return $this->sendCsv($csv, 'ec-sales-list-'.$year.'-'.strtolower(preg_replace('/[^A-Za-z0-9]/', '', $period)).'.csv');
	}

	/**
	 * Reads the ECB's exchange rates (the last 90 days, or the whole history for an older quarter).
	 */
	function fetchRates() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$stored = ConfigboxEcbRates::fetch(KRequest::getInt('history', 0) === 1);

		if ($stored === false) {
			$this->setRedirect($this->backLink(), KText::_('ECB_RATES_FETCH_FAILED', 'The European Central Bank\'s exchange rates could not be read. Try again later, or enter the rate by hand.'), 'error');
			return;
		}

		$this->setRedirect($this->backLink(), sprintf(KText::_('ECB_RATES_FETCHED', '%s exchange rates read from the European Central Bank.'), $stored));
	}

	/**
	 * Stores an exchange rate entered by hand (units of the currency per EUR, on a day).
	 */
	function saveRate() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$currency = strtoupper(trim(KRequest::getString('currency', '')));
		$date = KRequest::getString('rate_date', '');
		$rate = (float) str_replace(',', '.', KRequest::getString('rate', ''));

		if (!preg_match('/^[A-Z]{3}$/', $currency) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $rate <= 0) {
			$this->setRedirect($this->backLink(), KText::_('ECB_RATE_MANUAL_INVALID', 'Enter the currency code, the day and a rate above 0 (how many units of the currency one euro buys).'), 'error');
			return;
		}

		ConfigboxEcbRates::setManual($currency, $date, $rate);
		$this->setRedirect($this->backLink(), sprintf(KText::_('ECB_RATE_MANUAL_SAVED', 'The rate for %s is saved.'), $currency));
	}

	/**
	 * The download of a report file. The task returns it.
	 *
	 * @param string $content
	 * @param string $fileName
	 * @param string $contentType
	 * @return \Rovexo\CbxCore\Framework\Http\FileResponse
	 */
	protected function sendFile($content, $fileName, $contentType) {
		return $this->getResponses()->download($content, $fileName, $contentType)
			->setHeader('Cache-Control', 'no-store');
	}

	/**
	 * @param string $csv
	 * @param string $fileName
	 * @return \Rovexo\CbxCore\Framework\Http\FileResponse
	 */
	protected function sendCsv($csv, $fileName) {
		// A BOM, so spreadsheet programs read the file as UTF-8
		return $this->getResponses()->download("\xEF\xBB\xBF".$csv, $fileName, 'text/csv; charset=utf-8')
			->setHeader('Cache-Control', 'no-store');
	}

}
