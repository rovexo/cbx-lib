<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxCustomerWebhooks;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\Admin\CustomerWebhooksController as ConfigboxControllerAdmincustomerwebhooks;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Customer webhooks in the back office: every webhook customers and sales partner people set up for
 * themselves (ConfigboxCustomerWebhooks), to look at, pause, switch on again and delete. Made and
 * changed only by their owners - the store's screen is for keeping an eye on them.
 *
 * A pause from here is the store's: the owner cannot switch it on again (paused_by = store).
 */
#[LegacyName('ConfigboxControllerAdmincustomerwebhooks')]
class CustomerWebhooksController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admincustomerwebhooks';

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdmincustomerwebhooks');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/** AJAX: pause one (id). */
	function pauseWebhook() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->answer(ConfigboxCustomerWebhooks::setActiveByStore(KRequest::getInt('id', 0), false), KText::_('CWH_ADMIN_PAUSED', 'Paused. The customer cannot switch it on again - only you can.'));
	}

	/** AJAX: switch one on again (id). */
	function resumeWebhook() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->answer(ConfigboxCustomerWebhooks::setActiveByStore(KRequest::getInt('id', 0), true), KText::_('CWH_ADMIN_RESUMED', 'Switched on again.'));
	}

	/** AJAX: delete one (id), with its delivery log. */
	function deleteWebhook() {
		$this->isAuthorized() or $this->abortUnauthorized();
		$this->answer(ConfigboxCustomerWebhooks::delete(KRequest::getInt('id', 0)), KText::_('CWH_ADMIN_DELETED', 'Deleted, with its delivery log.'));
	}

	/**
	 * @param bool   $done
	 * @param string $feedback
	 */
	protected function answer($done, $feedback) {

		if (!$done) {
			ConfigboxApiResponse::notFound('NO_SUCH_WEBHOOK', KText::_('CWH_ADMIN_GONE', 'There is no such customer webhook any more.'))->send();
			return;
		}

		$row = ConfigboxCustomerWebhooks::getOne(KRequest::getInt('id', 0));

		ConfigboxApiResponse::ok(array('webhook' => $row ? ConfigboxCustomerWebhooks::represent($row) : null))->addMeta('feedback', $feedback)->send();
	}

}
