<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use ConfigboxCondition;
use ConfigboxConditionQuestionProperty;
use ConfigboxDraftVisibility;
use ConfigboxQuestion;
use ConfigboxRulesHelper;
use ConfigboxRulesJsonHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Configurator\Views\Admin\RuleEditorView as ConfigboxViewAdminRuleeditor;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function in_array;
use function trim;

/**
 * The rule editor. A rule is built from condition chips dragged onto the rule area; the chips on
 * offer are listed BY SUBJECT: every question of the product shows the conditions its type
 * declares (ConfigboxQuestion::getRuleFields, rendered by the question condition), and the sources
 * that are not a question - calculation results, the customer's group, a site's own condition
 * types - follow as further entries of the same list, each showing its own panel.
 *
 * Opened in a modal from the rule property of a question or an answer (KenedoPropertyRule).
 *
 * @see ConfigboxConditionQuestionProperty::getQuestionConditionsHtml()
 * @see ConfigboxCondition::getConditionsPanelHtml()
 */
#[LegacyName('ConfigboxViewAdminRuleeditor')]
class RuleEditorView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminruleeditor';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var bool $ruleIsSet Indicates if the editor already got a rule loaded or if the rule is empty
	 */
	public $ruleIsSet;

	/**
	 * @var string The HTML of the editable rule
	 */
	public $ruleHtml;

	/**
	 * @var object[] The product's questions in page and question order (id, title, page_id)
	 * @see ConfigboxRulesHelper::getQuestions
	 */
	public $questions;

	/**
	 * @var string[] The conditions each question offers, as chips, keyed by question id
	 * @see ConfigboxConditionQuestionProperty::getQuestionConditionsHtml
	 */
	public $questionConditionsHtml;

	/**
	 * @var array[] The condition sources that are not a question, keyed by condition type name:
	 *              array('title' => localized name, 'html' => the type's panel)
	 * @see ConfigboxCondition::getConditionsPanelHtml
	 */
	public $otherConditions;

	/**
	 * @var bool Whether the question list gets a page filter and a title filter (long products)
	 */
	public $showQuestionFilters;

	/**
	 * @var string Dropdown HTML for the page filter
	 */
	public $pageFilterHtml;

	/**
	 * @var int The page the filter starts on (the page of the record being edited)
	 */
	public $selectedPageId;

	/**
	 * @var int $productId
	 */
	public $productId;

	/**
	 * @var int $pageId
	 */
	public $pageId;

	/**
	 * @var string $usageIn Either question or answer. Comes from kenedo prop through usageIn parameter
	 */
	public $usageIn;

    /**
     * @var bool Indicates if the rule is a negated rule
     */
    public $isNegatedRule;

    /**
     * @var string Editor heading when rule is not negated
     */
    public $editorHeadingNormal;

    /**
     * @var string Editor heading when rule is negated
     */
    public $editorHeadingNegated;

    /**
     * @var string Text to prepend to rule property value for normal rules
     */
    public $ruleTextPrefixNormal;

    /**
     * @var string Text to prepend to rule property value for negated rules
     */
    public $ruleTextPrefixNegated;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getStyleSheetUrls() {
		$css = parent::getStyleSheetUrls();
		$css[] = KenedoPlatform::p()->getUrlAssets().'/css/editor-picker.css';
		$css[] = KenedoPlatform::p()->getUrlAssets().'/css/rule-editor.css';
		return $css;
	}

	function getJsInitCallsEach() {
		$js = parent::getJsInitCallsEach();
		$js[] = 'configbox/ruleEditor::initRuleEditor';
		return $js;
	}

	/**
	 * Prepares and renders the editor seeing every record as published: the editor builds a rule for a product
	 * that may not be published yet, or that refers to an unpublished page, question or answer, and has to name
	 * and offer those like any other (the storefront's reading path would leave them out).
	 *
	 * @see ConfigboxDraftVisibility::runShowingEverything()
	 */
	function display() {
		ConfigboxDraftVisibility::runShowingEverything(function() {
			parent::display();
		});
	}

	function prepareTemplateVars() {

		$rule = KRequest::getVar('rule','');
		$this->productId = KRequest::getInt('productId');
		$this->pageId = KRequest::getInt('pageId');
		$this->usageIn = KRequest::getString('usageIn');

		// Get the rule HTML and assign it
		if ($rule) {
			$this->ruleHtml = ConfigboxRulesJsonHelper::getRuleHtml($rule);
			$this->ruleIsSet = true;
		}
		else {
			$this->ruleHtml = '';
			$this->ruleIsSet = false;
		}

		// The property definition may say what the rule governs (editorHeadingNormal /
		// editorHeadingNegated, passed through by the rule property's template and JS); the
		// question / answer wording is the fallback for the two records that predate that.
		$headingNormal = trim(KRequest::getString('headingNormal', ''));
		$headingNegated = trim(KRequest::getString('headingNegated', ''));

		if ($headingNormal !== '' && $headingNegated !== '') {
			$this->editorHeadingNormal = $headingNormal;
			$this->editorHeadingNegated = $headingNegated;
		}
		elseif ($this->usageIn == 'question') {
			$this->editorHeadingNormal = KText::_('Show the question if these conditions are met:');
			$this->editorHeadingNegated = KText::_('Hide the question if these conditions are met:');
		}
		else {
			$this->editorHeadingNormal = KText::_('Show the answer if these conditions are met:');
			$this->editorHeadingNegated = KText::_('Hide the answer if these conditions are met:');
		}

        $this->ruleTextPrefixNormal = KText::_('RULE_TEXT_PREFIX_NORMAL');
        $this->ruleTextPrefixNegated = KText::_('RULE_TEXT_PREFIX_NEGATED');

        $this->isNegatedRule = ConfigboxRulesHelper::isNegatedRule($rule);

		$this->prepareQuestions();
		$this->prepareOtherConditions();

		$this->addViewCssClasses();

	}

	/**
	 * The product's questions with the conditions each one offers, plus the filters for a long list.
	 */
	protected function prepareQuestions() {

		$this->questions = ConfigboxRulesHelper::getQuestions($this->productId);
		$this->selectedPageId = $this->pageId;

		if (count($this->questions) > 10) {

			$pagesModel = KenedoModel::getModel('ConfigboxModelPages');
			$pages = $pagesModel->getRecords(array('pages.product_id'=>$this->productId), array(), array('propertyName' => 'ordering', 'direction'=>'ASC'));

			$options = array(0 => KText::_('All pages'));
			foreach ($pages as $page) {
				$options[$page->id] = $page->title;
			}

			$this->showQuestionFilters = true;
			$this->pageFilterHtml = KenedoHtml::getSelectField('page-filter', $options, $this->selectedPageId, 0, false, 'form-select');

		}
		else {
			$this->showQuestionFilters = false;
			$this->pageFilterHtml = '';
		}

		$questionCondition = ConfigboxCondition::getCondition('QuestionProperty');

		$this->questionConditionsHtml = array();

		foreach ($this->questions as $questionId => $question) {

			// The list comes from the database, the question object from the cache; a question the
			// cache does not know yet is listed without conditions rather than taking the editor down.
			if (ConfigboxQuestion::questionExists($questionId) == false) {
				$this->questionConditionsHtml[$questionId] = '';
				continue;
			}

			$this->questionConditionsHtml[$questionId] = $questionCondition->getQuestionConditionsHtml(ConfigboxQuestion::getQuestion($questionId));

		}

	}

	/**
	 * The condition types that are not about a question, in a fixed order for the stock ones and
	 * then whatever the site added. A type without a panel (the negation marker, the question
	 * condition itself) is not an entry.
	 */
	protected function prepareOtherConditions() {

		$typeNames = ConfigboxCondition::getConditionTypeNames();

		$ordered = array();
		foreach (array('Calculation', 'DateDifference', 'CustomerGroup') as $stock) {
			if (in_array($stock, $typeNames, true)) {
				$ordered[] = $stock;
			}
		}
		foreach ($typeNames as $typeName) {
			if (!in_array($typeName, $ordered, true)) {
				$ordered[] = $typeName;
			}
		}

		$this->otherConditions = array();

		foreach ($ordered as $typeName) {

			$condition = ConfigboxCondition::getCondition($typeName);

			if ($condition->showPanel() == false) {
				continue;
			}

			$html = $condition->getConditionsPanelHtml($this);

			if (trim((string) $html) === '') {
				continue;
			}

			$this->otherConditions[$typeName] = array(
				'title' => $condition->getTypeTitle(),
				'html'  => $html,
			);

		}

	}

}
