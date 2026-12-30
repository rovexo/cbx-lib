<?php

namespace Rovexo\CbxCore\Configurator\Controllers;

use ConfigboxApiResponse;
use ConfigboxChatAdvisorHelper;
use ConfigboxConfiguration;
use ConfigboxConfiguratorApiHelper;
use ConfigboxLoginHelper;
use ConfigboxPermissionHelper;
use ConfigboxProductImageHelper;
use ConfigboxVisualization;
use KRequest;
use KSession;
use Rovexo\CbxCore\Configurator\Controllers\M2ConfiguratorController as ConfigboxControllerM2configurator;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function json_encode;

#[LegacyName('ConfigboxControllerM2configurator')]
class M2ConfiguratorController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'm2configurator';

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

		// Only the visitor's own configuration - the same answer as configuratorpage's tasks, so that
		// configbox/m2 starts it anew (configbox/configurationsession)
		if ($positionModel->userOwnsPosition($positionId) == false) {
			ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();
			return;
		}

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

		// Whether this request starts a new visitor's session (no ConfigBox cookie came with it): noted before the
		// first write, which makes the session real. See onConfigboxAfterRestoreConfiguration below.
		$startsSession = KSession::isPending();

		// The configuration's tax is Magento's for the product on whose page it is made
		\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Pricing\Tax\HostProductRates::class)->noteShown(
			(int) ($configInfo['prod_id'] ?? 0),
			(int) ($configInfo['mage_prod_id'] ?? 0)
		);

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$productModel = KenedoModel::getModel('ConfigboxModelProduct');
		$pageModel = KenedoModel::getModel('ConfigboxModelConfiguratorpage');

		$positionId = isset($configInfo['position_id']) ? (int) $configInfo['position_id'] : null;

		// Only the visitor's own configuration is drawn and taken up again; any other counts as absent, and the
		// visitor gets one of their own from the selections sent along. Asked before getPosition(), which keeps
		// what it loaded.
		if ($positionId && $positionModel->userOwnsPosition($positionId)) {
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

			// The configuration of a new visitor, started under the session this request made - what
			// configuratorpage.restoreConfiguration is on Joomla and WordPress (ConfigboxConfigurationLinks::restore()).
			// Not for a returning visitor. Nothing is left out here: the third argument is always empty.
			if ($startsSession) {
				KenedoObserver::triggerEvent('onConfigboxAfterRestoreConfiguration', array((int) $positionId, (int) $configInfo['prod_id'], array()));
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

		// Only the visitor's own configuration (as configuratorpage.getVisualization)
		if ($positionId && KenedoModel::getModel('ConfigboxModelCartposition')->userOwnsPosition($positionId) == false) {
			ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();
			return;
		}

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