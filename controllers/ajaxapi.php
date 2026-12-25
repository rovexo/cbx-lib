<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerAjaxapi extends KenedoController {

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
	 * - validateRegex: the user-fields screen's server-side check of a validation expression. That
	 *   caller is gone; the task still ran whatever expression an anonymous caller sent.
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
