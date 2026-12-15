<?php
class ConfigboxUserData extends ConfigboxDbUserData {

	public $order_id;
	public $language_name;
	public $shipping_country_2_code;
	public $shipping_country_3_code;
	public $shipping_country_name;
	public $billing_country_2_code;
	public $billing_country_3_code;
	public $billing_country_name;
	public $shipping_state_code;
	public $shipping_state_fips;
	public $shipping_state_name;
	public $billing_state_code;
	public $billing_state_fips;
	public $billing_state_name;
	public $shipping_county;
	public $billing_county;
	public $shipping_salutation;
	public $billing_salutation;

	// Derived from the salutation at augment time (the gender DB columns are gone since 3.7.0)
	public $shipping_gender;
	public $billing_gender;

}