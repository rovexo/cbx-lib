<?php

namespace Rovexo\CbxCore\Payment\Controllers;

use ConfigboxPspHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Payment\Controllers\PaymentResultController as ConfigboxControllerPaymentresult;
use Rovexo\CbxCore\Payment\Views\PaymentResultView as ConfigboxViewPaymentresult;

use function file_exists;
use function in_array;

#[LegacyName('ConfigboxControllerPaymentresult')]
class PaymentResultController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'paymentresult';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * save_payment_info is a payment provider's server calling back; the connector's own file checks
	 * the call (the provider's signature or shared secret). Not guarded here.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'save_payment_info' => KenedoController::GUARD_NONE,
		);
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewPaymentresult
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewPaymentresult');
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

	function save_payment_info() {
		$connectorName = KRequest::getString('connector_name');
		
		if (!$connectorName) {
			$connectorName = KRequest::getString('system');
		}
		
		if ($connectorName) {
			$folder = ConfigboxPspHelper::getPspConnectorFolder($connectorName);
			$file = $folder.'/save_payment_info.php';
			
			if (file_exists($file)) {
				include($file);
			}
		}
		
	}
	
	function display() {

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

		if (!$orderModel->getId()) {
			echo '<p>'.KText::_('Nothing to checkout').'</p>';
			return;
		}

		parent::display();
	}

	/**
	 * The funnel URLs of the post-payment journey (payments docs §15): the outcome word and the
	 * order id become path segments — /thank-you/1234.html is a funnel goal a dev can define
	 * without query-string gymnastics. Anchored to the checkout menu item when the site has one.
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	function getUrlSegments(&$queryParameters) {

		$outcome = isset($queryParameters['outcome']) ? (string) $queryParameters['outcome'] : '';

		if (in_array($outcome, array('thank-you', 'payment-pending', 'payment-failed'), true) == false) {
			return array();
		}

		$segments = array($outcome);
		if (!empty($queryParameters['order_id'])) {
			$segments[] = (int) $queryParameters['order_id'];
		}

		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();
		$itemId = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=checkout', $langTag);
		if (!$itemId) {
			$itemId = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=cart', $langTag);
		}
		if ($itemId) {
			$queryParameters['Itemid'] = $itemId;
		}

		unset($queryParameters['view'], $queryParameters['outcome'], $queryParameters['order_id']);

		return $segments;

	}

}
