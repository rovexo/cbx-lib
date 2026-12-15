<?php
defined('CB_VALID_ENTRY') or die();

/**
 * An answer record, plus the behaviour that belongs to one.
 *
 * Same arrangement as ConfigboxQuestion, and for the same reasons: extending the generated record
 * stub (which is `extends stdClass {}` carrying an `@property` per column) keeps dynamic properties
 * legal for everything a record holds beyond its columns — the per-language translatables, the
 * joined columns, the derived display values — while giving completion from annotations that are
 * regenerated from the model rather than maintained by hand.
 *
 * Nothing but the record is declared here any more. The presentation state the configurator used to
 * write onto an answer — cssId, isSelected, the resolved image URLs, and the four price columns and
 * the description it overwrote in place — now lives on ConfigboxAnswerPresentation, so an answer
 * read after a render still holds its own columns rather than someone's display strings.
 *
 * @see ConfigboxAnswerPresentation  the presentation half, and why it was split off
 * @see ConfigboxQuestion            the longer explanation, including the json_encode caveat
 * @see ConfigboxRecordAnswer        generated/records/read/answer.php — the column list
 */
class ConfigboxAnswer extends ConfigboxRecordAnswer {

	function __construct(&$data) {

		// No `@`: see ConfigboxQuestion::loadData(). Removing it was NOT a speed win — measured on a
		// 24-question / 168-answer product it is inside the noise — it is here because suppression
		// hides every diagnostic this line can raise, not only the one it was aimed at.
		foreach ($data as $key => $value) {
			$this->$key = $value;
		}

	}

	/**
	 * @param bool|null $getNet
	 * @param bool $inBaseCurrency
	 * @param string[]|null $selections Selections to price, keyed by question id; NULL for the live configuration
	 * @return float
	 */
	function getPrice($getNet = NULL, $inBaseCurrency = false, $selections = NULL) {
		return ConfigboxPrices::getAnswerPrice($this->id, $this->question_id, ConfigboxQuestion::selectionsOrLive($selections), $getNet, $inBaseCurrency);
	}

	/**
	 * @param bool|null $getNet
	 * @param bool $inBaseCurrency
	 * @param string[]|null $selections Selections to price, keyed by question id; NULL for the live configuration
	 * @return float
	 */
	function getPriceRecurring($getNet = NULL, $inBaseCurrency = false, $selections = NULL) {
		return ConfigboxPrices::getAnswerPriceRecurring($this->id, $this->question_id, ConfigboxQuestion::selectionsOrLive($selections), $getNet, $inBaseCurrency);
	}

	function getWasPrice($getNet = NULL, $inBaseCurrency = false) {
		return ConfigboxPrices::getAnswerWasPrice($this->id, $this->question_id, $getNet, $inBaseCurrency);
	}

	function getWasPriceRecurring($getNet = NULL, $inBaseCurrency = false) {
		return ConfigboxPrices::getAnswerWasPriceRecurring($this->id, $this->question_id, $getNet, $inBaseCurrency);
	}

	function applies() {
		return ConfigboxRulesHelper::ruleIsFollowed($this->rules, 'option_assignment', $this->id);
	}

	/**
	 * @param string[]|null $selections Selections to weigh, keyed by question id; NULL for the live configuration
	 * @return float
	 */
	function getWeight($selections = NULL) {
		if ($this->calcmodel_weight) {
			return ConfigboxPrices::getAnswerWeight($this->id, ConfigboxQuestion::selectionsOrLive($selections));
		}
		else {
			return $this->weight;
		}
	}

}