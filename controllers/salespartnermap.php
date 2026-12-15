<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerSalesPartnerMap — the world map of the sales partners' territories and of what
 * was sold where. Read-only: territories are assigned on a partner's record.
 *
 * @see ConfigboxCommerce2Territory::getMapData()
 * @see ConfigboxCommerce2Territory::getFigures()
 */
class ConfigboxControllerSalesPartnerMap extends KenedoController {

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
