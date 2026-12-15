<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminwebhook extends KenedoView {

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

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminWebhooks::initFormEach';
		return $calls;
	}

	function getPageTitle() {
		return KText::_('Webhook');
	}

	/**
	 * Says so under the title when the delivery of waiting webhooks is not on a schedule on this site -
	 * nothing when it is, or when the job is not needed here.
	 */
	protected function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		$this->contentAfterTitle = ConfigboxScheduledJobsHelper::renderNotice(ConfigboxScheduledJobsHelper::JOB_WEBHOOKS_DELIVER);
	}

}
