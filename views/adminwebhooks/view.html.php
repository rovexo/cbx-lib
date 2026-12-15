<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminwebhooks extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminwebhooks';

	/**
	 * @return ConfigboxModelWebhooks
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelWebhooks');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/webhooks.css';
		return $urls;
	}

	function getPageTitle() {
		return KText::_('Webhooks');
	}

	/**
	 * Says so under the title when the delivery of waiting webhooks is not on a schedule on this site -
	 * nothing when it is, or when the job is not needed here.
	 */
	protected function prepareTemplateVarsList() {
		parent::prepareTemplateVarsList();
		$this->contentAfterTitle = ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_WEBHOOKS_DELIVER);

		// The webhooks customers set up themselves are not in this list: say where they are.
		$customerHooks = count(ConfigboxCustomerWebhooks::getAll());
		if ($customerHooks) {
			$this->contentAfterTitle .= '<p class="form-text cb-webhooks-customer-note">'.hsc(sprintf(KText::_('CWH_ADMIN_STORE_NOTE', 'Your customers and sales partners have %s webhooks of their own.'), $customerHooks))
				.' <a href="'.hsc(KLink::getRoute('index.php?option=com_configbox&controller=admincustomerwebhooks', false)).'">'.KText::_('CWH_ADMIN_TITLE', 'Customer webhooks').'</a></p>';
		}
	}

}
