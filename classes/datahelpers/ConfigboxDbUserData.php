<?php
class ConfigboxDbUserData {

	public $id = 0;
	public $platform_user_id = 0;
	public $language_tag = '';
	/** @var string|null IANA time zone the customer chose; empty = decided by address, browser, store default */
	public $timezone = null;
	public $group_id = '1';

	public $shipping_company_name = '';
	public $shipping_first_name = '';
	public $shipping_last_name = '';
	public $shipping_address_line_1 = '';
	public $shipping_address_line_2 = '';
	public $shipping_postal_code = '';
	public $shipping_city = '';
	public $shipping_email = '';
	public $shipping_phone = '';

	public $shipping_salutation_id = 0;
	public $shipping_country_id = 0;
	public $shipping_state_id = 0;
	public $shipping_county_id = 0;
	public $shipping_city_id = 0;

	public $billing_company_name = '';
	public $billing_first_name = '';
	public $billing_last_name = '';
	public $billing_address_line_1 = '';
	public $billing_address_line_2 = '';
	public $billing_postal_code = '';
	public $billing_city = '';
	public $billing_email = '';
	public $billing_phone = '';

	public $billing_salutation_id = 0;
	public $billing_country_id = 0;
	public $billing_state_id = 0;
	public $billing_county_id = 0;
	public $billing_city_id = 0;


	public $shipping_same_as_billing = '1';
	public $created = '';
	public $password = '';
	public $vat_number = '';
	public $newsletter = '0';
	public $is_temporary = '1';

	public $custom_1 = '';
	public $custom_2 = '';
	public $custom_3 = '';
	public $custom_4 = '';

}