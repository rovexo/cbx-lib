<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminpaymentmethod extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminpaymentmethods';

	public $settings;

	/**
	 * @return ConfigboxModelPaymentMethods
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPaymentMethods');
	}

	function getPageTitle() {
		return KText::_('Payment Method');
	}

	/**
	 * Says so under the title when the check on open payments is not on a schedule on this site -
	 * nothing when it is, or when the job is not needed here.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_PAYMENTS_POLL);
	}

}
