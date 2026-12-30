<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use ConfigboxCountryHelper;
use ConfigboxCurrencyHelper;
use ConfigboxOss;
use ConfigboxOssExportFormat;
use ConfigboxOssExportFormatRegistry;
use ConfigboxTaxReport;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Pricing\Controllers\Admin\OssReportController as ConfigboxControllerAdminossreport;
use Rovexo\CbxCore\Pricing\Views\Admin\OssReportView as ConfigboxViewAdminossreport;

use function array_column;
use function array_unshift;
use function ceil;
use function gmdate;
use function gmmktime;
use function implode;
use function in_array;
use function max;
use function min;
use function number_format;
use function preg_match;
use function rtrim;
use function sprintf;
use function strpos;
use function strtoupper;
use function urlencode;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * VAT reports: the One-Stop Shop return of a quarter, the EC Sales List of a period, and the exchange rates they use.
 *
 * Parts (each can be overridden on its own under templates/adminossreport/): threshold, oss, ossexport (the download
 * buttons, one per file format - ConfigboxOssExportFormatRegistry), ecsaleslist, rates.
 *
 * @see ConfigboxControllerAdminossreport
 * @see ConfigboxTaxReport
 */
#[LegacyName('ConfigboxViewAdminossreport')]
class OssReportView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminossreport';

	public $component = 'com_configbox';
	public $controllerName = 'adminossreport';

	/** @var int */
	public $year;

	/** @var int 1-4 */
	public $quarter;

	/** @var string Q1-Q4 or a month 1-12 */
	public $ecslPeriod;

	/** @var int The EC Sales List's year (ecsl_year; the return's year when none is sent) */
	public $ecslYear;

	/** @var bool Whether the EC Sales List counts orders with an unconfirmed VAT ID too (ecsl_unconfirmed=1) */
	public $ecslWithUnconfirmed = false;

	/** @var array[] The quarters to choose from (part oss): {year, quarter, label}, newest first */
	public $quarterChoices = array();

	/** @var array[] The EC Sales List's periods to choose from (part ecsaleslist): {year, period, label}, newest first */
	public $ecslChoices = array();

	/** @var object ConfigboxTaxReport::ossReport() */
	public $report;

	/** @var object ConfigboxTaxReport::ecSalesList() */
	public $ecSalesList;

	/** @var object ConfigboxOss::thresholdStatus() */
	public $threshold;

	/** @var string ConfigboxOss::getMode() */
	public $ossMode;

	/** @var string[] the years to choose from */
	public $years = array();

	/** @var ConfigboxOssExportFormat[] The file formats of the return, key => format (part 'ossexport') */
	public $exportFormats = array();

	/** @var string the screen's address, without the period */
	public $baseLink;

	function getPageTitle() {
		return KText::_('OSS_REPORT_TITLE', 'VAT reports');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/adminossreport.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminOssReport::initOnce';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$this->year = KRequest::getInt('year', (int) Cbx::get(StoreDays::class)->today());
		$currentQuarter = (int) ceil((int) substr(Cbx::get(StoreDays::class)->today(), 5, 2) / 3);
		// The quarter to declare is the last one that ended
		$defaultQuarter = ($currentQuarter === 1) ? 4 : $currentQuarter - 1;
		if (!KRequest::getInt('year', 0) && $currentQuarter === 1) {
			$this->year--;
		}
		$this->quarter = max(1, min(4, KRequest::getInt('quarter', $defaultQuarter) ?: $defaultQuarter));
		// One select (part oss) sends both as "2026-4"
		if (preg_match('/^(\d{4})-([1-4])$/', KRequest::getString('period', ''), $match)) {
			$this->year = (int) $match[1];
			$this->quarter = (int) $match[2];
		}
		$this->ecslYear = KRequest::getInt('ecsl_year', 0) ?: $this->year;
		$this->ecslPeriod = KRequest::getString('ecsl_period', 'Q'.$this->quarter);
		// One select (part ecsaleslist) sends both as "2026-Q4" or "2026-12"
		if (preg_match('/^(\d{4})-(Q[1-4]|[1-9]|1[0-2])$/', KRequest::getString('ecsl', ''), $match)) {
			$this->ecslYear = (int) $match[1];
			$this->ecslPeriod = $match[2];
		}
		if (!preg_match('/^(Q[1-4]|[1-9]|1[0-2])$/', $this->ecslPeriod)) {
			$this->ecslPeriod = 'Q'.$this->quarter;
		}
		$this->ecslWithUnconfirmed = (KRequest::getInt('ecsl_unconfirmed', 0) === 1);

		$this->report = ConfigboxTaxReport::ossReport($this->year, $this->quarter);
		$this->exportFormats = ConfigboxOssExportFormatRegistry::getFormats();
		$this->ecSalesList = ConfigboxTaxReport::ecSalesList($this->ecslYear, $this->ecslPeriod, $this->ecslWithUnconfirmed);
		$this->threshold = ConfigboxOss::thresholdStatus();
		$this->ossMode = ConfigboxOss::getMode();

		$this->years = array();
		for ($year = (int) Cbx::get(StoreDays::class)->today(); $year >= (int) Cbx::get(StoreDays::class)->today() - 5; $year--) {
			$this->years[] = $year;
		}

		$this->quarterChoices = $this->getQuarterChoices();
		$this->ecslChoices = $this->getEcslChoices();

		$this->baseLink = 'index.php?option=com_configbox&controller=adminossreport';
	}

	/**
	 * The quarters of the last years up to the current one, newest first: "Q4 2026 (Oct – Dec)". The one shown is
	 * always among them.
	 *
	 * @return array[] {year, quarter, value ("2026-4"), label}
	 */
	protected function getQuarterChoices() {
		$choices = array();
		$currentYear = (int) Cbx::get(StoreDays::class)->today();
		$currentQuarter = (int) ceil((int) substr(Cbx::get(StoreDays::class)->today(), 5, 2) / 3);
		foreach ($this->years as $year) {
			for ($quarter = 4; $quarter >= 1; $quarter--) {
				if ($year === $currentYear && $quarter > $currentQuarter) {
					continue;
				}
				$choices[] = array('year' => $year, 'quarter' => $quarter, 'value' => $year.'-'.$quarter, 'label' => $this->quarterLabel($year, $quarter));
			}
		}
		if (!in_array($this->year.'-'.$this->quarter, array_column($choices, 'value'), true)) {
			array_unshift($choices, array('year' => $this->year, 'quarter' => $this->quarter, 'value' => $this->year.'-'.$this->quarter, 'label' => $this->quarterLabel($this->year, $this->quarter)));
		}
		return $choices;
	}

	/**
	 * "Q4 2026 (Oct – Dec)", the months in the admin's language.
	 *
	 * @param int $year
	 * @param int $quarter
	 * @return string
	 */
	public function quarterLabel($year, $quarter) {
		$first = $this->monthName(($quarter - 1) * 3 + 1, true);
		$last = $this->monthName($quarter * 3, true);
		return sprintf(KText::_('OSS_REPORT_QUARTER_OPTION', 'Q%1$s %2$s (%3$s – %4$s)'), $quarter, $year, $first, $last);
	}

	/**
	 * A month's name in the admin's language (the texts JANUARY ... and JAN ...).
	 *
	 * @param int  $month 1-12
	 * @param bool $short Jan instead of January
	 * @return string
	 */
	public function monthName($month, $short = false) {
		$english = gmdate($short ? 'M' : 'F', gmmktime(0, 0, 0, (int) $month, 1, 2000));
		return KText::_(strtoupper($english), $english);
	}

	/**
	 * A quarter as a period of the return names it ("2026-Q3", the form the files and data-period keep) the way the
	 * screen writes it: "Q3 2026". Anything else comes back as it is.
	 *
	 * @param string $period
	 * @return string
	 */
	public function periodLabel($period) {
		if (preg_match('/^(\d{4})-Q([1-4])$/', (string) $period, $match)) {
			return sprintf(KText::_('OSS_REPORT_QUARTER_SHORT', 'Q%1$s %2$s'), (int) $match[2], (int) $match[1]);
		}
		return (string) $period;
	}

	/**
	 * The EC Sales List's periods: every month and quarter of the last years up to now, newest first - "December 2026",
	 * "Q4 2026", "November 2026" ... A quarter follows the newest of its months.
	 *
	 * @return array[] {value ("2026-12", "2026-Q4"), label}
	 */
	protected function getEcslChoices() {
		$choices = array();
		$currentYear = (int) Cbx::get(StoreDays::class)->today();
		$currentMonth = (int) substr(Cbx::get(StoreDays::class)->today(), 5, 2);
		foreach ($this->years as $year) {
			for ($month = 12; $month >= 1; $month--) {
				if ($year === $currentYear && $month > $currentMonth) {
					continue;
				}
				$choices[] = array('value' => $year.'-'.$month, 'label' => sprintf(KText::_('OSS_REPORT_MONTH_OPTION', '%1$s %2$s'), $this->monthName($month), $year));
				// The quarter follows the newest of its months on the list
				if ($month % 3 === 0 || ($year === $currentYear && $month === $currentMonth)) {
					$quarter = (int) ceil($month / 3);
					$choices[] = array('value' => $year.'-Q'.$quarter, 'label' => sprintf(KText::_('OSS_REPORT_QUARTER_SHORT', 'Q%1$s %2$s'), $quarter, $year));
				}
			}
		}
		$selected = $this->ecslYear.'-'.$this->ecslPeriod;
		if (!in_array($selected, array_column($choices, 'value'), true)) {
			array_unshift($choices, array('value' => $selected, 'label' => $selected));
		}
		return $choices;
	}

	/**
	 * An address of the screen's own (task and period).
	 *
	 * @param string $task
	 * @param array  $params
	 * @return string
	 */
	public function link($task = '', array $params = array()) {
		$params += array('year' => $this->year, 'quarter' => $this->quarter, 'ecsl_period' => $this->ecslPeriod, 'ecsl_year' => $this->ecslYear);
		if ($this->ecslWithUnconfirmed && !isset($params['ecsl_unconfirmed'])) {
			$params['ecsl_unconfirmed'] = 1;
		}
		// An export is a file, not a screen: view_only, or WordPress puts its admin page around it
		if (strpos($task, 'export') === 0 && !isset($params['output_mode'])) {
			$params['output_mode'] = 'view_only';
		}
		$url = $this->baseLink.(($task !== '') ? '&task='.$task : '');
		foreach ($params as $key => $value) {
			$url .= '&'.$key.'='.urlencode((string) $value);
		}
		return KLink::getRoute($url, false);
	}

	/**
	 * An amount in EUR as the report shows it.
	 *
	 * @param float $amount
	 * @return string
	 */
	public function eur($amount) {
		return ConfigboxCurrencyHelper::getFormatted((float) $amount, false).' EUR';
	}

	/**
	 * What of a row of the return was in another currency: "SEK 15,075.00 at 11.4865" (several joined by "; "), or ''.
	 *
	 * @param object $row ConfigboxTaxReport::ossReport() row
	 * @return string
	 */
	public function convertedFrom($row) {
		$parts = array();
		foreach ((isset($row->converted) ? (array) $row->converted : array()) as $source) {
			$amount = $source->currency.' '.ConfigboxCurrencyHelper::getFormatted((float) $source->taxable, false);
			$parts[] = ($source->rate !== null)
				? sprintf(KText::_('OSS_REPORT_CONVERTED_AT', '%1$s at %2$s'), $amount, rtrim(rtrim(number_format((float) $source->rate, 4, '.', ''), '0'), '.'))
				: $amount;
		}
		return implode('; ', $parts);
	}

	/**
	 * A country code with its name.
	 *
	 * @param string $code
	 * @return string
	 */
	public function countryLabel($code) {
		$countryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code((string) $code);
		$name = $countryId ? (string) ConfigboxCountryHelper::getCountryName($countryId) : '';
		return ($name !== '') ? $name.' ('.$code.')' : (string) $code;
	}

}
