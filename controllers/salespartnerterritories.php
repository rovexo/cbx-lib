<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerSalesPartnerTerritories — a sales partner's territories as records. The back
 * office assigns them on the partner's record (ConfigboxControllerCompanies::addTerritory());
 * this controller is the standard Kenedo one behind the entity.
 */
class ConfigboxControllerSalesPartnerTerritories extends KenedoController {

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

	/**
	 * @return ConfigboxModelSalesPartnerTerritories
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerTerritories');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewSalesPartnerTerritories
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewSalesPartnerTerritories');
	}

	/**
	 * @return ConfigboxViewSalesPartnerTerritory
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewSalesPartnerTerritory');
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

}
