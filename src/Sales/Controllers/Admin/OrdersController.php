<?php

namespace Rovexo\CbxCore\Sales\Controllers\Admin;

use CbSettings;
use ConfigboxApiResponse;
use ConfigboxBackOfficeAccounts;
use ConfigboxBomHelper;
use ConfigboxBomPushHelper;
use ConfigboxDomPdfHelper;
use ConfigboxJsonResponse;
use ConfigboxPermissionHelper;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\Admin\OrdersController as ConfigboxControllerAdminorders;
use Rovexo\CbxCore\Sales\Orders\ClassicStatusRules;
use Rovexo\CbxCore\Sales\Models\OrdersModel as ConfigboxModelOrders;
use Rovexo\CbxCore\Sales\Views\Admin\OrdersView as ConfigboxViewAdminorders;
use Rovexo\CbxCore\Sales\Views\Admin\OrderView as ConfigboxViewAdminorder;

use function array_keys;
use function array_slice;
use function implode;
use function in_array;
use function intval;
use function move_uploaded_file;
use function ob_get_clean;
use function ob_start;
use function str_replace;

#[LegacyName('ConfigboxControllerAdminorders')]
class OrdersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminorders';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Uploading an invoice, correcting a materials line and handing the materials over change the order.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'insert_invoice'       => KenedoController::GUARD_FORM,
			'correctMaterialsLine' => KenedoController::GUARD_FORM,
			'pushMaterials'        => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * @return ConfigboxModelOrders
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelOrders');
	}

	/**
	 * @return ConfigboxViewAdminorders
	 */
	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewAdminorders
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAdminorders');
	}

	/**
	 * @return ConfigboxViewAdminorder
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAdminorder');
	}

	public function isAuthorized($task = '') {
		
		if (ConfigboxPermissionHelper::canSeeOrders() !== true) {
			KenedoPlatform::p()->sendSystemMessage('You do not have access to this information.', 'error');
			$this->setRedirect( KenedoPlatform::p()->getPlatformLoginLink());
			return false;
		}
		else {
			return true;
		}
	}

	function cancel() {
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=adminorders',false));
	}
	
	function remove() {

		// Check authorization, abort if negative
		$this->isAuthorized() or $this->abortUnauthorized();

		$ids = $this->getRequestedRecordIds();

		if (empty($ids)) {

			$this->sendJsonResponse(
				ConfigboxJsonResponse::makeOne()
					->setSuccess(false)
					->setErrors(array(KText::_('Please select a record to delete')))
			);

			return;
		}



		$db = KenedoPlatform::getDb();
		$query = "
		SELECT `id`, `user_id`, `status` 
		FROM `#__cbx_classic_order_records` 
		WHERE `id` IN (".implode(',', $ids).")
		";

		$storeId = ConfigboxStoreHelper::getStoreId();
		if ($storeId != 1) {
			$query .= " AND store_id = ".(int)$storeId;
		}

		$db->setQuery($query);
		$removalItems = $db->loadObjectList('id');

		// No matching order in this store. Previously this returned an empty body, which a caller could
		// not tell apart from a crash — say so in the envelope like every other outcome.
		if (!$removalItems) {

			$this->sendJsonResponse(
				ConfigboxJsonResponse::makeOne()
					->setSuccess(false)
					->setErrors(array(KText::_('Please select a record to delete')))
			);

			return;
		}

		$userId = ConfigboxUserHelper::getUserId();

		$platformUserId = KenedoPlatform::p()->getUserId();

		foreach ($removalItems as $item) {

			if ($item->user_id != $userId) {

				if (ConfigboxPermissionHelper::canEditOrders($platformUserId) == false) {

					$this->sendJsonResponse(
						ConfigboxJsonResponse::makeOne()
							->setSuccess(false)
							->setErrors([KText::_('You cannot remove orders of other customers.')])
					);

					return;
				}
			}

			if (ConfigboxPermissionHelper::isPermittedAction('removeOrderRecord',$item) == false) {
				if (ConfigboxPermissionHelper::canEditOrders($platformUserId) == false) {

					$this->sendJsonResponse(
						ConfigboxJsonResponse::makeOne()
							->setSuccess(false)
							->setErrors([KText::_('You cannot remove order %s because if its status.', $item->id)])
					);

					return;

				}
			}

		}

		$model = KenedoModel::getModel('ConfigboxModelOrders');
		try {
			$model->delete( array_keys($removalItems) );
		}
		catch (KenedoException $e) {

			// A refusal says why; a system failure says only that it broke, with the detail in the log.
			$errors = ($e instanceof KenedoValidationException) ? $e->getMessages() : array(KText::_('Records could not be deleted.'));

			$this->sendJsonResponse(
				ConfigboxJsonResponse::makeOne()
					->setSuccess(false)
					->setFeedback('')
					->setErrors($errors)
					->setCustomData('messages', array())
					->setCustomData('ids', array_keys($removalItems))
			);

			return;
		}

		$feedback = KText::_('Records deleted.');

		$this->sendJsonResponse(
			ConfigboxJsonResponse::makeOne()
				->setSuccess(true)
				->setFeedback($feedback)
				->setErrors(array())
				->setCustomData('messages', array($feedback))
				->setCustomData('ids', array_keys($removalItems))
		);

	}
	
	/**
	 * Generates and releases the invoice for an order.
	 *
	 * Answers with data. It used to mutate and then redirect back to the order, which meant the caller
	 * learned the outcome only by reading a system message off the page it landed on.
	 *
	 * Asks for ConfigBox's own permission, and says so when invoicing is off or set to manual upload.
	 */
	function release_invoice() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id');

		if (!$orderId) {
			ConfigboxApiResponse::badRequest('NO_ORDER_SELECTED', KText::_('Please select an order'))->send();
			return;
		}

		if (!CbSettings::getInstance()->get('enable_invoicing') || CbSettings::getInstance()->get('invoice_generation') != 1) {
			ConfigboxApiResponse::conflict('INVOICE_GENERATION_OFF', KText::_('Automatic invoice generation is not switched on for this store.'))->send();
			return;
		}

		$model = KenedoModel::getModel('ConfigboxModelInvoice');

		try {
			$model->generateInvoice($orderId, ConfigboxBackOfficeAccounts::getCurrentUserId());
		}
		catch (KenedoValidationException $e) {

			ConfigboxApiResponse::conflict('INVOICE_GENERATION_FAILED', $e->getMessage())
				->addErrorsFromMessages('INVOICE_GENERATION_FAILED', array_slice($e->getMessages(), 1))
				->send();

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'INVOICE_GENERATION_FAILED', KText::_('The invoice could not be generated.'));

			return;
		}

		$this->markInvoiceReleased($orderId);

		ConfigboxApiResponse::ok(array('orderId' => $orderId, 'invoiceReleased' => true))
			->addMeta('feedback', KText::_('Invoice was generated and released.'))
			->send();

	}

	/**
	 * Attaches an uploaded invoice file to an order and releases it.
	 *
	 * @see release_invoice() for the notes that apply to both.
	 */
	function insert_invoice() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id');

		// Sent before the page's script was ready: the answer is the order again, with what happened.
		$page = KLink::getRoute('index.php?option=com_configbox&controller=adminorders'.($orderId ? '&task=edit&id='.$orderId : ''), false);

		if (!$orderId) {
			ConfigboxApiResponse::badRequest('NO_ORDER_SELECTED', KText::_('Please select an order'))->sendOrRedirect($page, $page);
			return;
		}

		if (!CbSettings::getInstance()->get('enable_invoicing') || CbSettings::getInstance()->get('invoice_generation') != 2) {
			ConfigboxApiResponse::conflict('INVOICE_UPLOAD_OFF', KText::_('Uploading invoices is not switched on for this store.'))->sendOrRedirect($page, $page);
			return;
		}

		$file = KRequest::getFile('invoice_file');

		if (empty($file['tmp_name'])) {
			ConfigboxApiResponse::badRequest('NO_INVOICE_FILE', KText::_('No invoice file uploaded.'))->sendOrRedirect($page, $page);
			return;
		}

		$customInvoicePath = KenedoPlatform::p()->getTmpPath().'/'.$file['name'];

		if (!move_uploaded_file($file['tmp_name'], $customInvoicePath)) {
			ConfigboxApiResponse::serverError('INVOICE_UPLOAD_FAILED', KText::_('Could not upload invoice file. Check folder permissions for tmp folder.'))->sendOrRedirect($page, $page);
			return;
		}

		$model = KenedoModel::getModel('ConfigboxModelInvoice');

		try {
			$model->insertInvoice(
				$orderId,
				ConfigboxBackOfficeAccounts::getCurrentUserId(),
				$customInvoicePath,
				KRequest::getString('invoice_number_prefix', ''),
				KRequest::getString('invoice_number_serial', '')
			);
		}
		catch (KenedoValidationException $e) {

			// A missing invoice number is the operator's to supply, and the field it belongs to travels
			// with it - it used to arrive as an untargeted sentence next to a form with two inputs.
			$this->addRefusalDetail(ConfigboxApiResponse::conflict('INVOICE_INSERT_FAILED', $e->getMessage()), $e, 'INVOICE_INSERT_FAILED')->sendOrRedirect($page, $page);

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'INVOICE_INSERT_FAILED', KText::_('The invoice could not be stored.'), $page);

			return;
		}

		$this->markInvoiceReleased($orderId);

		ConfigboxApiResponse::ok(array('orderId' => $orderId, 'invoiceReleased' => true))
			->addMeta('feedback', KText::_('Invoice was inserted and released.'))
			->sendOrRedirect($page, $page);

	}

	/**
	 * Flags an order's invoice as released. Both invoice tasks end this way.
	 *
	 * @param int $orderId
	 * @return void
	 */
	protected function markInvoiceReleased($orderId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_classic_order_records` SET `invoice_released` = '1' WHERE `id` = ".(int)$orderId);
		$db->query();

	}

	/**
	 * Sets an order's status. The same status again changes nothing and sends nothing (answer `changed: false`).
	 *
	 * Answers with data, and now reports a failure as one: it used to queue a system message and
	 * redirect either way, so a rejected status change looked exactly like an accepted one.
	 */
	function update_status() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id');

		// Sent before the page's script was ready: the answer is the order again, with what happened.
		$page = KLink::getRoute('index.php?option=com_configbox&controller=adminorders'.($orderId ? '&task=edit&id='.$orderId : ''), false);

		if (!$orderId) {
			ConfigboxApiResponse::badRequest('NO_ORDER_SELECTED', KText::_('Please select an order'))->sendOrRedirect($page, $page);
			return;
		}

		$status = KRequest::getInt('status');

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

		// Update without a change of status: nothing happens - no e-mail, no webhook, no status plugin.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_classic_order_records` WHERE `id` = :id", array('id' => $orderId));
		$current = $db->loadResult();

		if ($current !== null && (int) $current === $status) {
			ConfigboxApiResponse::ok(array('orderId' => $orderId, 'status' => $status, 'changed' => false))
				->addMeta('feedback', KText::_('ORDER_STATUS_UNCHANGED', 'The order already has this status. Nothing was sent.'))
				->sendOrRedirect($page, $page);
			return;
		}

		try {
			Cbx::get(ClassicStatusRules::class)->assertMaySet((int) $current, $status);
			$orderModel->setStatus($status, $orderId);
		}
		catch (KenedoValidationException $e) {

			ConfigboxApiResponse::conflict('STATUS_UPDATE_FAILED', $e->getMessage())
				->addErrorsFromMessages('STATUS_UPDATE_FAILED', array_slice($e->getMessages(), 1))
				->sendOrRedirect($page, $page);

			return;
		}
		catch (KenedoSystemException $e) {

			$this->sendSystemFailure($e, 'STATUS_UPDATE_FAILED', KText::_('The order status could not be changed.'), $page);

			return;
		}

		ConfigboxApiResponse::ok(array('orderId' => $orderId, 'status' => $status, 'changed' => true))
			->addMeta('feedback', KText::_('Order Status updated.'))
			->sendOrRedirect($page, $page);

	}
	

	/**
	 * The order's frozen materials as a CSV download: the purchasing list, every line, or the cut
	 * list (order_id, view).
	 */
	function materialsCsv() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id', 0);
		$view = KRequest::getString('view', 'purchasing');

		if (!in_array($view, array('purchasing', 'lines', 'cut'), true)) {
			$view = 'purchasing';
		}

		$csv = ConfigboxBomHelper::getFrozenMaterialsCsv($orderId, $view);

		return $this->getResponses()->download($csv, 'order-'.$orderId.'-materials-'.$view.'.csv', 'text/csv; charset=utf-8')
			->setHeader('Cache-Control', 'no-store');

	}

	/**
	 * The production sheet: the order's frozen materials as a PDF (order_id). Costs never go on it.
	 */
	function materialsPdf() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id', 0);

		$view = KenedoView::getView('ConfigboxViewAdminordermaterialspdf');
		$view->orderId = $orderId;

		ob_start();
		$view->display();
		$html = ob_get_clean();

		$domPdf = ConfigboxDomPdfHelper::render($html, $view->pageDecorationView);
		$domPdf->stream('production-sheet-'.$orderId, array('Attachment' => 1));

		$this->finishResponse();

	}

	/**
	 * A production planner corrects a frozen line (order_id, line_id, quantity | removed).
	 */
	function correctMaterialsLine() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id', 0);
		$lineId = KRequest::getInt('line_id', 0);
		$quantity = KRequest::getVar('quantity', null);
		$removed = KRequest::getVar('removed', null);

		$changed = ConfigboxBomHelper::correctFrozenLine(
			$lineId,
			($quantity === null || $quantity === '') ? null : (float) str_replace(',', '.', (string) $quantity),
			($removed === null || $removed === '') ? null : (bool) (int) $removed
		);

		$this->setRedirect($this->materialsBackUrl($orderId), $changed ? KText::_('The materials line was corrected.') : KText::_('There is no such materials line.'), $changed ? 'message' : 'error');

	}

	/**
	 * Hands the order's frozen materials to one part source (order_id, source_id) and records it.
	 */
	function pushMaterials() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id', 0);
		$sourceId = KRequest::getInt('source_id', 0);

		try {
			$record = ConfigboxBomPushHelper::pushOrder($orderId, $sourceId, ConfigboxBomPushHelper::TRIGGER_MANUAL);
		}
		catch (KenedoValidationException $e) {
			$this->setRedirect($this->materialsBackUrl($orderId), $e->getMessage(), 'error');
			return;
		}

		$this->setRedirect($this->materialsBackUrl($orderId), $record['message'], ($record['status'] === ConfigboxBomPushHelper::STATUS_OK) ? 'message' : 'error');

	}

	/**
	 * A production planner adds a part to a frozen position (order_id, position_id, part_id, quantity).
	 */
	function addMaterialsLine() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('order_id', 0);
		$positionId = KRequest::getInt('position_id', 0);
		$partId = KRequest::getInt('part_id', 0);
		$quantity = (float) str_replace(',', '.', KRequest::getString('quantity', '1'));

		if (!$partId) {
			$this->setRedirect($this->materialsBackUrl($orderId), KText::_('Pick a part to add.'), 'error');
			return;
		}

		$lineId = ConfigboxBomHelper::addFrozenLine($orderId, $positionId, $partId, $quantity);

		$this->setRedirect($this->materialsBackUrl($orderId), $lineId ? KText::_('The part was added to the order.') : KText::_('The part or the position does not exist.'), $lineId ? 'message' : 'error');

	}

	/**
	 * @param int $orderId
	 * @return string
	 */
	protected function materialsBackUrl($orderId) {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminorders&task=edit&id='.intval($orderId), false);
	}

}
