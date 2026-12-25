<?php
class ConfigboxStoreHelper {

	/**
	 * @var ConfigboxShopData[] The store records this web request has read, keyed by store id and
	 *      language. @see getStoreRecord()
	 */
	protected static $memoStoreRecords = array();

	/**
	 * The store's record (address, company country, legal texts).
	 *
	 * Memoized for the web request: the price path asks for it twice per tax rate it looks up
	 * (ConfigboxTaxTreatment), which on a configurator page was about 50 identical queries, close to half
	 * of all the queries a page switch issued. Each caller gets its own copy, so one changing a value
	 * cannot change it for the next. Not memoized on the command line - a long-running process would
	 * keep a store record an administrator changed meanwhile (see KenedoModel::forgetRecords()).
	 *
	 * @param int|NULL $storeId
	 * @return ConfigboxShopData $storeData
	 * @see ConfigboxModelShopData::getRecord
	 * @see forgetStoreRecords() - after writing the store's record
	 * @throws Exception
	 *
	 */
	static function getStoreRecord($storeId = NULL) {

		if (!$storeId) {
			$storeId = self::getStoreId();
		}

		if (PHP_SAPI === 'cli') {
			return KenedoModel::getModel('ConfigboxModelShopData')->getRecord($storeId);
		}

		$key = intval($storeId).'|'.KText::getLanguageTag();

		if (!array_key_exists($key, self::$memoStoreRecords)) {
			$shopModel = KenedoModel::getModel('ConfigboxModelShopData');
			self::$memoStoreRecords[$key] = $shopModel->getRecord($storeId);
		}

		$shopData = self::$memoStoreRecords[$key];

		return is_object($shopData) ? clone $shopData : $shopData;
	}

	/**
	 * The name the store sells under on invoices, order e-mails, documents and e-invoices: the company's legal name
	 * (Store information, Company name), else the shop name.
	 *
	 * @param ConfigboxShopData|object|null $store The record (default: this store's)
	 * @return string
	 */
	static function getLegalName($store = null) {
		if ($store === null) {
			$store = self::getStoreRecord();
		}
		if (!$store) {
			return '';
		}
		$company = isset($store->shopcompanyname) ? trim((string) $store->shopcompanyname) : '';
		return ($company !== '') ? $company : trim((string) $store->shopname);
	}

	/**
	 * Where the store's own copies of new orders, quote requests and withdrawals go: Store information's "Send the
	 * copies to", else its sales e-mail address.
	 *
	 * @param ConfigboxShopData|object|null $store The record (default: this store's)
	 * @return string '' when the store has neither
	 */
	static function getCopiesEmail($store = null) {
		if ($store === null) {
			$store = self::getStoreRecord();
		}
		if (!$store) {
			return '';
		}
		$copies = isset($store->shopemailcopies) ? trim((string) $store->shopemailcopies) : '';
		return ($copies !== '') ? $copies : trim((string) $store->shopemailsales);
	}

	/**
	 * Makes the next getStoreRecord() read the store's record again. Call it after writing it.
	 */
	static function forgetStoreRecords() {
		self::$memoStoreRecords = array();
		$shopModel = KenedoModel::getModel('ConfigboxModelShopData');
		$shopModel->forgetRecords();
	}

	static function getStoreId() {

		if (function_exists('getStoreId')) {
			$storeId = getStoreId();
		}
		else {
			$storeId = 1;
		}

		return $storeId;

	}
}
