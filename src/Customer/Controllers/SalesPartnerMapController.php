<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxCommerce2Partner;
use ConfigboxCommerce2SettingsFields;
use ConfigboxCommerce2Territory;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\SalesPartnerMapController as ConfigboxControllerSalesPartnerMap;
use Rovexo\CbxCore\Customer\Views\SalesPartnerMapView as ConfigboxViewSalesPartnerMap;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function json_encode;

/**
 * ConfigboxControllerSalesPartnerMap — the world map of the sales partners' territories and of what
 * was sold where. Read-only: territories are assigned on a partner's record.
 *
 * @see ConfigboxCommerce2Territory::getMapData()
 * @see ConfigboxCommerce2Territory::getFigures()
 */
#[LegacyName('ConfigboxControllerSalesPartnerMap')]
class SalesPartnerMapController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salespartnermap';

	/**
	 * With sales partners switched off there is nothing to show here: on to the settings, where the
	 * switch is.
	 *
	 * @param string $task
	 */
	public function execute($task) {

		if (ConfigboxCommerce2Partner::isEnabled() == false) {
			KenedoPlatform::p()->sendSystemMessage(ConfigboxCommerce2Partner::getDisabledNotice(), 'notice');
			$this->setRedirect(ConfigboxCommerce2SettingsFields::getSettingsLink('sales_partners_start'));
			$this->redirect();
			return;
		}

		parent::execute($task);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewSalesPartnerMap
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewSalesPartnerMap');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	function display() {
		$this->wrapViewAndDisplay($this->getDefaultView());
	}

	/**
	 * The order and quote figures for one period, as JSON - what the map asks for when another
	 * period is chosen.
	 */
	/**
	 * Who sells where, as JSON - what the map asks for after a territory was assigned on it or a
	 * company was changed in its dialog. The same data the page comes with.
	 */
	function data() {

		$data = ConfigboxCommerce2Territory::getMapData();
		unset($data['currency']);

		$this->sendJsonResponse($data);
	}

	function figures() {

		KenedoPlatform::p()->setDocumentMimeType('application/json');
		echo json_encode(ConfigboxCommerce2Territory::getFigures(KRequest::getString('period', ConfigboxCommerce2Territory::DEFAULT_PERIOD)), JSON_UNESCAPED_UNICODE);
	}

}
