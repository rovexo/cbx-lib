<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The One-Stop Shop return for Germany's Federal Central Tax Office: the CSV import of the BZSt online portal (BOP),
 * form "Steuererklärung OSS EU-Regelung", CSV version 2.0 - the only upload format the BZSt offers for the return (it
 * publishes no XML or XSD for it).
 *
 * Spec: BOP online help "Import von Umsätzen in die Steuererklärung für die OSS EU-Regelung - für Besteuerungszeiträume
 * ab 3. Quartal 2021" (https://www.elster.de/bportal/helpGlobal?themaGlobal=osseust_import) and the general CSV rules
 * (themaGlobal=allgemeine_csv-anleitung, help_utf-8_import), read 2026-12-21:
 *
 *   - line 1 `#v2.0`, no header row, UTF-8, comma-separated, decimal point, exactly two decimals, no empty lines;
 *   - record type 1 - each member state of consumption once: `1,AT`;
 *   - record type 3 - goods dispatched from Germany, per member state and rate: `3,AT,STANDARD,20.00,1000.00,200.00`
 *     (STANDARD or REDUCED, rate, net amount, VAT; positive, never zero);
 *   - record type 6 - a correction of an earlier quarter, per member state: `6,AT,2026,3,300.00,250.00` (year,
 *     quarter, the VAT declared so far, the corrected VAT - two absolute amounts that must differ);
 *   - Greece is EL, not GR.
 *
 * The file names neither the OSS number nor the period: the portal takes them from the login and the form the return is
 * imported into. Record types 2 (services), 4 and 5 (fixed establishments, goods dispatched from other member states)
 * are not written - CBX sells goods from the store's country. A store that needs them extends this class
 * (getSupplyRecordType()).
 *
 * Corrections: the report has them per rate as negative amounts in the quarter the order was cancelled or refunded
 * (ConfigboxTaxReport). Here they become one line per member state and corrected quarter: the VAT declared so far is
 * that quarter's figure plus the corrections of it reported in the quarters since; the corrected VAT adds this
 * quarter's.
 */
class ConfigboxOssExportFormatBzst extends ConfigboxOssExportFormat {

	/** @var object[] 'year-quarter' => ConfigboxTaxReport::ossReport(), for the corrections */
	protected $reports = array();

	public function getKey() {
		return 'bzst';
	}

	public function getLabel() {
		return KText::_('OSS_EXPORT_BZST_LABEL', 'Export for the BZSt portal');
	}

	public function getDescription() {
		return KText::_('OSS_EXPORT_BZST_DESCRIPTION', 'The CSV file the German Federal Central Tax Office\'s online portal imports into the OSS return (version 2.0). Choose the quarter in the portal; the file holds the figures.');
	}

	public function getFileName($report) {
		$shop = ConfigboxStoreHelper::getStoreRecord();
		$vatId = preg_replace('/[^A-Za-z0-9]/', '', (string) ($shop->shopuid ?? ''));
		return 'OSS_'.($vatId !== '' ? $vatId.'_' : '').(int) $report->year.'Q'.(int) $report->quarter.'.csv';
	}

	public function getOrdering() {
		return 20;
	}

	public function render($report) {

		$this->reports = array();
		$this->reports[(int) $report->year.'-'.(int) $report->quarter] = $report;

		$countries = array();
		$supplies = array();
		$corrections = array();

		foreach ($report->rows as $row) {
			if (round((float) $row->taxable, 2) <= 0) {
				continue;
			}
			$country = $this->countryCode($row->country);
			$countries[$country] = true;
			$supplies[] = implode(',', array(
				$this->getSupplyRecordType($row),
				$country,
				$this->rateType($row->country, (float) $row->rate, $report->until),
				$this->amount($row->rate),
				$this->amount($row->taxable),
				$this->amount($row->vat),
			));
		}

		// Per member state and corrected quarter: this quarter's change of the VAT
		$changes = array();
		foreach ($report->corrections as $row) {
			$key = $row->country.'|'.$row->period;
			$changes[$key] = (isset($changes[$key]) ? $changes[$key] : 0.0) + (float) $row->vat;
		}
		ksort($changes);

		foreach ($changes as $key => $change) {
			list($countryIso, $period) = explode('|', $key);
			if (!preg_match('/^(\d{4})-Q([1-4])$/', $period, $match)) {
				continue;
			}
			$declared = round($this->declaredSoFar($countryIso, (int) $match[1], (int) $match[2], (int) $report->year, (int) $report->quarter), 2);
			$corrected = round(max(0.0, $declared + $change), 2);
			if (abs($corrected - $declared) < 0.005) {
				continue;
			}
			$country = $this->countryCode($countryIso);
			$countries[$country] = true;
			$corrections[] = implode(',', array(6, $country, (int) $match[1], (int) $match[2], $this->amount($declared), $this->amount($corrected)));
		}

		ksort($countries);
		$lines = array('#v2.0');
		foreach (array_keys($countries) as $country) {
			$lines[] = '1,'.$country;
		}
		$lines = array_merge($lines, $supplies, $corrections);

		return implode("\n", $lines)."\n";
	}

	/**
	 * The record type of a sales line: 3 (goods dispatched from Germany). Services would be 2.
	 *
	 * @param object $row
	 * @return int
	 */
	protected function getSupplyRecordType($row) {
		return 3;
	}

	/**
	 * The VAT a quarter's return declared for a member state, with the corrections of it in the returns since (up to the
	 * quarter being exported, not included).
	 *
	 * @param string $countryIso
	 * @param int    $year
	 * @param int    $quarter
	 * @param int    $untilYear
	 * @param int    $untilQuarter
	 * @return float
	 */
	protected function declaredSoFar($countryIso, $year, $quarter, $untilYear, $untilQuarter) {

		$declared = 0.0;
		foreach ($this->getReport($year, $quarter)->rows as $row) {
			if ($row->country === $countryIso) {
				$declared += (float) $row->vat;
			}
		}

		$period = sprintf('%04d-Q%d', $year, $quarter);
		list($y, $q) = $this->nextQuarter($year, $quarter);
		while (($y * 10 + $q) < ($untilYear * 10 + $untilQuarter)) {
			foreach ($this->getReport($y, $q)->corrections as $row) {
				if ($row->country === $countryIso && $row->period === $period) {
					$declared += (float) $row->vat;
				}
			}
			list($y, $q) = $this->nextQuarter($y, $q);
		}

		return max(0.0, $declared);
	}

	/**
	 * @param int $year
	 * @param int $quarter
	 * @return object
	 */
	protected function getReport($year, $quarter) {
		$key = (int) $year.'-'.(int) $quarter;
		if (!isset($this->reports[$key])) {
			$this->reports[$key] = ConfigboxTaxReport::ossReport((int) $year, (int) $quarter);
		}
		return $this->reports[$key];
	}

	/**
	 * @param int $year
	 * @param int $quarter
	 * @return int[] year, quarter
	 */
	protected function nextQuarter($year, $quarter) {
		return ($quarter >= 4) ? array($year + 1, 1) : array($year, $quarter + 1);
	}

	/**
	 * STANDARD when the rate is the member state's standard rate on the quarter's last day, else REDUCED.
	 *
	 * @param string $countryIso
	 * @param float  $rate
	 * @param string $date
	 * @return string
	 */
	protected function rateType($countryIso, $rate, $date) {
		$standard = ConfigboxEuVatRates::rateFor($countryIso, ConfigboxEuVatRates::STANDARD, $date);
		return ($standard !== null && abs((float) $standard - $rate) < 0.005) ? 'STANDARD' : 'REDUCED';
	}

	/**
	 * @param string $countryIso ISO alpha-2
	 * @return string The portal's code: EL for Greece
	 */
	protected function countryCode($countryIso) {
		$code = strtoupper((string) $countryIso);
		return ($code === 'GR') ? 'EL' : $code;
	}

	/**
	 * @param float $value
	 * @return string Two decimals, decimal point, no thousands separator
	 */
	protected function amount($value) {
		return number_format(round((float) $value, 2), 2, '.', '');
	}

}
