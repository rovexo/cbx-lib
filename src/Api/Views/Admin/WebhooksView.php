<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use ConfigboxCustomerWebhooks;
use ConfigboxScheduledJobsHelper;
use ConfigboxWebhookEvents;
use KenedoPlatform;
use Rovexo\CbxCore\Api\Models\WebhooksModel as ConfigboxModelWebhooks;
use Rovexo\CbxCore\Api\Views\Admin\WebhooksView as ConfigboxViewAdminwebhooks;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function count;
use function sprintf;

#[LegacyName('ConfigboxViewAdminwebhooks')]
class WebhooksView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminwebhooks';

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

		// What a delivery looks like: the webhook reference, in a new tab (each event's own section is linked
		// from the record's event list).
		$this->contentAfterTitle .= '<p class="form-text cb-webhooks-reference">'.hsc(KText::_('WEBHOOK_REFERENCE_NOTE', 'What each event sends, with examples:'))
			.' <a class="cb-webhooks-data-shapes" href="'.hsc(ConfigboxWebhookEvents::getReferenceUrl()).'" target="_blank" rel="noopener">'
			.hsc(KText::_('WEBHOOK_REFERENCE_LINK', 'Data shapes of the webhook events')).'</a></p>';

		// The webhooks customers set up themselves are not in this list: say where they are.
		$customerHooks = count(ConfigboxCustomerWebhooks::getAll());
		if ($customerHooks) {
			$this->contentAfterTitle .= '<p class="form-text cb-webhooks-customer-note">'.hsc(($customerHooks === 1) ? KText::_('CWH_ADMIN_STORE_NOTE_ONE', 'Your customers and sales partners have 1 webhook of their own.') : sprintf(KText::_('CWH_ADMIN_STORE_NOTE', 'Your customers and sales partners have %s webhooks of their own.'), $customerHooks))
				.' <a href="'.hsc(KLink::getRoute('index.php?option=com_configbox&controller=admincustomerwebhooks', false)).'">'.KText::_('CWH_ADMIN_TITLE', 'Customer webhooks').'</a></p>';
		}
	}

}
