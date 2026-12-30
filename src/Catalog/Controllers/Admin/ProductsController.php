<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxConfigurationCodes;
use ConfigboxProductDeleteHelper;
use ConfigboxVisualization;
use KRequest;
use Rovexo\CbxCore\Catalog\Controllers\Admin\ProductsController as ConfigboxControllerAdminproducts;
use Rovexo\CbxCore\Catalog\Models\ProductsModel as ConfigboxModelProducts;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductsView as ConfigboxViewAdminproducts;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductView as ConfigboxViewAdminproduct;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function implode;
use function is_array;
use function json_decode;

#[LegacyName('ConfigboxControllerAdminproducts')]
class ProductsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminproducts';

	/**
	 * @return ConfigboxModelProducts
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelProducts');
	}

	/**
	 * @return ConfigboxViewAdminproducts
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminproducts
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminproducts');
	}

	/**
	 * @return ConfigboxViewAdminproduct
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminproduct');
	}

	/**
	 * A preview can ask another system (a configuration code generator of the store's own, an image endpoint), so it takes
	 * the form token.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'previewConfigurationCode' => KenedoController::GUARD_FORM,
			'tryVisualization' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * The example code on the product form, from the values as they are typed (configbox/adminConfigurationCode).
	 * Stores nothing.
	 *
	 * @see ConfigboxConfigurationCodes::makeExample()
	 */
	function previewConfigurationCode() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$generator = KRequest::getString('generator', '');
		$settings = json_decode((string) KRequest::getVar('settings', ''), true);
		$result = ConfigboxConfigurationCodes::makeExampleFromForm(KRequest::getInt('id'), $generator, KRequest::getString('pattern', ''), is_array($settings) ? $settings : array());

		if ($result === null) {
			ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', KText::_('CONFIGURATION_CODE_PRODUCT_GONE', 'The product does not exist anymore.'))->send();
			return;
		}

		ConfigboxApiResponse::ok($result)->send();
	}

	/**
	 * "Try it" at the generated image on the product form (configbox/adminVisualization). Stores nothing.
	 *
	 * Request: id, renderer, settings (JSON: the renderer's settings as they are typed)
	 * Answer: ConfigboxVisualization::tryOutForForm()
	 */
	function tryVisualization() {

		$this->isAuthorized() or $this->abortUnauthorized();

		ConfigboxVisualization::tryOutForForm(KRequest::getInt('id'), (string) KRequest::getKeyword('renderer', ''), (string) KRequest::getVar('settings', '', 'METHOD', 'raw'))->send();
	}

	/**
	 * What deleting the selected products would take with them - the numbers the confirmation dialog
	 * shows, and anything that would stop it.
	 *
	 * A separate task from the delete itself, and read-only, because the operator has to be able to
	 * see the size of what they are about to do BEFORE they confirm it. Deleting a product is the
	 * one admin action with no undo and no screen that could put the pieces back.
	 *
	 * @see ConfigboxProductDeleteHelper::describePlan
	 */
	function deleteCascadePreview() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {
			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('Please select a product to delete'))->send();
			return;
		}

		try {
			$plan = ConfigboxProductDeleteHelper::describePlan($ids);
		}
		catch (KenedoNotFoundException $e) {
			ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', $e->getMessage())->send();
			return;
		}
		catch (KenedoSystemException $e) {
			$this->sendSystemFailure($e, 'DELETE_PREVIEW_FAILED', KText::_('The products could not be examined.'));
			return;
		}

		$plan['dialog'] = $this->getDeleteDialogCopy($plan);

		ConfigboxApiResponse::ok($plan)->send();

	}

	/**
	 * The words the confirmation dialog puts on screen.
	 *
	 * Composed here rather than in the browser for the reason the plain delete's feedback is
	 * composed here too: this is where the translations are. The dialog itself then holds no English
	 * at all, so it reads correctly in German without the JavaScript knowing there is a second
	 * language.
	 *
	 * @param array $plan As returned by ConfigboxProductDeleteHelper::describePlan
	 * @return array
	 */
	protected function getDeleteDialogCopy(array $plan) {

		$titles = array();

		foreach ($plan['products'] as $product) {
			$titles[] = $product['title'] ? $product['title'] : KText::sprintf('Product %s', $product['id']);
		}

		// What is going, in the operator's terms and only where there is something to say. A product
		// with no detail panes should not be told about zero detail panes.
		$items = array();
		$labels = array(
			'pages'        => 'PRODUCT_DELETE_ITEM_PAGES',
			'questions'    => 'PRODUCT_DELETE_ITEM_QUESTIONS',
			'answers'      => 'PRODUCT_DELETE_ITEM_ANSWERS',
			'detailPanes'  => 'PRODUCT_DELETE_ITEM_DETAIL_PANES',
			'media'        => 'PRODUCT_DELETE_ITEM_MEDIA',
			'examples'     => 'PRODUCT_DELETE_ITEM_EXAMPLES',
			'calculations' => 'PRODUCT_DELETE_ITEM_CALCULATIONS',
		);

		foreach ($labels as $key => $languageKey) {
			if (!empty($plan['counts'][$key])) {
				$items[] = KText::sprintf($languageKey, $plan['counts'][$key]);
			}
		}

		// A LEVEL THIS MAP HAS NEVER HEARD OF. The cascade reads the graph off the models now, so a
		// customization that gives a product a child list puts a level in the plan that no sentence
		// here was written for. Saying nothing is the one unacceptable answer: the operator would be
		// typing a confirmation for a delete whose full extent they were never shown.
		//
		// The name comes from the property's own label - the heading above that list in the product
		// form. Already translated, and the words the operator knows those records by.
		foreach (ConfigboxProductDeleteHelper::getLevels() as $level) {

			if (isset($labels[$level['key']]) || empty($plan['counts'][$level['key']])) {
				continue;
			}

			$name = $level['label'] ? $level['label'] : $level['key'];

			$items[] = KText::sprintf('PRODUCT_DELETE_ITEM_OTHER', $plan['counts'][$level['key']], $name);

		}

		// Last on purpose: it is the line an operator should read twice. Rows can be recovered from a
		// database backup; an uploaded image is gone.
		if (!empty($plan['counts']['files'])) {
			$items[] = KText::sprintf('PRODUCT_DELETE_ITEM_FILES', $plan['counts']['files']);
		}

		return array(
			'title'        => KText::_('Delete products and everything in them'),
			'lead'         => KText::sprintf('You are about to delete %s.', implode(', ', $titles)),
			'items'        => $items,
			'nothingElse'  => KText::_('Nothing else is removed. Past orders and quotes keep their record of this product, and shared calculations, product lists and tax classes stay as they are.'),
			'carts'        => KText::_('Shopping carts and reviews for this product are removed with it.'),
			'irreversible' => KText::_('This cannot be undone.'),
			'prompt'       => KText::sprintf('Type %s to confirm.', $this->getDeleteConfirmationWord()),
			'confirmWord'  => $this->getDeleteConfirmationWord(),
			'confirmLabel' => KText::_('Delete permanently'),
			'cancelLabel'  => KText::_('Cancel'),
			// No colon in the source string - it is also the ini key. @see KText
			'blockedLead'  => KText::_('These products cannot be deleted yet'),
		);

	}

	/**
	 * The word the operator has to type out before the delete button does anything.
	 *
	 * Translatable, and compared against what is shown rather than against a hardcoded 'DELETE', so
	 * a German admin types a German word. The point of the exercise is that the operator reads the
	 * dialog; a word they cannot read would defeat it.
	 *
	 * @return string
	 */
	protected function getDeleteConfirmationWord() {
		return KText::_('PRODUCT_DELETE_CONFIRMATION_WORD');
	}

	/**
	 * Deletes the selected products and everything under them.
	 *
	 * SEPARATE FROM `delete`, not a flag on it. The inherited task refuses a product that still has
	 * pages or detail panes, and every other surface - the REST controller, the MCP tools, the CLI -
	 * relies on that refusal. This task is the one place that has been told to go through with it,
	 * and it is reached only from a dialog that made the operator type a confirmation.
	 *
	 * @see ConfigboxProductDeleteHelper::deleteProducts
	 * @see KenedoController::delete for the non-cascading task this deliberately does not touch
	 */
	function deleteCascade() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {
			ConfigboxApiResponse::badRequest('NO_RECORDS_SELECTED', KText::_('Please select a product to delete'))->send();
			return;
		}

		$model = $this->getDefaultModel();

		try {
			$result = ConfigboxProductDeleteHelper::deleteProducts($ids);
		}
		catch (KenedoNotFoundException $e) {

			$this->purgeCacheAfterChanges();
			$model->forgetRecords();

			ConfigboxApiResponse::notFound('PRODUCT_NOT_FOUND', $e->getMessage())->send();

			return;
		}
		catch (KenedoValidationException $e) {

			$this->purgeCacheAfterChanges();
			$model->forgetRecords();

			// 409 for the same reason the plain delete answers 409: the request is well-formed and
			// the caller did nothing wrong - something OUTSIDE the products still needs a record the
			// cascade would have removed, and retrying unchanged will fail again. Nothing was
			// deleted; the whole cascade runs in one transaction.
			$this->addRefusalDetail(ConfigboxApiResponse::conflict('RECORD_IN_USE', $e->getMessage()), $e, 'RECORD_IN_USE')->send();

			return;
		}
		catch (KenedoSystemException $e) {

			$this->purgeCacheAfterChanges();
			$model->forgetRecords();

			$this->sendSystemFailure($e, 'DELETE_FAILED', KText::_('The products could not be deleted.'));

			return;
		}

		ConfigboxApiResponse::ok($result)
			->addMeta('feedback', KText::_('The products and everything in them were deleted.'))
			->send();

	}

}
