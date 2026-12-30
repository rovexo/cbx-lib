<?php

namespace Rovexo\CbxCore\Payment\Controllers;

use ConfigboxPaymentSecrets;
use ConfigboxPspHelper;
use ConfigboxStoreHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Paymill;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Controllers\PaymentsController as ConfigboxControllerPayments;
use stdClass;
use Stripe;
use Stripe_Charge;

use function intval;
use function json_encode;
use function number_format;
use function strtolower;
use function var_export;

#[LegacyName('ConfigboxControllerPayments')]
class PaymentsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'payments';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * The legacy card capture is posted by the payment provider's form on the shop's own checkout page,
	 * with a one-time card token of the provider: a POST not from another site (GUARD_API).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'capturePayment'        => KenedoController::GUARD_API,
			'capturePaymentStripe'  => KenedoController::GUARD_API,
			'capturePaymentPaymill' => KenedoController::GUARD_API,
		);
	}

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

	function capturePayment() {
		
		$connectorName = KRequest::getString('connector_name','');
		
		switch ($connectorName) {
			case 'paymill_api':
				$this->capturePaymentPaymill();
				break;
				
			case 'stripe':
				$this->capturePaymentStripe();
				break;
		}
		
	}
	
	function capturePaymentStripe() {
	
		// Get order
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		$orderRecord = $orderModel->getOrderRecord( $orderId );
	
		$shopdata = ConfigboxStoreHelper::getStoreRecord($orderRecord->store_id);
	
		// The order's frozen settings with the live method's keys (never stored on the order).
		$pspSettings = ConfigboxPaymentSecrets::getSettingsForOrder($orderRecord);

		$testMode = $pspSettings->get('testmode',0);
	
		if ($testMode) {
			$privateKey = $pspSettings->get('private_api_key_test','');
		}
		else {
			$privateKey = $pspSettings->get('private_api_key_production','');
		}

		$pspFolder = ConfigboxPspHelper::getPspConnectorFolder('stripe');
		include_once($pspFolder.'/lib/Stripe.php');
		
		Stripe::setApiKey($privateKey);
		
		$token = KRequest::getString('token');
		
		try {
			$charge = Stripe_Charge::create(array(
					"amount" => number_format($orderRecord->payableAmount,2, '.', '') * 100, // amount in cents, again
					"currency" => strtolower($orderRecord->currency->code),
					"card" => $token,
					"description" => KText::sprintf('Order ID %s from %s', $orderRecord->id, $shopdata->shopname))
			);

			/** @noinspection PhpUndefinedFieldInspection */
			if ($charge->captured == true) {
				
				$db = KenedoPlatform::getDb();
				/** @noinspection PhpUndefinedFieldInspection */
				$query = "UPDATE `#__cbx_classic_order_records` SET `transaction_id` = '".$db->getEscaped($charge->balance_transaction)."' WHERE `id` = ".intval($orderRecord->id);
				$db->setQuery($query);
				$db->query();
				
				// Set Status
				$status = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('paid'), true);
				$orderModel->setStatus($status, $orderRecord->id);
				
				$response = new stdClass();
				$response->success = true;
				$response->errors = array();
					
				echo json_encode($response);
				return;
			}
			else {
				/** @noinspection PhpUndefinedFieldInspection */
				$message = 'The charge could not be captured. Error code/message as following: ' .$charge->failure_code. ' - '.$charge->failure_message;
				KLog::log($message,'payment');
				
				$response = new stdClass();
				$response->success = false;
				$response->errors = array( $message );
				
				echo json_encode($response);
				return;
			}
			
			
		} catch(Exception $e) {
			
			KLog::log("Error in transaction response:\n"."Message:".$e->getMessage()."\n",'payment');
			$response = new stdClass();
			$response->success = false;
			$response->errors = array($e->getMessage());
			
			echo json_encode($response);
			
		}
		
		
	}
	
	function capturePaymentPaymill() {
		
		// Get order
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		$orderRecord = $orderModel->getOrderRecord( $orderId );
		
		$shopdata = ConfigboxStoreHelper::getStoreRecord($orderRecord->store_id);
		
		// The order's frozen settings with the live method's keys (never stored on the order).
		$pspSettings = ConfigboxPaymentSecrets::getSettingsForOrder($orderRecord);

		$testMode = $pspSettings->get('testmode',0);
		
		if ($testMode) {
			$privateKey = $pspSettings->get('private_api_key_test','');
		}
		else {
			$privateKey = $pspSettings->get('private_api_key_production','');
		}
		
		$token = KRequest::getString('token');

		$pspFolder = ConfigboxPspHelper::getPspConnectorFolder('paymill_api');
		require_once($pspFolder.'/api/Request.php');
		require_once($pspFolder.'/api/Models/Internal/AbstractAddress.php');
		require_once($pspFolder.'/api/Models/Internal/BillingAddress.php');
		require_once($pspFolder.'/api/Models/Internal/ShippingAddress.php');
		require_once($pspFolder.'/api/Models/Internal/Item.php');
		require_once($pspFolder.'/api/Models/Request/Base.php');
		require_once($pspFolder.'/api/Models/Response/Base.php');
		require_once($pspFolder.'/api/API/CommunicationAbstract.php');
		require_once($pspFolder.'/api/API/Curl.php');
		$files = KenedoFileHelper::getFiles($pspFolder.'/api','.php',true,true);
		
		foreach ($files as $file) {
			require_once($file);
		}
		
		
		$service = new Paymill\Request($privateKey);
		$client = new Paymill\Models\Request\Client();
		$payment = new Paymill\Models\Request\Payment();
		$transaction = new \Paymill\Models\Request\Transaction();
		
		try{
			$client->setEmail($orderRecord->orderAddress->billing_email);
			$client->setDescription($orderRecord->orderAddress->billing_first_name.' '.$orderRecord->orderAddress->billing_last_name);
			$clientResponse = $service->create($client);
		
			$payment->setToken($token);
			$payment->setClient($clientResponse->getId());
			$paymentResponse = $service->create($payment);
		
			$transaction->setPayment($paymentResponse->getId());
			$transaction->setAmount(number_format($orderRecord->payableAmount,2, '.', '') * 100);
			$transaction->setCurrency($orderRecord->currency->code);
			$transaction->setDescription(KText::sprintf('Order ID %s from %s', $orderRecord->id, $shopdata->shopname));
			$transactionResponse = $service->create($transaction);
			
			KLog::log("Transaction response was as following:\n".var_export($transactionResponse,true),'payment');

			/** @noinspection PhpUndefinedMethodInspection */
			if ($transactionResponse->getStatus() == 'closed') {
				
				// Set Status
				$status = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('paid'), true);
				$orderModel->setStatus($status,$orderId);
				
				$response = new stdClass();
				$response->success = true;
				$response->errors = array();
					
				echo json_encode($response);
			}
			else {
				$response = new stdClass();
				$response->success = false;
				$response->errors = array(KText::_('The payment was not successful.'));
					
				echo json_encode($response);
			}
			
		} 
		catch (\Paymill\Services\PaymillException $e){
			KLog::log("Error in transaction response:\n"."Code:".$e->getResponseCode()."\n"."Message:".$e->getErrorMessage()."\n",'payment');
			$response = new stdClass();
			$response->success = false;
			$response->errors = array($e->getErrorMessage());
				
			echo json_encode($response);
		}
		
		
	}
	
}