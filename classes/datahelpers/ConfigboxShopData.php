<?php
class ConfigboxShopData {
	var $id = 1;
	var $shopname = '';
	/** @var string The company's legal name, '' when the store did not give one (ConfigboxStoreHelper::getLegalName()) */
	var $shopcompanyname = '';
	var $shopwebsite = '';
	var $shoplogo = '';
	var $shopaddress1 = '';
	var $shopaddress2 = '';
	var $shopzipcode = '';
	var $shopcity = '';
	var $country_id = 1;
	var $state_id = 1;
	/**
	 * @var string
	 * @deprecated Load country name with ConfigboxCountryHelper::getCountryName() using country_id as parameter.
	 */
	var $shopcountry = '';
	var $shopphonesales = '';
	var $shopphonesupport = '';
	var $shopemailsales = '';
	/** @var string Where the store's copies of new orders go, '' for shopemailsales */
	var $shopemailcopies = '';
	var $shopemailsupport = '';
	var $shopfax = '';
	var $shopbankname = '';
	var $shopbankaccountholder = '';
	var $shopbankaccount = '';
	var $shopbankcode = '';
	var $shopbic = '';
	var $shopiban = '';
	var $shopuid = '';
	/** @var string The registration number for a tax outside the EU VAT (GST/HST ...), '' when the store has none */
	var $shoptaxregno = '';
	var $shopcomreg = '';
	var $shopowner = '';
	var $shoplegalvenue = '';
	var $shopdesc = '';
	var $shoplogo_href = '';
	var $shoplogo_path = '';
	var $tac = '';
	var $refundpolicy = '';
	var $privacypolicy = '';
	var $withdrawalform = '';
	var $deliveryinfo = '';
	var $accessibilitystatement = '';
	var $imprint = '';
}