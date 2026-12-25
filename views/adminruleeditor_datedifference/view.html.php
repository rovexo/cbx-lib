<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The rule editor's panel "Days between two dates": the chips to start from.
 *
 * @see ConfigboxConditionDateDifference::getConditionsPanelHtml()
 */
class ConfigboxViewAdminRuleeditor_datedifference extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxViewAdminRuleeditor
	 */
	public $ruleEditorView;

	/**
	 * @var int[] The product's date questions, in page and question order
	 */
	public $dateQuestionIds = array();

	/**
	 * @var array[] The conditions offered, as condition data
	 */
	public $conditions = array();

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$today = ConfigboxConditionDateDifference::TODAY;

		// Two questions of the product where there are two, and today against a question
		$pairs = array(array($today, $this->dateQuestionIds[0]));

		if (count($this->dateQuestionIds) > 1) {
			array_unshift($pairs, array($this->dateQuestionIds[0], $this->dateQuestionIds[1]));
		}

		$this->conditions = array();

		foreach ($pairs as $pair) {
			$this->conditions[] = array(
				'type'           => 'DateDifference',
				'fromQuestionId' => $pair[0],
				'toQuestionId'   => $pair[1],
				'operator'       => '>=',
				'value'          => '',
			);
		}

		$this->addViewCssClasses();

	}

}
