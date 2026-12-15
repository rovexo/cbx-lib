<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerRegionalSalesManagers — the store's regional sales managers: the people at the
 * store who look after sales partners. A standard metadata-driven Kenedo admin controller.
 */
class ConfigboxControllerRegionalSalesManagers extends KenedoController {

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
	 * @return ConfigboxModelRegionalSalesManagers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRegionalSalesManagers');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewRegionalSalesManagers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewRegionalSalesManagers');
	}

	/**
	 * @return ConfigboxViewRegionalSalesManager
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewRegionalSalesManager');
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
