<?php
class ConfigboxControllerRfqthankyou extends KenedoController {

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewRfqthankyou
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewRfqthankyou');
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

		// Opened by its old address (?view=rfqthankyou&order_id=9): on to its readable one
		$address = ConfigboxStepAddresses::getReadableAddress('rfqthankyou');
		if ($address !== '') {
			$this->setRedirect($address);
			$this->redirect();
			return;
		}

		parent::display();
	}

	/**
	 * .../cart/quote-requested/9 (ConfigboxStepAddresses)
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	public function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

}