<?php

namespace Rovexo\CbxCore\Catalog\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxAssignmentsHelper;
use ConfigboxBuilderAssistant;
use ConfigboxBuilderRecords;
use ConfigboxBuilderRelease;
use ConfigboxBuilderSession;
use ConfigboxBuilderWorkingCopy;
use ConfigboxConfiguration;
use ConfigboxQuestion;
use Exception;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\AssistantController as ConfigboxControllerAdminassistant;
use Rovexo\CbxCore\Catalog\Controllers\Admin\BuilderController as ConfigboxControllerAdminbuilder;
use Rovexo\CbxCore\Catalog\Views\Admin\BuilderView as ConfigboxViewAdminbuilder;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function array_filter;
use function array_intersect;
use function array_map;
use function array_values;
use function explode;

/**
 * What the builder's bar and its "Point at it" ask for, on the storefront.
 *
 * The name starts with "admin" on purpose: its tasks need the back office's permission, and they get the back office's
 * texts. The administrator is the one the builder was opened for (ConfigboxBuilderSession::actAsAdministrator()).
 *
 * @see ConfigboxControllerAdminassistant the conversation
 */
#[LegacyName('ConfigboxControllerAdminbuilder')]
class BuilderController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbuilder';

	/** @return string[] */
	protected function getTaskGuards() {
		return array(
			'release'        => KenedoController::GUARD_FORM,
			'moveUp'         => KenedoController::GUARD_FORM,
			'deleteRecord'   => KenedoController::GUARD_FORM,
			'applyPreselected' => KenedoController::GUARD_FORM,
			'startWorkingCopy' => KenedoController::GUARD_FORM,
			'discardWorkingCopy' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @param string $task
	 * @return bool Only in an open builder: a back-office login alone has no builder to work on
	 */
	public function isAuthorized($task = '') {
		return ConfigboxBuilderSession::actAsAdministrator();
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return NULL;
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/** The bar and the assistant's panel, as HTML. */
	function getPanel() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$this->getBuilderView()->renderView('bar');

		KenedoView::getView('ConfigboxViewAdminassistant')->display();
		$this->getBuilderView()->renderView('dialogs');
	}

	/** The bar alone: its state changes with what is added. */
	function getBar() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->getBuilderView()->renderView('bar');
	}

	/** What can be done with the thing pointed at. */
	function getToolbar() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->getBuilderView()->setRecord(KRequest::getString('entity', ''), KRequest::getInt('id', 0))->renderView('toolbar');
	}

	/** The dialog before releasing, with its checks. */
	function getReleaseDialog() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$view = $this->getBuilderView();
		$view->report = ConfigboxBuilderRelease::getReport($view->productId);
		$view->renderView('release');
	}

	/** The line above the shop in the tab "View as a visitor" opens. */
	function getPreviewBar() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->getBuilderView()->renderView('preview');
	}

	function release() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$listIds = array_values(array_filter(array_map('intval', explode(',', KRequest::getString('listIds', '')))));

		$this->answer(function() use ($listIds) {

			$productId = KRequest::getInt('productId', 0);
			$isCopy = (ConfigboxBuilderWorkingCopy::getByCopy($productId) !== null);
			$place = $isCopy ? ConfigboxBuilderWorkingCopy::getCounterpart($productId, KRequest::getInt('pageId', 0)) : null;
			$releasedId = ConfigboxBuilderRelease::release($productId, $listIds);

			// The address is made afterwards: the first page can be another one now
			return array('productId' => $releasedId, 'redirectUrl' => $isCopy ? ConfigboxBuilderAssistant::getUrlOrStart($place) : '');
		});
	}

	/** Makes the working copy of a public product, or finds the one there is. */
	function startWorkingCopy() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$this->answer(function() {

			$productId = KRequest::getInt('productId', 0);
			$copyId = ConfigboxBuilderWorkingCopy::create($productId, ConfigboxBuilderSession::getUserId());

			return array('productId' => $copyId, 'redirectUrl' => ConfigboxBuilderWorkingCopy::getUrlOfCounterpart($productId, KRequest::getInt('pageId', 0)));
		});
	}

	function discardWorkingCopy() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$this->answer(function() {

			$copyId = KRequest::getInt('productId', 0);
			$url = ConfigboxBuilderWorkingCopy::getUrlOfCounterpart($copyId, KRequest::getInt('pageId', 0));

			return array('productId' => ConfigboxBuilderWorkingCopy::discard($copyId), 'redirectUrl' => $url);
		});
	}

	function moveUp() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$this->answer(function() {
			return array('moved' => ConfigboxBuilderRecords::moveUp(KRequest::getString('entity', ''), KRequest::getInt('id', 0), KRequest::getInt('listId', 0)));
		});
	}

	function deleteRecord() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$this->answer(function() {

			$entity = KRequest::getString('entity', '');
			$place = ConfigboxBuilderAssistant::findPlace($entity, KRequest::getInt('id', 0));

			ConfigboxBuilderRecords::delete($entity, KRequest::getInt('id', 0));

			// Where the page looked at is gone, the product's first one is next
			$product = ($entity === 'page') ? ConfigboxBuilderAssistant::findPlace('product', $place['productId']) : null;

			return array('deleted' => true, 'redirectUrl' => $product ? ConfigboxBuilderAssistant::getUrlOrStart($product) : '');
		});
	}

	/**
	 * Gives questions the assistant has just written their preselected answer in the administrator's own configuration,
	 * where nothing is chosen: that configuration is older than the questions.
	 */
	function applyPreselected() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$this->answer(function() {

			$productId = KRequest::getInt('productId', 0);
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$position = $positionModel->getPosition($positionModel->getId());
			$applied = array();

			if (!$position || (int) $position->prod_id !== $productId) {
				return array('questionIds' => $applied);
			}

			$configuration = ConfigboxConfiguration::getInstance($position->id);
			$asked = array_map('intval', explode(',', KRequest::getString('questionIds', '')));

			foreach (array_intersect($asked, array_map('intval', ConfigboxAssignmentsHelper::getProductQuestionIds($productId))) as $questionId) {

				$question = ConfigboxQuestion::getQuestion($questionId);
				$value = $question ? $question->getInitialValue() : null;

				if ($value !== null && (string) $configuration->getSelection($questionId) === '' && $question->applies()) {
					$configuration->setSelection($questionId, $value);
					$applied[] = $questionId;
				}
			}

			return array('questionIds' => $applied);
		});
	}

	/**
	 * @param callable $work Returns the data of the answer
	 */
	protected function answer(callable $work) {

		try {
			ConfigboxApiResponse::ok($work())->send();
		}
		catch (Exception $e) {
			if (!($e instanceof KenedoValidationException)) {
				KLog::logException($e);
			}
			ConfigboxApiResponse::conflict('BUILDER_REFUSED', $e->getMessage())->send();
		}
	}

	/** @return ConfigboxViewAdminbuilder For the product of the request */
	protected function getBuilderView() {
		return KenedoView::getView('ConfigboxViewAdminbuilder')->setProductId(KRequest::getInt('productId', 0));
	}

}
