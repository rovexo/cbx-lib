<?php

namespace Rovexo\CbxCore\Api\Controllers;

use ConfigboxPaymentUrls;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Api\Controllers\AjaxApiController as ConfigboxControllerAjaxapi;
use Rovexo\CbxCore\Api\Views\AjaxApiView as ConfigboxViewAjaxapi;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

use function in_array;
use function json_encode;

#[LegacyName('ConfigboxControllerAjaxapi')]
class AjaxApiController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'ajaxapi';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewAjaxapi
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAjaxapi');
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

	/**
	 * Back office: the two authoring helpers. The rest stays open, deliberately - the state, county
	 * and city lookups hand out public reference data, and getNotificationUrl is fetched server-side,
	 * without any session, by the payment connectors' settings pages (psp_connectors/{worldpay_bg,
	 * authorizenet_sim,postfinance}/settings.php).
	 *
	 * - getAnswerDropdownData: its only caller is the calculation-matrix editor
	 *   (assets/javascript/calcmatrix.js), and it hands any question's answers to whoever asks.
	 * - validateRegex: the user-fields screen's server-side check of a validation expression.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {

		if (in_array($task, array('getAnswerDropdownData', 'validateRegex'), true)) {
			return true;
		}

		return parent::requiresBackOfficeAccess($task);
	}

	function getStateSelectOptions() {
		$this->display();
	}
	
	function getCountySelectOptions() {
		$this->display();
	}
	
	function getCityInput() {
		$this->display();
	}
	
	function validateRegex() {
		$this->display();
	}

	/**
	 * Takes a question_id and returns a JSON encoded array with hsc-encoded dropdown option data
	 */
	function getAnswerDropdownData() {

		$questionId = KRequest::getInt('question_id');

		$model = KenedoModel::getModel('ConfigboxModelCalcMatrices');
		$answers = $model->getAnswerDropdownData($questionId);
		foreach ($answers as &$answer) {
			$answer = hsc($answer);
		}
		echo json_encode($answers);
	}

	function getNotificationUrl() {
		
		$paymentClassName = KRequest::getKeyword('payment_class');
		$url = 'index.php?option=com_configbox&controller=ipn&task=processipn&connector_name='.$paymentClassName;
		$route = KLink::getRoute($url, false);
		$url = ConfigboxPaymentUrls::publicWebhookUrl(KenedoPlatform::p()->getUrlBase() . $route);
		
		echo $url;
		
	}
	

}
