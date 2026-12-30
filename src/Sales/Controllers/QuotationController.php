<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use ConfigboxBuyingOptions;
use ConfigboxCommerce2Settings;
use ConfigboxConfiguratorApiHelper;
use ConfigboxDraftVisibility;
use ConfigboxPermissionHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\FileResponse;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\QuotationController as ConfigboxControllerQuotation;

use function filesize;
use function intval;
use function is_file;
use function readfile;

#[LegacyName('ConfigboxControllerQuotation')]
class QuotationController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quotation';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultView() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		
		// Get user and group info
		$userId = ConfigboxUserHelper::getUserId();

		// Check if the user can actually request quotations
		if (ConfigboxPermissionHelper::canRequestQuotation($userId) == false) {
			KLog::log('Customer ID "'.$userId.'" tried to request a quotation, although his group permissions do not allow it.','permissions',KText::_('You cannot request quotations.'));
			return false;
		}

		// The classic quotation prints the calculated prices - not for a customer whose prices come with a quote.
		if (ConfigboxConfiguratorApiHelper::mayOrderWithoutQuote() == false) {
			KLog::log('Customer ID "'.$userId.'" asked for a classic quotation, but their prices are on request.','permissions',KText::_('PRICES_ON_REQUEST_ORDER_REFUSED', 'Your prices come with a quote, so this cart cannot be ordered directly. Request a quote – once the store has released its prices, you can accept it.'));
			return false;
		}
		
		// No new classic quotation where the cart asks for a Commerce quote instead (ConfigboxPermissionHelper::
		// isPermittedAction()). One that was requested before stays available.
		if ((KRequest::getInt('from_cart') || KRequest::getInt('from_configurator')) && ConfigboxCommerce2Settings::showsClassicCartButtons() == false) {
			KLog::log('Customer ID "'.$userId.'" asked for a classic quotation, but the store takes quote requests in the new checkout.','permissions',KText::_('You cannot request quotations.'));
			return false;
		}

		// When the quote is requested via cart
		if (KRequest::getInt('from_cart')) {

			// Get the models
			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

			// Get the cart ID from request
			$cartId = KRequest::getInt('cart_id');
			
			// Check if the cart actually belongs to the user
			$cartBelongs = $cartModel->cartBelongsToUser($cartId);
			if (!$cartBelongs) {
				KLog::log('Customer ID "'.$userId.'" tried to request another customer\'s (customer with ID "'.ConfigboxUserHelper::getUserId().'") quotation.','permissions',KText::_('Quotation not found.'));
				return false;
			}

			if (ConfigboxPermissionHelper::isPermittedAction('requestQuote', $cartModel->getCartData($cartId)) == false) {
				KLog::log('Customer ID "'.$userId.'" asked for a classic quotation of cart ID "'.$cartId.'", which is not permitted.','permissions',KText::_('You cannot request quotations.'));
				return false;
			}

			// Get the Cart details
			$cartDetails = $cartModel->getCartDetails($cartId);

			// Create the order record
			$checkoutRecordId = $orderModel->createOrderRecord($cartDetails, ConfigboxBuyingOptions::needsStorePrice($cartDetails) ? 14 : 11);
			
		}
		// When the quote is requested via configurator page
		elseif (KRequest::getInt('from_configurator')) {
			
			// Get params
			$cartId = KRequest::getInt('cart_id');
			$cartPositionId = KRequest::getInt('cart_position_id');
			
			// Get models
			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
			
			// Check if the cart actually belongs to the user
			$cartBelongs = $cartModel->cartBelongsToUser($cartId);
			if (!$cartBelongs) {
				$platformUserId = KenedoPlatform::p()->getUserId();
				KLog::log('Platform user ID "'.$platformUserId.'" tried to request another customer\'s (customer with ID "'.ConfigboxUserHelper::getUserId().'") quotation.','permissions',KText::_('Quotation not found.'));
				return false;
			}

			if (ConfigboxPermissionHelper::isPermittedAction('requestQuote', $cartModel->getCartData($cartId)) == false) {
				KLog::log('Customer ID "'.$userId.'" asked for a classic quotation of cart ID "'.$cartId.'", which is not permitted.','permissions',KText::_('You cannot request quotations.'));
				return false;
			}
			
			// Set the position to finished (so that it gets included in order record creation)
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `prod_id` FROM `#__cbx_cart_positions` WHERE `id` = ".intval($cartPositionId));

			try {
				ConfigboxDraftVisibility::assertReleased((int) $db->loadResult());
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
				return false;
			}

			$query = "UPDATE `#__cbx_cart_positions` SET `finished` = '1' WHERE `id` = ".intval($cartPositionId)." AND `cart_id` = ".intval($cartId);
			$db->setQuery($query);
			$db->query();
			
			// Reset the position and cart cache
			$cartModel->forgetMemoizedData();
			$positionModel->resetPositionDataCache();
			
			// Get the cart details to create the order record
			$cartDetails = $cartModel->getCartDetails($cartId);
			
			// Create the order record
			$checkoutRecordId = $orderModel->createOrderRecord($cartDetails, ConfigboxBuyingOptions::needsStorePrice($cartDetails) ? 14 : 11);
			
			// Change the finished flag back, to keep things normal on the configurator page
			$query = "UPDATE `#__cbx_cart_positions` SET `finished` = '0' WHERE `id` = ".intval($cartPositionId)." AND `cart_id` = ".intval($cartId);
			$db->setQuery($query);
			$db->query();
			
			// Reset the position and cart cache
			$cartModel->forgetMemoizedData();
			$positionModel->resetPositionDataCache();
			
			// Set IDs of both cart and position model (in case they got changed somewhere during order creation)
			$positionModel->setId($cartPositionId);
			
		}
		// When it is requested from within the order management - or, far more often, through the
		// download link on the quotation-request thank-you page, which carries the order id
		else {
			$checkoutRecordId = KRequest::getInt('order_id');

			// The order id is a small integer taken from the request, and everything below acts on
			// it: it writes the quotation file, hands it out as a download and sets the order's status,
			// which emails the order's customer. The two branches above check that the cart is the
			// caller's; this one checked nothing, so anybody allowed to request quotations could
			// fetch any order's quotation and re-send its status mail. The customer's own order, or
			// someone who may see orders (the permission the order management itself requires).
			// orderBelongsToUser() compares loosely, so an unknown order would "belong" to a visitor
			// without a user id (NULL == 0) - a missing id on either side is ruled out first.
			$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
			$isOwnOrder = ($checkoutRecordId && $userId && $orderModel->orderBelongsToUser($checkoutRecordId));

			if ($isOwnOrder == false && ConfigboxPermissionHelper::canSeeOrders() !== true) {
				KLog::log('Customer ID "'.$userId.'" requested the quotation of order ID "'.$checkoutRecordId.'", which is not theirs.', 'permissions');
				throw new KenedoNotFoundException(KText::_('Quotation not found.'), 404);
			}
		}
		
		// Set the quote comment here, because it is such a clean way to do it
		if (KSession::get('quote_comment')) {
			$db = KenedoPlatform::getDb();
			$query = "UPDATE `#__cbx_classic_order_records` SET `comment` = '".$db->getEscaped(KSession::get('quote_comment'))."' WHERE `id` = ".(int)$checkoutRecordId;
			$db->setQuery($query);
			$db->query();
			KSession::delete('quote_comment');
		}
		
		// The store names the price first (ConfigboxBuyingOptions::needsStorePrice()): the request waits for it as
		// "Quotation requested", and there is no quotation to hand out. The store's own staff can make it.
		$orderRecord = KenedoModel::getModel('ConfigboxModelOrderrecord')->getOrderRecord($checkoutRecordId);

		if (!$orderRecord) {
			throw new KenedoNotFoundException(KText::_('Quotation not found.'), 404);
		}

		if (ConfigboxPermissionHelper::canSeeOrders() !== true && ConfigboxBuyingOptions::needsStorePrice($orderRecord)) {
			// Asked for by the address of a saved cart as well - from here on the store knows about it
			if ($orderRecord->status != 14 || KRequest::getInt('from_cart') || KRequest::getInt('from_configurator')) {
				KenedoObserver::triggerEvent('onConfigBoxSetStatus', array($checkoutRecordId, 14));
			}
			$this->confirmRequest();
			return true;
		}

		// Alright, finally do what the controller is actually supposed to do (more or less at least)
		
		// Try to get the existing quote
		$quotationModel = KenedoModel::getModel('ConfigboxModelQuotation');
		$quotation = $quotationModel->getQuotation($checkoutRecordId);
		
		// Create the quotation if not already there
		if (!$quotation) {
			$quotation = $quotationModel->createQuotation($checkoutRecordId);
		}
		
		// If that did not work out, flee in panic
		if (!$quotation) {
			KLog::log('Could not create quotation for order ID "'.$checkoutRecordId.'".', 'error', KText::_('Could not create quotation.'));
			return false;
		}
		
		// Prepare the quotation path
		$quotationPath = $quotationModel->getQuotationsDir().'/'.$quotation->file;
		
		// If somehow the file is gone, flee in panic
		if(is_file($quotationPath) == false) {
			KLog::log('Quotation file for order id "'.$checkoutRecordId.'" was not found, it should be stored in "'.$quotationPath.'".', 'error', KText::_('Could not create quotation.'));
			return false;
		}

		$groupId = ConfigboxUserHelper::getGroupId();
		$group = ConfigboxUserHelper::getGroupData($groupId);

		// Send the quote though download
		if ($group->quotation_download == true) {

			// The PDF is the whole response. The host sends it alone and drops what is in the output buffers by then: a
			// notice, a deprecation warning from the PDF library would flush AHEAD of the PDF bytes and corrupt the
			// download (seen live: PDF viewers refused the file).
			$send = function () use ($quotationPath, $checkoutRecordId) {

				// Spit out the file contents
				readfile($quotationPath);

				// Trigger the status change event to send the email as well - after the file, which waits for no mail
				KenedoObserver::triggerEvent('onConfigBoxSetStatus', array($checkoutRecordId, 11));

			};

			return $this->getResponses()->stream($send, KText::_('quotationfile').'.pdf', 'application/pdf', FileResponse::INLINE)
				->setHeader('Cache-Control', 'private')
				->setHeader('Content-Length', (string) filesize($quotationPath));

		}
		// Send the quote by email
		elseif( $group->quotation_email) {
			
			// Set the order record status, triggers an email with the quotation attached
			KenedoObserver::triggerEvent('onConfigBoxSetStatus', array($checkoutRecordId, 11));
			
			// Send feedback
			KenedoPlatform::p()->sendSystemMessage( KText::_('Thank you for your quotation request. We sent you an email with your quotation attached.'), 'message');
			
			// Redirect to the right place
			if (KRequest::getInt('from_cart')) {
				$link = KLink::getRoute('index.php?option=com_configbox&view=cart',false);
			}
			else {
				$link = KLink::getRoute('index.php?option=com_configbox&view=cart&task=editCartPosition&cart_position_id='.KRequest::getInt('cart_position_id'),false);
			}
			$this->setRedirect( $link );
			$this->redirect();
			
		}
		// Don't do anything, just set the status (shop managers get a notification with the pdf and deal with the RFQ manually)
		else {
			
			// Set the order record status, triggers an email with the quotation attached (goes to the shop manager only, if configured as instructed)
			KenedoObserver::triggerEvent('onConfigBoxSetStatus', array($checkoutRecordId, 14));
			
			$this->confirmRequest();
			
		}

		return true;

	}

	/**
	 * Says that the store gets back with the quotation, and leads back to where it was asked for.
	 */
	protected function confirmRequest() {

		KenedoPlatform::p()->sendSystemMessage( KText::_('Thank you for your quotation request. We will process your request and get back to you.'), 'message');

		if (KRequest::getInt('from_configurator')) {
			$link = KLink::getRoute('index.php?option=com_configbox&view=cart&task=editCartPosition&cart_position_id='.KRequest::getInt('cart_position_id'),false);
		}
		elseif (KRequest::getInt('from_cart')) {
			$link = KLink::getRoute('index.php?option=com_configbox&view=cart',false);
		}
		else {
			$link = KLink::getRoute('index.php?option=com_configbox&view=userorder&order_id='.KRequest::getInt('order_id'),false);
		}

		$this->setRedirect($link);
		$this->redirect();

	}
	
}
