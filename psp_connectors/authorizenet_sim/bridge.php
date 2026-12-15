<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCheckoutpspbridge */

if ($this->pspSettings->get('testmode',1)) {
	$gatewayURL = 'https://test.authorize.net/gateway/transact.dll';
}
else {
	$gatewayURL = "https://secure2.authorize.net/gateway/transact.dll";
}

if ($this->orderRecord->currency->code != 'USD') {

	$multiplicator = NULL;
	$currency = ConfigboxCurrencyHelper::getCurrencyByIsoCode('USD');
	if ($currency) {
		$multiplicator = $currency->multiplicator;
	}

	if (!$multiplicator) {
		echo 'USD is not in the currency list!';
		$multiplicator = 1;
	}

	$payableAmount = round($this->orderRecord->basePayableAmount * $multiplicator,2);
}
else {
	$payableAmount = round($this->orderRecord->payableAmount,2);
}

$fp_sequence = rand(1, 1000);
$fp_timestamp = time();

if (function_exists('hash_hmac')) {
	$fingerprint = hash_hmac("md5", $this->pspSettings->get('api_login_id','') . "^" . $fp_sequence . "^" . $fp_timestamp . "^" . round($payableAmount,2) . "^", $this->pspSettings->get('transactionkey',''));
}
else {
	$fingerprint = bin2hex(mhash(MHASH_MD5, $this->pspSettings->get('api_login_id','') . "^" . $fp_sequence . "^" . $fp_timestamp . "^" . round($payableAmount,2) . "^", $this->pspSettings->get('transactionkey','')));
}

$fields['x_login'] = $this->pspSettings->get('api_login_id','');
$fields['x_fp_hash'] = $fingerprint;
$fields['x_fp_sequence'] = $fp_sequence;
$fields['x_fp_timestamp'] = $fp_timestamp;
$fields['x_type'] = 'AUTH_CAPTURE';
$fields['x_amount'] = round($payableAmount,2);
$fields['x_show_form'] = 'PAYMENT_FORM';
$fields['x_customer_ip'] = ConfigboxLocationHelper::getClientIpV4Address();
$fields['x_version'] = '3.1';

$fields['x_relay_response'] = 'true';
$fields['x_relay_always'] = 'true';
$fields['x_relay_url'] = $this->notificationUrl;

$fields['x_receipt_link_url'] = $this->successUrl;
$fields['x_receipt_link_method'] = 'GET';
$fields['x_cancel_url'] = $this->cancelUrl;
$fields['x_footer_html_receipt'] = "<a href='".$this->successUrl."'>Return to ".$this->shopData->shopname."</a>";

$fields['x_invoice_num'] = $this->orderRecord->id;
$fields['x_cust_id'] = $this->orderRecord->user_id;
$fields['x_description'] = KText::sprintf('Order ID %s from %s',$this->orderRecord->id,$this->shopData->shopname);

if ($this->pspSettings->get('testmode',1)) {
	$fields['x_test_request'] = 'TRUE';
}

$fields['x_first_name'] = hsc($this->orderRecord->orderAddress->billing_first_name);
$fields['x_last_name'] = hsc($this->orderRecord->orderAddress->billing_last_name);
$fields['x_company'] = hsc($this->orderRecord->orderAddress->billing_company_name);
$fields['x_address'] = hsc($this->orderRecord->orderAddress->billing_address_line_1 . ' '.$this->orderRecord->orderAddress->billing_address_line_2);
$fields['x_city'] = hsc($this->orderRecord->orderAddress->billing_city);
$fields['x_zip'] = hsc($this->orderRecord->orderAddress->billing_postal_code);
$fields['x_state'] = hsc($this->orderRecord->orderAddress->billing_state_code);
$fields['x_country'] = hsc($this->orderRecord->orderAddress->billing_country_name);
$fields['x_phone'] = hsc($this->orderRecord->orderAddress->billing_phone);
$fields['x_email'] = hsc($this->orderRecord->orderAddress->billing_email);

$fields['x_ship_to_first_name'] = hsc($this->orderRecord->orderAddress->shipping_first_name);
$fields['x_ship_to_last_name'] = hsc($this->orderRecord->orderAddress->shipping_last_name);
$fields['x_ship_to_company'] = hsc($this->orderRecord->orderAddress->shipping_company_name);
$fields['x_ship_to_address'] = hsc($this->orderRecord->orderAddress->shipping_address_line_1 . ' '.$this->orderRecord->orderAddress->shipping_address_line_2);
$fields['x_ship_to_city'] = hsc($this->orderRecord->orderAddress->shipping_city);
$fields['x_ship_to_zip'] = hsc($this->orderRecord->orderAddress->shipping_postal_code);
$fields['x_ship_to_state'] = hsc($this->orderRecord->orderAddress->shipping_state_code);
$fields['x_ship_to_country'] = hsc($this->orderRecord->orderAddress->shipping_country_name);
$fields['x_ship_to_phone'] = hsc($this->orderRecord->orderAddress->shipping_phone);
$fields['x_ship_to_email'] = hsc($this->orderRecord->orderAddress->shipping_email);

?>
<form id="checkoutform" action="<?php echo $gatewayURL;?>" method="post">
	<div>
		<?php foreach ($fields as $key=>$value) { ?>
			<input type="hidden" name="<?php echo $key;?>" value="<?php echo hsc($value);?>">
		<?php } ?>
		<a class="trigger-redirect-to-psp"></a>
	</div>
</form>
