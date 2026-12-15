<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A custom kind of materials row: the escape hatch for what no condition, grid, pattern or kit
 * expresses - "fill a run length with standard segments plus joiners and two end caps" is a small
 * algorithm, not a condition - without forking the resolver.
 *
 * One class per kind under classes/bom_row_kinds/<key>.php (the shipped ones) or the customization
 * dir's bom_row_kinds/<key>.php, named ConfigboxBomRowKind<Key>, discovered exactly like rule
 * condition types and calculation term types. A kind declares its settings like a part source
 * declares its fields (they render as rows of the row form and are stored in the row's
 * `kind_settings`), and answers one question: for THIS row, THESE selections, which parts in what
 * amount? The resolver turns the answer into lines - quantity pipeline, scrap, rounding, the
 * position's quantity, attributes, reasons - so a kind never repeats any of that.
 *
 * @see ConfigboxBomRowKindRegistry
 * @see ConfigboxBomHelper::linesForRow
 */
abstract class ConfigboxBomRowKind {

	/**
	 * The kind's key - the file name, and what a row stores in `kind`. Must not collide with the
	 * stock kinds part, choice, pattern and kit.
	 * @return string
	 */
	abstract public function getKey();

	/**
	 * What the admin sees in the row form's "Which part" choice.
	 * @return string
	 */
	abstract public function getLabel();

	/**
	 * The kind's settings, declared like a part source's: each an array with `name`, `type`
	 * (text | select | toggle | info), `label`, and optionally `required`, `choices`, `default`,
	 * `helpText`, `showWhen`. They render on the row form when this kind is chosen.
	 *
	 * @return array[]
	 */
	abstract public function getConfigFields();

	/**
	 * A sentence about what is missing or wrong in the settings, or '' when they are complete.
	 *
	 * @param KStorage $settings
	 * @return string
	 */
	public function getConfigurationProblem($settings) {
		return '';
	}

	/**
	 * The parts this row needs for one configuration.
	 *
	 * @param array $row The row's record as ConfigboxBomHelper loads it (id, product_id, quantity, ...)
	 * @param KStorage $settings The kind's settings, from `kind_settings`
	 * @param string[] $selections question id => selection
	 * @param ConfigboxBomRowKindContext $context Lookups a kind needs: a part by number, a question's selection, a calculation
	 * @return ConfigboxBomRowKindYield
	 */
	abstract public function resolve(array $row, $settings, array $selections, ConfigboxBomRowKindContext $context);

	/**
	 * The part numbers this row CAN yield, for the materials check and where-used. Empty when the
	 * kind cannot say without a configuration.
	 *
	 * @param array $row
	 * @param KStorage $settings
	 * @return string[]
	 */
	public function getPossiblePartNumbers(array $row, $settings) {
		return array();
	}

	/**
	 * The row in one line, for listings and log lines.
	 *
	 * @param array|object $row
	 * @param KStorage $settings
	 * @return string
	 */
	public function describe($row, $settings) {
		return $this->getLabel();
	}

	/**
	 * An `info` field for the top of the settings.
	 *
	 * @param string $text
	 * @return array
	 */
	protected function infoField($text) {
		return array('name' => '_about', 'type' => 'info', 'label' => '', 'helpText' => $text);
	}

}

/**
 * What a kind hands back: parts with a factor each, and combinations that need no part.
 */
class ConfigboxBomRowKindYield {

	/** @var array[] [{partNumber, factor, reason}] - factor multiplies the row's own quantity */
	public $parts = array();

	/** @var string[] Reasons for yielding nothing, shown among the rows that did not apply */
	public $skipped = array();

	/** @var string A problem with the whole row - a line with no part and this text */
	public $problem = '';

	/**
	 * @param string $partNumber
	 * @param float $factor
	 * @param string $reason
	 * @return $this
	 */
	public function part($partNumber, $factor = 1.0, $reason = '') {
		$this->parts[] = array('partNumber' => (string) $partNumber, 'factor' => (float) $factor, 'reason' => (string) $reason);
		return $this;
	}

	/**
	 * @param string $why
	 * @return $this
	 */
	public function skip($why) {
		$this->skipped[] = (string) $why;
		return $this;
	}

	/**
	 * @param string $text
	 * @return $this
	 */
	public function fail($text) {
		$this->problem = (string) $text;
		return $this;
	}

}

/**
 * The lookups a kind may need, so it never queries on its own.
 */
class ConfigboxBomRowKindContext {

	/** @var int */
	protected $productId;

	/** @var string[] */
	protected $selections;

	/**
	 * @param int $productId
	 * @param string[] $selections
	 */
	public function __construct($productId, array $selections) {
		$this->productId = (int) $productId;
		$this->selections = $selections;
	}

	/**
	 * @return int
	 */
	public function getProductId() {
		return $this->productId;
	}

	/**
	 * The selection of a question named by its internal name, or '' when none.
	 *
	 * @param string $internalName
	 * @return string
	 */
	public function getSelection($internalName) {
		$questions = ConfigboxBomHelper::questionsByInternalName($this->productId);
		$questionId = isset($questions[$internalName]) ? (int) $questions[$internalName] : 0;
		return ($questionId && isset($this->selections[$questionId])) ? (string) $this->selections[$questionId] : '';
	}

	/**
	 * The chosen answer's SKU for a question named by its internal name, or '' when none.
	 *
	 * @param string $internalName
	 * @return string
	 */
	public function getSku($internalName) {
		$questions = ConfigboxBomHelper::questionsByInternalName($this->productId);
		$questionId = isset($questions[$internalName]) ? (int) $questions[$internalName] : 0;
		$selection = $this->getSelection($internalName);
		if (!$questionId || $selection === '') {
			return '';
		}
		try {
			$sku = ConfigboxQuestion::getQuestion($questionId)->getSku($selection);
			return ($sku === null) ? '' : (string) $sku;
		}
		catch (Throwable $e) {
			return '';
		}
	}

	/**
	 * A numeric value: a question's selection when the name is a question's internal name, the
	 * result of a calculation when it is a calculation id, a plain number when it is one.
	 *
	 * @param string $source
	 * @return float|null null when it yields nothing numeric
	 */
	public function getNumber($source) {

		$source = trim((string) $source);

		if ($source === '') {
			return null;
		}

		if (is_numeric($source)) {
			return (float) $source;
		}

		if (preg_match('/^calc:(\d+)$/', $source, $match)) {
			try {
				$value = ConfigboxCalculation::calculate((int) $match[1], NULL, NULL, $this->selections);
				return is_numeric($value) ? (float) $value : null;
			}
			catch (Throwable $e) {
				return null;
			}
		}

		$selection = str_replace(',', '.', $this->getSelection($source));

		return is_numeric($selection) ? (float) $selection : null;

	}

	/**
	 * Whether the catalogue has a part with this number.
	 *
	 * @param string $partNumber
	 * @return bool
	 */
	public function hasPart($partNumber) {
		return KenedoModel::getModel('ConfigboxModelParts')->getRecordByPartNumber($partNumber) !== null;
	}

}
