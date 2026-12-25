<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerM2configurator extends KenedoController {

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultView() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * THE LOGIN GATE for the Magento fragment path - the same rule as
	 * ConfigboxControllerConfiguratorpage::execute(), for the tasks the product page's script
	 * calls instead of the page task. getConfiguratorHtml is injected as HTML, so a refused guest
	 * gets the login-required view where the configurator would have landed (the storefront's
	 * ConfigboxViewM2configurator already renders that note instead of the loader for a guest,
	 * so this is the server-side guarantee behind it, not the usual path); the pricing and
	 * visualization tasks are XHR and get the API contract's 403.
	 *
	 * @param string $task
	 * @see ConfigboxPermissionHelper::canUseConfigurator()
	 */
	public function execute($task) {

		if (ConfigboxPermissionHelper::canUseConfigurator() == false) {

			if ($task == 'getConfiguratorHtml') {
				KenedoView::getView('ConfigboxViewLoginrequired')->display();
			}
			else {
				// The sign-in URL rides along as meta - see ConfigboxControllerConfiguratorpage::execute().
				ConfigboxLoginHelper::getLoginRequiredResponse(KText::_('Please sign in to use the configurator.'))->send();
			}

			return;
		}

		parent::execute($task);

	}

	function getPricing() {

		$positionId = KRequest::getInt('cartPositionId');

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$positionModel->setId($positionId, false);
		$position = $positionModel->getPosition($positionId);

		// The total m2.js puts into Magento's price box: none for a customer who may not see the product's
		// prices (ConfigboxConfiguratorApiHelper::mayShowPrices()); the note stands there instead where the
		// prices come with a quote.
		if (ConfigboxConfiguratorApiHelper::mayShowPrices($position ? $position->prod_id : 0) == false) {
			$note = ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote() ? KText::_('PRICES_ON_REQUEST_NOTE') : '';
			echo json_encode(array('pricesHidden' => true, 'note' => $note));
			return;
		}

		echo json_encode(ConfigboxConfiguratorApiHelper::pricingForBrowser($positionModel->getPricing(), $position->prod_id));

	}

	function getConfiguratorHtml() {

		$configInfo = KRequest::getArray('configInfo');
		$taxRate = KRequest::getFloat('taxRate');
		KSession::set('cbtaxrate', $taxRate);

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$productModel = KenedoModel::getModel('ConfigboxModelProduct');
		$pageModel = KenedoModel::getModel('ConfigboxModelConfiguratorpage');

		$positionId = isset($configInfo['position_id']) ? $configInfo['position_id'] : null;

		if ($positionId) {
			$position = $positionModel->getPosition($positionId);
		}
		else {
			$position = null;
		}

		// If the position is not there, create a position and set the selections
		if ($position) {

			$positionModel->setId($positionId);
			$data = array('finished' => 0);
			$positionModel->editPosition($positionId, $data);

		} else {

			$positionId = $pageModel->ensureProperCartEnvironment($configInfo['prod_id']);

			// If the config info came with selections, then unset defaults and set them
			if (!empty($configInfo['selections'])) {

				$configuration = ConfigboxConfiguration::getInstance($positionId);

				// Remove any defaults..
				$configurationSelections = $configuration->getSelections(false);
				foreach ($configurationSelections as $questionId => $selection) {
					$configuration->setSelection($questionId, null);
				}

				// ..then set the selections from the config info
				if (!empty($configInfo['selections'])) {
					foreach ($configInfo['selections'] as $questionId => $selection) {
						$configuration->setSelection($questionId, $selection);
					}
				}

			}

		}

		$product = $productModel->getProduct($configInfo['prod_id']);

		KenedoView::getView('ConfigboxViewConfiguratorpage')
			->setCartPositionId($positionId)
			->setPageId($product->firstPageId)
			->display();

		// The chat advisor floats above the page. On Magento the configurator arrives through
		// THIS injected fragment (m2.js getConfiguratorHtml), not the full-page configuratorpage
		// path — so the panel must render here too, exactly like
		// ConfigboxControllerConfiguratorpage::display() does for the full-page platforms.
		// After display() on purpose: the injected fragment is the only markup this platform
		// ever gets, and the panel is a floating sibling of the page content within it.
		if (ConfigboxChatAdvisorHelper::isConfigured()) {
			KenedoView::getView('ConfigboxViewChatadvisor')->setSurface('configurator')->renderView();
		}

	}

	function getVisualizationHtml() {

		$positionId = KRequest::getInt('positionId');
		$productId = KRequest::getInt('productId');
		$pageId = KRequest::getInt('pageId');

		$productModel = KenedoModel::getModel('ConfigboxModelProduct');

		// Get the product
		$product = $productModel->getProduct($productId);

		if ($product->visualization_type == 'composite' && ConfigboxProductImageHelper::hasProductImage($positionId)) {
			$visualizationView = KenedoView::getView('ConfigboxViewBlockvisualization');
			$visualizationView->setPositionId($positionId);
			echo $visualizationView->getHtml();
		}
		elseif (ConfigboxVisualization::isGenerated($product)) {
			echo KenedoView::getView('ConfigboxViewGeneratedvisualization')->setPositionId($positionId)->getHtml();
		}

	}

}