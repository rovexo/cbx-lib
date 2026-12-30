<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use CbSettings;
use ConfigboxCalcTerm;
use ConfigboxCalcTermQuestionProperty;
use ConfigboxDraftVisibility;
use ConfigboxQuestion;
use ConfigboxRulesHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Configurator\Views\Admin\CalcFormulaView as ConfigboxViewAdmincalcformula;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Html\Html as KenedoHtml;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function in_array;
use function trim;

/**
 * The formula editor of a calculation. A formula is built from term chips dragged onto the terms
 * area; the chips on offer are listed BY SUBJECT: every question of the product shows the terms
 * its type declares (ConfigboxQuestion::getCalcFields, rendered by the
 * question term), the "regarding question" follows with the fields every type has, and the term
 * types that are not about a question - functions, other calculations, the customer's group, a
 * site's own term types - come last, each showing its own panel.
 *
 * Embedded in the calculation form (ConfigboxViewAdmincalculation) for calculations of type formula.
 *
 * @see ConfigboxCalcTermQuestionProperty::getQuestionTermsHtml()
 * @see ConfigboxCalcTerm::getTermsPanelHtml()
 */
#[LegacyName('ConfigboxViewAdmincalcformula')]
class CalcFormulaView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincalcformula';

	/**
	 * @var int
	 */
	public $id;

	/**
	 * @var int
	 */
	public $productId;

	/**
	 * @var string The calculation JSON
	 */
	public $calcJson;

	/**
	 * @var array[] Holding the operator terms data
	 */
	public $operatorData;

	/**
	 * @var object[] The product's questions in page and question order (id, title, page_id)
	 * @see ConfigboxRulesHelper::getQuestions
	 */
	public $questions;

	/**
	 * @var string[] The terms each question offers, as chips, keyed by question id
	 * @see ConfigboxCalcTermQuestionProperty::getQuestionTermsHtml
	 */
	public $questionTermsHtml;

	/**
	 * @var string The terms of the "regarding question" - the question or answer this calculation gets assigned to
	 * @see ConfigboxCalcTermQuestionProperty::getRegardingTermsHtml
	 */
	public $regardingTermsHtml;

	/**
	 * @var array[] The term sources that are not a question, keyed by term type name:
	 *              array('title' => localized name, 'html' => the type's panel)
	 * @see ConfigboxCalcTerm::getTermsPanelHtml
	 */
	public $otherTerms;

	/**
	 * @var bool Whether the question list gets a page filter and a title filter (long products)
	 */
	public $showQuestionFilters;

	/**
	 * @var string Dropdown HTML for the page filter
	 */
	public $pageFilterHtml;

	/**
	 * @var boolean Indicates if internal question names shall be displayed
	 */
	public $useInternalQuestionNames;

	function getJsInitCallsOnce() {
        $calls = parent::getJsInitCallsOnce();
        $calls[] = 'configbox/calcEditor::initCalcEditorOnce';
        return $calls;
    }

    function getJsInitCallsEach() {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/calcEditor::initCalcEditorEach';
        return $calls;
    }

    function getStyleSheetUrls() {
        $urls = parent::getStyleSheetUrls();
        $urls[] = KenedoPlatform::p()->getUrlAssets().'/css/editor-picker.css';
        $urls[] = KenedoPlatform::p()->getUrlAssets().'/css/calc-editor.css';
        return $urls;
    }

	/**
	 * Prepares and renders the editor seeing every record as published: the editor builds a formula for a product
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

		// Get the id of the requested calculation
		if (empty($this->id)) {
			$this->id = KRequest::getInt('id', 0);
		}

		// Get the calculation json string
		$calcModel = KenedoModel::getModel('ConfigboxModelCalcFormulas');
		$this->calcJson = $calcModel->getCalculationJson($this->id);

		$this->operatorData = array(
			array('type'=>'Operator', 'value'=>'+'),
			array('type'=>'Operator', 'value'=>'-'),
			array('type'=>'Operator', 'value'=>'*'),
			array('type'=>'Operator', 'value'=>'/'),
		);

		$this->useInternalQuestionNames = CbSettings::getInstance()->get('use_internal_question_names');

		$this->prepareQuestions();
		$this->prepareOtherTerms();

		$this->addViewCssClasses();

	}

	/**
	 * The product's questions with the terms each one offers, the regarding question's terms, and
	 * the filters for a long list.
	 */
	protected function prepareQuestions() {

		$this->questions = ConfigboxRulesHelper::getQuestions($this->productId);

		if (count($this->questions) > 10) {

			$pagesModel = KenedoModel::getModel('ConfigboxModelPages');
			$pages = $pagesModel->getRecords(array('pages.product_id' => $this->productId), array(), array('propertyName' => 'ordering', 'direction'=>'ASC'));

			$options = array(0 => KText::_('All pages'));
			foreach ($pages as $page) {
				$options[$page->id] = $page->title;
			}

			$this->showQuestionFilters = true;
			$this->pageFilterHtml = KenedoHtml::getSelectField('page-filter', $options, 0, 0, false, 'form-select');

		}
		else {
			$this->showQuestionFilters = false;
			$this->pageFilterHtml = '';
		}

		/** @var ConfigboxCalcTermQuestionProperty $questionTerm */
		$questionTerm = ConfigboxCalcTerm::getTerm('QuestionProperty');

		$this->questionTermsHtml = array();

		foreach ($this->questions as $questionId => $question) {

			// The list comes from the database, the question object from the cache; a question the
			// cache does not know yet is listed without terms rather than taking the editor down.
			if (ConfigboxQuestion::questionExists($questionId) == false) {
				$this->questionTermsHtml[$questionId] = '';
				continue;
			}

			$this->questionTermsHtml[$questionId] = $questionTerm->getQuestionTermsHtml(ConfigboxQuestion::getQuestion($questionId));

		}

		$this->regardingTermsHtml = $questionTerm->getRegardingTermsHtml();

	}

	/**
	 * The term types that are not about a question, in a fixed order for the stock ones and then
	 * whatever the site added. Operators and numbers are blueprints above the list, the question
	 * term is the list itself; neither is an entry here.
	 */
	protected function prepareOtherTerms() {

		$typeNames = ConfigboxCalcTerm::getTermTypeNames();

		$ordered = array();
		foreach (array('Function', 'Calculation', 'CustomerGroup') as $stock) {
			if (in_array($stock, $typeNames, true)) {
				$ordered[] = $stock;
			}
		}
		foreach ($typeNames as $typeName) {
			if (!in_array($typeName, $ordered, true)) {
				$ordered[] = $typeName;
			}
		}

		$this->otherTerms = array();

		foreach ($ordered as $typeName) {

			$term = ConfigboxCalcTerm::getTerm($typeName);
			$html = $term->getTermsPanelHtml($this->id, $this->productId);

			if (trim((string) $html) === '') {
				continue;
			}

			$this->otherTerms[$typeName] = array(
				'title' => $term->getTypeTitle(),
				'html'  => $html,
			);

		}

	}

	function setProductId($productId) {
		$this->productId = $productId;
		return $this;
	}

	function setFormulaId($id) {
		$this->id = $id;
		return $this;
	}

}
