<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use ConfigboxBomHelper;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\BomPreviewController as ConfigboxControllerAdminbompreview;
use Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel as ConfigboxModelBomReferenceConfigs;
use Rovexo\CbxCore\Catalog\Views\Admin\BomPreviewView as ConfigboxViewAdminbompreview;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

use function array_filter;
use function count;
use function http_build_query;
use function json_encode;
use function max;
use function trim;

/**
 * The materials preview: pick a product and answers, or name a cart position, and see the list the
 * product's materials rows give - with why each line is there and why each skipped row is not.
 *
 * The preview is where the selections live, so it is also where a configuration becomes a
 * REFERENCE: "save as reference" keeps the selections and the current result as what the list is
 * supposed to give, and every later change to the list re-runs it. The three writes here (save,
 * run, accept) are plain POSTs that redirect back to the preview they came from, so the screen
 * stays bookmarkable and needs no script of its own.
 *
 * @see ConfigboxViewAdminbompreview
 * @see ConfigboxBomHelper::runReference
 */
#[LegacyName('ConfigboxControllerAdminbompreview')]
class BomPreviewController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbompreview';

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminbompreview');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Saves the previewed selections as a reference configuration of the product, with the current
	 * result as the expected one (the model's first run adopts it).
	 */
	function saveReference() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$title = trim(KRequest::getString('reference_title', ''));
		$selections = self::selectionsFromRequest();

		if ($title === '') {
			$title = KText::sprintf('Reference %s', KenedoTimeHelper::getFormatted('now', 'datetime'));
		}

		$model = KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
		$data = $model->initData();
		$data->product_id = $productId;
		$data->title = $title;
		$data->selections = json_encode($selections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		$data->expected = NULL;

		try {
			$model->prepareForStorage($data);
			$model->validateData($data);
			$model->store($data);
		}
		catch (KenedoValidationException $e) {
			$this->setRedirect($this->backUrl($productId, $selections), $e->getMessage(), 'error');
			return;
		}

		$this->setRedirect($this->backUrl($productId, $selections), KText::sprintf('Saved as reference %s.', $title));

	}

	/**
	 * Re-runs every reference of the product.
	 */
	function runReferences() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$results = ConfigboxBomHelper::runReferencesOfProduct($productId);

		$passed = count(array_filter($results, function($r) { return $r === ConfigboxModelBomReferenceConfigs::RESULT_PASS; }));

		$this->setRedirect($this->backUrl($productId, self::selectionsFromRequest()), KText::sprintf('%s of %s references pass.', $passed, count($results)), ($passed === count($results)) ? 'message' : 'notice');

	}

	/**
	 * Accepts a reference's latest result as the new expected one.
	 */
	function acceptReference() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$referenceId = KRequest::getInt('reference_id', 0);

		if (ConfigboxBomHelper::acceptReferenceResult($referenceId)) {
			$this->setRedirect($this->backUrl($productId, self::selectionsFromRequest()), KText::_('The new result is now the expected one.'));
		}
		else {
			$this->setRedirect($this->backUrl($productId, self::selectionsFromRequest()), KText::_('There is no run result to accept for this reference.'), 'error');
		}

	}

	/**
	 * The selections the preview form carries: s[questionId] = selection, empties dropped.
	 *
	 * @return array<int, string>
	 */
	protected static function selectionsFromRequest() {

		$selections = array();

		foreach ((array) KRequest::getVar('s', array()) as $questionId => $selection) {
			if ((int) $questionId > 0 && trim((string) $selection) !== '') {
				$selections[(int) $questionId] = trim((string) $selection);
			}
		}

		return $selections;

	}

	/**
	 * The preview URL that shows the same product and selections again, resolved.
	 *
	 * @param int $productId
	 * @param array $selections
	 * @return string
	 */
	protected function backUrl($productId, array $selections) {

		$query = array('option' => 'com_configbox', 'controller' => 'adminbompreview', 'product_id' => (int) $productId, 'resolve' => 1, 'position_quantity' => max(1, KRequest::getInt('position_quantity', 1)));

		foreach ($selections as $questionId => $selection) {
			$query['s['.$questionId.']'] = $selection;
		}

		return KLink::getRoute('index.php?'.http_build_query($query), false);

	}

}
