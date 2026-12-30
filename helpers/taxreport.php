<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\EcSalesList;
use Rovexo\CbxCore\Pricing\Tax\EcSalesLists;
use Rovexo\CbxCore\Pricing\Tax\OssReturn;
use Rovexo\CbxCore\Pricing\Tax\OssReturns;
use Rovexo\CbxCore\Pricing\Tax\TaxFigures;
use Rovexo\CbxCore\Pricing\Tax\TaxPeriods;
use Rovexo\CbxCore\Pricing\Tax\TaxReportCsv;
use Rovexo\CbxCore\Pricing\Tax\TaxReversals;

/**
 * ConfigboxTaxReport - the name from before the namespaces: the figures for the store's VAT returns. Every method
 * forwards to one of six services (Rovexo\CbxCore\Pricing\Tax); new code asks for those:
 *   TaxFigures    whether ConfigBox offers its tax figures here (not on Magento 2)
 *   TaxPeriods    the quarters and months of the returns
 *   OssReturns    the One-Stop Shop return of a quarter, with its corrections
 *   EcSalesLists  the EC Sales List of a period
 *   TaxReversals  orders taken back for the returns: cancelled or refunded, whole or in part
 *   TaxReportCsv  both reports as CSV files
 * What callers always passed (numbers as text, NULL) is cast here, and what goes out is the plain record it always
 * was: ossReport() gives {year, quarter, from, until, rows[], corrections[], refunds[], totals{taxable, vat}, rates[],
 * missingRates[], provisional, provisionalRates[], documents}, ecSalesList() gives {year, period, from, until, rows[],
 * total, unconfirmed[], withUnconfirmed} - each as the observers of its event left it.
 *
 * Events (unchanged):
 *   onConfigboxTaxReportReversalStatuses(&$statuses)   the classic status codes that reverse an order (int[])
 *   onConfigboxTaxReportReversed($docType, $orderId, $when)   after an order was marked reversed
 *   onConfigboxBuildOssReport(&$report, $year, $quarter)      the report before it is shown or exported
 *   onConfigboxBuildEcSalesList(&$list, $year, $period)       the list before it is shown or exported
 *   onConfigboxTaxReportIsOffered(&$offered)                  whether the reports and the exemptions are offered (isOffered())
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxTaxReport {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** @see TaxFigures::isOffered() */
	public static function isOffered() {
		return Cbx::get(TaxFigures::class)->isOffered();
	}

	/**
	 * @see TaxPeriods::getQuarterBounds()
	 * @return string[] [first day, last day] (Y-m-d)
	 */
	public static function quarterBounds($year, $quarter) {
		return Cbx::get(TaxPeriods::class)->getQuarterBounds((int) $year, (int) $quarter);
	}

	/**
	 * @see TaxPeriods::getPeriodBounds()
	 * @return string[] [first day, last day] (Y-m-d)
	 */
	public static function periodBounds($year, $period) {
		// A period is a text ('Q1'..'Q4', or a month as the request has it) or a month as a number. Anything else was
		// always read as a number: its text reads the same
		if (!is_int($period) && !is_string($period)) {
			$period = (is_scalar($period) || $period === null) ? (string) $period : '';
		}
		return Cbx::get(TaxPeriods::class)->getPeriodBounds((int) $year, $period);
	}

	/** @see TaxPeriods::getQuarterOf() */
	public static function quarterOf($date) {
		return Cbx::get(TaxPeriods::class)->getQuarterOf((string) $date);
	}

	/**
	 * @see OssReturns::get()
	 * @return object The record, as the observers of onConfigboxBuildOssReport left it
	 */
	public static function ossReport($year, $quarter) {
		return Cbx::get(OssReturns::class)->get((int) $year, (int) $quarter)->record;
	}

	/**
	 * @see OssReturns::describeProvisionalRates()
	 * @param object $report ossReport()
	 */
	public static function provisionalCurrencies($report) {
		// What is no record has nothing to read: a final return, as before
		return is_object($report) ? Cbx::get(OssReturns::class)->describeProvisionalRates(OssReturn::fromRecord($report)) : '';
	}

	/**
	 * @see EcSalesLists::get()
	 * @return object The record, as the observers of onConfigboxBuildEcSalesList left it
	 */
	public static function ecSalesList($year, $period, $withUnconfirmed = false) {
		// As in periodBounds(): what is neither a text nor a whole number was read as a number and written as a text
		if (!is_int($period) && !is_string($period)) {
			$period = (is_scalar($period) || $period === null) ? (string) $period : '';
		}
		return Cbx::get(EcSalesLists::class)->get((int) $year, $period, (bool) $withUnconfirmed)->record;
	}

	/** @see TaxReversals::markReversed() */
	public static function markReversed($docType, $orderId, $when = '', $taxes = null, $source = '', $sourceId = 0) {
		// No moment at all (NULL) never marked anything - only the empty text stands for now
		if ($when === null) {
			return false;
		}
		// A document type is one of two texts: what is no text was never 'classic'
		return Cbx::get(TaxReversals::class)->markReversed(is_string($docType) ? $docType : '', (int) $orderId, (string) $when,
			($taxes !== null) ? (array) $taxes : null, (string) $source, (int) $sourceId);
	}

	/** @see TaxReversals::forget() */
	public static function forgetReversal($source, $sourceId) {
		Cbx::get(TaxReversals::class)->forget((string) $source, (int) $sourceId);
	}

	/** @see TaxReversals::getClassicStatuses() */
	public static function reversalStatuses() {
		return Cbx::get(TaxReversals::class)->getClassicStatuses();
	}

	/** @see TaxReportCsv::toCsv() */
	public static function toCsv(array $header, array $rows) {
		return Cbx::get(TaxReportCsv::class)->toCsv($header, $rows);
	}

	/**
	 * @see TaxReportCsv::ossReturn()
	 * @param object $report ossReport()
	 */
	public static function ossReportCsv($report) {
		// What is no record has no rows: the header alone
		return Cbx::get(TaxReportCsv::class)->ossReturn(OssReturn::fromRecord(is_object($report) ? $report : new stdClass()));
	}

	/**
	 * @see TaxReportCsv::ecSalesList()
	 * @param object $list ecSalesList()
	 */
	public static function ecSalesListCsv($list) {
		return Cbx::get(TaxReportCsv::class)->ecSalesList(EcSalesList::fromRecord(is_object($list) ? $list : new stdClass()));
	}

	/** @see EcSalesLists::getTypeLabel() */
	public static function ecSalesTypeLabel($type) {
		return Cbx::get(EcSalesLists::class)->getTypeLabel(is_scalar($type) ? (string) $type : '');
	}

}
