<?php

namespace Rovexo\CbxCore\Payment\Views\Admin;

use ConfigboxScheduledJobsHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Models\PaymentProviderModel as ConfigboxModelPaymentProvider;
use Rovexo\CbxCore\Payment\Views\Admin\PaymentProvidersView as ConfigboxViewAdminpaymentproviders;

#[LegacyName('ConfigboxViewAdminpaymentproviders')]
class PaymentProvidersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminpaymentproviders';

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
