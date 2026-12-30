<?php

namespace Rovexo\CbxCore\Payment\Views\Admin;

use ConfigboxScheduledJobsHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Models\PaymentMethodsModel as ConfigboxModelPaymentMethods;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentMethodView as ConfigboxViewAdminpaymentmethod;

#[LegacyName('ConfigboxViewAdminpaymentmethod')]
class PaymentMethodView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpaymentmethod';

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
