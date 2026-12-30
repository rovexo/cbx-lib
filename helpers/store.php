<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\StoreIdentity;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * ConfigboxStoreHelper - the name from before the namespaces: the store's own record (Store information). Every
 * method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Store:
 *   StoreRecords   the record, remembered for the web request (get(), forget(), getStoreId())
 *   StoreIdentity  the name the store sells under and where its own copies go (getLegalName(), getCopiesEmail())
 *
 * What callers always passed (an id as text, 0 or '' for "this store", FALSE for a record that is not there) is
 * cast here.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxStoreHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * The store's record (address, company country, legal texts). Each caller gets its own copy.
	 *
	 * @param int|NULL $storeId
	 * @return ConfigboxShopData|null $storeData
	 * @see StoreRecords::get()
	 * @see forgetStoreRecords() - after writing the store's record
	 * @throws Exception
	 */
	static function getStoreRecord($storeId = NULL) {
		// Anything empty is this store; what is no number is store 0, which has no record
		return Cbx::get(StoreRecords::class)->get($storeId ? (int) $storeId : null);
	}

	/**
	 * The name the store sells under on invoices, order e-mails, documents and e-invoices: the company's legal name
	 * (Store information, Company name), else the shop name.
	 *
	 * @param ConfigboxShopData|object|null $store The record (default: this store's)
	 * @return string
	 * @see StoreIdentity::getLegalName()
	 */
	static function getLegalName($store = null) {
		// What is neither a record nor NULL (FALSE from a caller whose store has none) names nothing
		if ($store !== null && !is_object($store)) {
			return '';
		}
		return Cbx::get(StoreIdentity::class)->getLegalName($store);
	}

	/**
	 * Where the store's own copies of new orders, quote requests and withdrawals go: Store information's "Send the
	 * copies to", else its sales e-mail address.
	 *
	 * @param ConfigboxShopData|object|null $store The record (default: this store's)
	 * @return string '' when the store has neither
	 * @see StoreIdentity::getCopiesEmail()
	 */
	static function getCopiesEmail($store = null) {
		if ($store !== null && !is_object($store)) {
			return '';
		}
		return Cbx::get(StoreIdentity::class)->getCopiesEmail($store);
	}

	/**
	 * Makes the next getStoreRecord() read the store's record again. Call it after writing it.
	 *
	 * @see StoreRecords::forget()
	 */
	static function forgetStoreRecords() {
		Cbx::get(StoreRecords::class)->forget();
	}

	/**
	 * @return int The store of the request
	 * @see StoreRecords::getStoreId()
	 */
	static function getStoreId() {
		return Cbx::get(StoreRecords::class)->getStoreId();
	}
}
