<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Reference configurations of a product's materials list: the stock CRUD, plus running them and
 * accepting a changed result.
 */
class ConfigboxControllerAdminbomreferences extends KenedoController {

	/**
	 * @return ConfigboxModelBomReferenceConfigs
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelBomReferenceConfigs');
	}

	/**
	 * @return ConfigboxViewAdminbomreferences
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminbomreferences
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminbomreferences');
	}

	/**
	 * @return ConfigboxViewAdminbomreference
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminbomreference');
	}

	/**
	 * Runs the references of one product (product_id) or the selected ones (ids[]) and answers with
	 * the results, for the preview screen and the check screen.
	 */
	function run() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$productId = KRequest::getInt('product_id', 0);
		$ids = array_filter(array_map('intval', (array) KRequest::getVar('ids', array())));

		$results = array();

		if ($productId) {
			$results = ConfigboxBomHelper::runReferencesOfProduct($productId);
		}

		foreach ($ids as $id) {
			$results[$id] = ConfigboxBomHelper::runReference($id)['result'];
		}

		$this->sendJsonResponse(array('results' => $results));

	}

	/**
	 * Accepts a reference's latest result as the new expected one (id).
	 */
	function accept() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$id = KRequest::getInt('id', 0);

		if (!$id || !ConfigboxBomHelper::acceptReferenceResult($id)) {
			$this->sendError(KText::_('There is no run result to accept for this reference.'));
			return;
		}

		$this->sendJsonResponse(array('accepted' => $id));

	}

	/**
	 * @param string $message
	 * @return void
	 */
	protected function sendError($message) {
		ob_clean();
		header('Cache-Control: no-cache, must-revalidate');
		ConfigboxApiResponse::validationFailed('MATERIALS_REFUSED', $message)->send();
	}

}
