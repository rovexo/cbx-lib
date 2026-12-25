<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminpaymentproviders extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpaymentproviders';

	/**
	 * @return ConfigboxModelPaymentProvider
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPaymentProvider');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_PAYMENT_LIST_TITLE');
	}

	/**
	 * Says so under the title when the check on open payments is not on a schedule on this site -
	 * nothing when it is, or when the job is not needed here (a provider says so: needsScheduledCheck()).
	 */
	protected function prepareTemplateVarsList() {
		parent::prepareTemplateVarsList();
		$this->contentAfterTitle = ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_PAYMENTS_POLL);
	}

}
