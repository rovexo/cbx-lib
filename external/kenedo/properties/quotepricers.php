<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The accounts chosen to price quotes that wait for prices (manual pricing) - "Who prices requested
 * quotes". Any account of the site: being listed lets it price (ConfigboxQuotePricing::mayPrice()), and
 * puts it into the website group for quote pricing. No column of its own: kept by ConfigboxQuotePricing
 * in the Commerce settings (`quote_pricers`).
 *
 * On a record the value is a list of platform user ids; a write replaces it.
 *
 * @see ConfigboxQuotePricing
 * @see assets/javascript/properties/accountList.js
 */
class KenedoPropertyQuotepricers extends KenedoProperty {

	function getJsInitCallsOnce() {
		return array('configbox/properties/accountList::initOnce');
	}

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/accountlist.css');
	}

	/**
	 * @return array
	 */
	public function getApiValueSchema() {
		return array(
			'type' => 'array',
			'description' => 'Platform user ids of the accounts that price requested quotes - any account of the site; being listed lets the account price quotes and puts it into the website group for quote pricing.',
			'items' => array('type' => 'number'),
		);
	}

	/**
	 * The hidden input the template posts next to the inputs, so that nothing chosen is a choice, not "unchanged".
	 *
	 * @return string
	 */
	public function getRequestMarkerName() {
		return $this->propertyName.'_sent';
	}

	/**
	 * The form posts `<name>[]` and `<name>_sent`. Nothing sent means "not part of this request".
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (KRequest::getVar($this->getRequestMarkerName(), NULL) === NULL) {
			$data->{$this->propertyName} = NULL;
			return;
		}

		$data->{$this->propertyName} = array_values(array_filter(array_map('intval', (array) KRequest::getArray($this->propertyName, array()))));
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	/**
	 * @param object $data
	 * @return bool
	 */
	function store(&$data) {

		$ids = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : NULL;
		unset($data->{$this->propertyName});

		if ($ids === NULL) {
			return true;
		}

		$ids = array_values(array_filter(array_map('intval', (array) $ids)));

		if ($ids !== ConfigboxQuotePricing::getAccountIds()) {
			ConfigboxQuotePricing::setAccountIds($ids);
		}

		return true;
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	public function getWheres($filters) {
		return array();
	}

	public function appendDataForGetRecord(&$data) {
		$data->{$this->propertyName} = ConfigboxQuotePricing::getAccountIds();
	}

	public function appendDataForPostCaching(&$data) {
		$this->appendDataForGetRecord($data);
	}

	/**
	 * @return string
	 */
	public function getStorageKind() {
		return 'derived';
	}

}
