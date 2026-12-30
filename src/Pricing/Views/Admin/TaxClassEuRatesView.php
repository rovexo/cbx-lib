<?php

namespace Rovexo\CbxCore\Pricing\Views\Admin;

use ConfigboxEuVatRates;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Pricing\Controllers\Admin\TaxClassEuRatesController as ConfigboxControllerAdmintaxclasseurates;
use Rovexo\CbxCore\Pricing\Views\Admin\TaxClassEuRatesView as ConfigboxViewAdmintaxclasseurates;
use Throwable;

use function array_keys;
use function number_format;
use function preg_match;
use function preg_replace;
use function round;
use function rtrim;
use function str_replace;
use function trim;

/**
 * The EU rates of a tax class (Settings - Tax classes - EU rates): pick the class and the rate it uses, find a
 * country, see the shipped rates and override one for the class.
 *
 * Parts (each can be overridden on its own under templates/admintaxclasseurates/): filters (class, rate used, find a
 * country), table (one row per member state; the row itself is part row, rendered with $this->row set), footnote.
 * Script: configbox/adminTaxClassEuRates. Data: ConfigboxEuVatRates::getClassTable() (event
 * onConfigboxBuildTaxClassEuRates).
 *
 * @see ConfigboxControllerAdmintaxclasseurates
 */
#[LegacyName('ConfigboxViewAdmintaxclasseurates')]
class TaxClassEuRatesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admintaxclasseurates';

	public $component = 'com_configbox';
	public $controllerName = 'admintaxclasseurates';

	/** @var string[] tax class id => title */
	public $classes = array();

	/** @var int the class shown */
	public $classId = 0;

	/** @var object|null ConfigboxEuVatRates::getClassTable() */
	public $table;

	/** @var string[] category => label, '' for none (ConfigboxEuVatRates::getCategoryChoices()) */
	public $categoryChoices = array();

	/** @var object the row part `row` draws (set by part table for each country) */
	public $row;

	/** @var string where the shipped rates came from (ConfigboxEuVatRates::getShippedSource()) */
	public $shippedSource = '';

	/** @var string the day the shipped rates were read, as the reader's locale writes it; '' when the source names none */
	public $shippedDate = '';

	/** @var string the CBX version that shipped the rates ("4.0", a .0 patch left off as the board writes it); '' when unknown */
	public $shippedVersion = '';

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('TAX_CLASS_EU_RATES_TITLE', 'EU rates of a tax class');
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminTaxClassEuRates::initOnce';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminTaxClassEuRates::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title` FROM `#__cbx_tax_classes` ORDER BY `id`");
		foreach ((array) $db->loadObjectList() as $class) {
			$this->classes[(int) $class->id] = (string) $class->title;
		}

		$this->classId = KRequest::getInt('class_id', 0);
		if (!isset($this->classes[$this->classId])) {
			$this->classId = $this->classes ? (int) array_keys($this->classes)[0] : 0;
		}

		$this->prepareForClass($this->classId);
		$this->shippedSource = ConfigboxEuVatRates::getShippedSource();
		// The source names the day it was read ("..., queried 2026-12-21"); the footnote says only the day
		if (preg_match('/(\d{4}-\d{2}-\d{2})/', $this->shippedSource, $match)) {
			$this->shippedDate = KenedoTimeHelper::getFormattedOnly($match[1], 'date');
		}
		$this->shippedVersion = $this->getShippedVersion();
	}

	/**
	 * The installed CBX version - updates keep the shipped rates current, so the installed one shipped them.
	 *
	 * @return string "4.0" for 4.0.0, "3.9.2" stays; '' when the platform cannot tell
	 */
	protected function getShippedVersion() {
		try {
			$version = trim((string) KenedoPlatform::p()->getApplicationVersion());
		}
		catch (Throwable $e) {
			return '';
		}
		return preg_replace('/^(\d+\.\d+)\.0$/', '$1', $version);
	}

	/**
	 * The class's table and the category choices - also for drawing one row again after a save (getRowHtml()).
	 *
	 * @param int $classId
	 */
	public function prepareForClass($classId) {
		$this->classId = (int) $classId;
		$this->categoryChoices = ConfigboxEuVatRates::getCategoryChoices(true);
		$this->categoryChoices[''] = KText::_('TAX_CLASS_EU_RATES_CATEGORY_NONE', 'None – the class\'s own rates apply');
		$this->table = $this->classId ? ConfigboxEuVatRates::getClassTable($this->classId) : null;
	}

	/**
	 * One country's row as part row draws it, for the script after a save.
	 *
	 * @param int    $classId
	 * @param string $countryCode
	 * @return string '' for a country not in the table
	 */
	public function getRowHtml($classId, $countryCode) {
		$this->prepareForClass($classId);
		foreach ($this->table ? $this->table->rows : array() as $row) {
			if ($row->code === $countryCode) {
				$this->row = $row;
				return $this->getViewOutput('row');
			}
		}
		return '';
	}

	/**
	 * A rate as the table shows it: 25.5, 20, – for none.
	 *
	 * @param float|null $rate
	 * @return string
	 */
	public function rate($rate) {
		if ($rate === null) {
			return '–';
		}
		$text = rtrim(rtrim(number_format(round((float) $rate, 3), 3, '.', ''), '0'), '.');
		return str_replace('.', KText::_('DECIMAL_MARK', '.'), $text);
	}

	/**
	 * The heading of the column with the class's rate: Standard %, or the category's name.
	 *
	 * @return string
	 */
	public function usedColumnIsStandard() {
		return !$this->table || $this->table->category === '' || $this->table->category === ConfigboxEuVatRates::STANDARD;
	}

}
