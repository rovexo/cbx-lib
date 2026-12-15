<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerSalesPartnerProducts — a sales partner's own commission and overage percentages
 * for single products. Shown as a child list on the sales partner's record.
 */
class ConfigboxControllerSalesPartnerProducts extends KenedoController {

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
	 * @return ConfigboxModelSalesPartnerProducts
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerProducts');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewSalesPartnerProducts
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewSalesPartnerProducts');
	}

	/**
	 * @return ConfigboxViewSalesPartnerProduct
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewSalesPartnerProduct');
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
