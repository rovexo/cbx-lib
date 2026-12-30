<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxWebhookHelper;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\Admin\WebhooksController as ConfigboxControllerAdminwebhooks;
use Rovexo\CbxCore\Api\Models\WebhooksModel as ConfigboxModelWebhooks;
use Rovexo\CbxCore\Api\Views\Admin\WebhooksView as ConfigboxViewAdminwebhooks;
use Rovexo\CbxCore\Api\Views\Admin\WebhookView as ConfigboxViewAdminwebhook;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Webhooks: the stock CRUD, plus the test event and a delivery pass on demand. The test posts the
 * webhook's own form (the actions row), so the id arrives as `id`, and answers like a save does.
 *
 * @see ConfigboxWebhookHelper
 */
#[LegacyName('ConfigboxControllerAdminwebhooks')]
class WebhooksController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminwebhooks';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Delivering what is due sends it.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'deliverDue' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return ConfigboxModelWebhooks
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelWebhooks');
	}

	/**
	 * @return ConfigboxViewAdminwebhooks
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminwebhooks
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminwebhooks');
	}

	/**
	 * @return ConfigboxViewAdminwebhook
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminwebhook');
	}

	/**
	 * Sends the test event to one webhook (id) and reports what came back.
	 */
	function sendTest() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$id = KRequest::getInt('id', 0);

		try {
			$delivery = ConfigboxWebhookHelper::sendTest($id);
		}
		catch (KenedoValidationException $e) {
			ConfigboxApiResponse::notFound('NO_SUCH_WEBHOOK', $e->getMessage())->send();
			return;
		}

		if ($delivery['status'] !== ConfigboxWebhookHelper::STATUS_OK) {
			ConfigboxApiResponse::conflict('TEST_FAILED', KText::sprintf('The receiver did not take it - %s %s', $delivery['response_status'] ? $delivery['response_status'] : KText::_('no answer'), $delivery['response_excerpt']))->send();
			return;
		}

		ConfigboxApiResponse::ok(array('delivery' => (int) $delivery['id']))->addMeta('feedback', KText::sprintf('Delivered - the receiver answered %s.', $delivery['response_status']))->send();

	}

	/**
	 * Sends what is due now - the maintenance job's pass, by hand.
	 */
	function deliverDue() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$report = ConfigboxWebhookHelper::deliverDue(200, (bool) KRequest::getInt('force', 0));

		ConfigboxApiResponse::ok($report)->addMeta('feedback', KText::sprintf('%s attempted, %s delivered, %s failed, %s given up.', $report['attempted'], $report['delivered'], $report['failed'], $report['dead']))->send();

	}

}
