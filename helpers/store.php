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
