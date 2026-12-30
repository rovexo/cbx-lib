<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use ConfigboxAssignmentsHelper;
use ConfigboxBomHelper;
use ConfigboxConfiguration;
use ConfigboxQuestion;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Catalog\Views\Admin\BomPreviewView as ConfigboxViewAdminbompreview;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function is_array;
use function json_decode;
use function max;
use function trim;

/**
 * The materials preview screen.
 *
 * Two ways in: pick a product and choose answers question by question (a plain form, not the
 * configurator - it runs no rules and no auto-selections, which is what an admin checking "what if
 * these were the selections" wants), or name a cart position and use its real selections. Either
 * way the resolver runs once and the screen shows every line with its reason, every skipped row with
 * its reason, the problems, and the purchasing list.
 *
 * @see ConfigboxBomHelper::resolve
 */
#[LegacyName('ConfigboxViewAdminbompreview')]
class BomPreviewView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbompreview';

	public $component = 'com_configbox';
	public $controllerName = 'adminbompreview';

	/** @var array<int, string> product id => title, for the picker */
	public $products;

	/** @var int The chosen product, 0 for none yet */
	public $productId;

	/** @var int A cart position to take the selections from, 0 for none */
	public $positionId;

	/** @var int Configured units */
	public $positionQuantity;

	/** @var array[] The product's questions in page order: id, title, pageTitle, answers (id => title), hasAnswers */
	public $questions;

	/** @var string[] question id => selection, as chosen or as loaded from the position */
	public $selections;

	/** @var array|null The resolution, or NULL before anything was chosen */
	public $resolution;

	/** @var string A message about the input, e.g. a position that does not exist */
	public $inputError;

	/** @var bool Whether the current user may see part costs */
	public $showCosts;

	/** @var object[] The product's reference configurations, with the decoded diff on each */
	public $references;

	/** @var int The reference whose selections the preview shows, 0 for none */
	public $referenceId;

	function getPageTitle() {
		return KText::_('Materials preview');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	function prepareTemplateVars() {

		$this->products = array();
		foreach (KenedoModel::getModel('ConfigboxModelProducts')->getRecords(array(), array(), array('propertyName' => 'title', 'direction' => 'ASC')) as $product) {
			$this->products[(int) $product->id] = $product->title;
		}

		$this->productId = KRequest::getInt('product_id', 0);
		$this->positionId = KRequest::getInt('position_id', 0);
		$this->positionQuantity = max(1, KRequest::getInt('position_quantity', 1));
		$this->selections = array();
		$this->questions = array();
		$this->resolution = null;
		$this->inputError = '';
		$this->showCosts = ConfigboxBomHelper::currentUserMaySeeCosts();
		$this->references = array();
		$this->referenceId = KRequest::getInt('reference_id', 0);

		// A reference names its product and selections, like a position does.
		if ($this->referenceId) {

			$reference = KenedoModel::getModel('ConfigboxModelBomReferenceConfigs')->getRecord($this->referenceId);

			if (!$reference) {
				$this->inputError = KText::sprintf('There is no reference configuration with ID %s.', $this->referenceId);
				$this->referenceId = 0;
			}
			else {
				$this->productId = (int) $reference->product_id;
				$decoded = json_decode((string) $reference->selections, true);
				foreach (is_array($decoded) ? $decoded : array() as $questionId => $selection) {
					$this->selections[(int) $questionId] = (string) $selection;
				}
			}

		}

		// A position names its own product and selections.
		if ($this->positionId) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `prod_id`, `quantity` FROM `#__cbx_cart_positions` WHERE `id` = ".$this->positionId);
			$position = $db->loadAssoc();

			if (!$position) {
				$this->inputError = KText::sprintf('There is no cart position with ID %s.', $this->positionId);
				$this->positionId = 0;
			}
			else {
				$this->productId = (int) $position['prod_id'];
				$this->positionQuantity = max(1, (int) $position['quantity']);
				$this->selections = ConfigboxConfiguration::getInstance($this->positionId)->getSelections();
			}

		}

		if (!$this->productId || !isset($this->products[$this->productId])) {
			$this->productId = 0;
			return;
		}

		$this->questions = $this->loadQuestions($this->productId);

		$this->references = $this->loadReferences($this->productId);

		// Selections chosen on the form, when not taken from a position or a reference. Only the
		// product's own questions count, and an empty choice is "no selection".
		if (!$this->positionId && !$this->referenceId) {

			$posted = KRequest::getVar('s', array());

			if (is_array($posted)) {
				foreach ($this->questions as $question) {
					$value = isset($posted[$question['id']]) ? trim((string) $posted[$question['id']]) : '';
					if ($value !== '') {
						$this->selections[$question['id']] = $value;
					}
				}
			}

		}

		// Resolve once something was chosen, or a position was named - an empty form is the
		// starting state, not a configuration with nothing selected.
		if ($this->positionId || $this->referenceId || KRequest::getInt('resolve', 0)) {
			$this->resolution = ConfigboxBomHelper::resolve($this->productId, $this->selections, $this->positionQuantity);
		}

	}

	/**
	 * The product's reference configurations, newest result first is not wanted - in their order.
	 *
	 * @param int $productId
	 * @return object[]
	 */
	protected function loadReferences($productId) {

		$references = KenedoModel::getModel('ConfigboxModelBomReferenceConfigs')->getRecords(array('bomreferenceconfigs.product_id' => $productId), array(), array('propertyName' => 'ordering', 'direction' => 'ASC'));

		foreach ($references as $reference) {
			$diff = json_decode((string) $reference->last_diff, true);
			$reference->diff = is_array($diff) ? $diff : array('added' => array(), 'removed' => array(), 'changed' => array(), 'problems' => array());
		}

		return $references;

	}

	/**
	 * The product's questions with their answers, in page and question order.
	 *
	 * @param int $productId
	 * @return array[]
	 */
	protected function loadQuestions($productId) {

		$questions = array();
		$pageModel = KenedoModel::getModel('ConfigboxModelPages');

		foreach (ConfigboxAssignmentsHelper::getProductPageIds($productId) as $pageId) {

			$page = $pageModel->getRecord($pageId);
			$pageTitle = $page ? $page->title : '';

			foreach (ConfigboxAssignmentsHelper::getPageQuestionIds($pageId) as $questionId) {

				if (!ConfigboxQuestion::questionExists($questionId)) {
					continue;
				}

				$question = ConfigboxQuestion::getQuestion($questionId);

				$answers = array();
				foreach ($question->answers as $answer) {
					$answers[(int) $answer->id] = $answer->title;
				}

				$questions[] = array(
					'id'         => (int) $questionId,
					'title'      => $question->title,
					'type'       => $question->question_type,
					'pageTitle'  => $pageTitle,
					'answers'    => $answers,
					'hasAnswers' => count($answers) > 0,
				);

			}

		}

		return $questions;

	}

}
