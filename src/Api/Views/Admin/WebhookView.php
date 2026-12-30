<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use ConfigboxScheduledJobsHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Api\Models\WebhooksModel as ConfigboxModelWebhooks;
use Rovexo\CbxCore\Api\Views\Admin\WebhookView as ConfigboxViewAdminwebhook;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminwebhook')]
class WebhookView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminwebhook';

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
