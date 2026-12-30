<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxWebhookHelper;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\Admin\WebhookDeliveriesController as ConfigboxControllerAdminwebhookdeliveries;
use Rovexo\CbxCore\Api\Models\WebhookDeliveriesModel as ConfigboxModelWebhookDeliveries;
use Rovexo\CbxCore\Api\Views\Admin\WebhookDeliveriesView as ConfigboxViewAdminwebhookdeliveries;
use Rovexo\CbxCore\Api\Views\Admin\WebhookDeliveryView as ConfigboxViewAdminwebhookdelivery;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The deliveries of a webhook: a read-only list under the webhook, and the retry of one delivery.
 */
#[LegacyName('ConfigboxControllerAdminwebhookdeliveries')]
class WebhookDeliveriesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminwebhookdeliveries';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Retrying sends the delivery again.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'retryDelivery' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return ConfigboxModelWebhookDeliveries
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelWebhookDeliveries');
	}

	/**
	 * @return ConfigboxViewAdminwebhookdeliveries
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminwebhookdeliveries
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminwebhookdeliveries');
	}

	/**
	 * @return ConfigboxViewAdminwebhookdelivery
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminwebhookdelivery');
	}

	/**
	 * A new attempt at one delivery (id), whatever its schedule says.
	 */
	function retryDelivery() {

		$this->isAuthorized() or $this->abortUnauthorized();

		try {
			$delivery = ConfigboxWebhookHelper::retry(KRequest::getInt('id', 0));
		}
		catch (KenedoValidationException $e) {
			ConfigboxApiResponse::notFound('NO_SUCH_DELIVERY', $e->getMessage())->send();
			return;
		}

		if ($delivery['status'] !== ConfigboxWebhookHelper::STATUS_OK) {
			ConfigboxApiResponse::conflict('RETRY_FAILED', KText::sprintf('The receiver did not take it - %s %s', $delivery['response_status'] ? $delivery['response_status'] : KText::_('no answer'), $delivery['response_excerpt']))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('delivery' => (int) $delivery['id']))->addMeta('feedback', KText::sprintf('Delivered - the receiver answered %s.', $delivery['response_status']))->send();

	}

}
