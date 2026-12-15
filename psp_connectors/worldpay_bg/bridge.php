<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCheckoutpspbridge */

if ($this->pspSettings->get('testmode',0) == 1) {
	$formUrl = 'https://secure-test.worldpay.com/wcc/purchase';
}
else {
	$formUrl = "https://secure.worldpay.com/wcc/purchase";
}
?>

<form id="checkoutform" action="<?php echo $formUrl;?>" method="post">
<div>

<?php if ($this->pspSettings->get('testmode',0) == 1) { ?>
<input type="hidden" name="testMode" value="100">
<?php } ?>

<input type="hidden" name="instId" value="<?php echo hsc($this->pspSettings->get('installation_id',0));?>">
<input type="hidden" name="cartId" value="<?php echo intval($this->orderRecord->id).'-'.rand(0,1000);?>">
<input type="hidden" name="amount" value="<?php echo round($this->orderRecord->payableAmount,2); ?>">
<input type="hidden" name="currency" value="<?php echo $this->orderRecord->currency->code; ?>">
<input type="hidden" name="desc" value="<?php echo KText::sprintf('Order ID %s from %s',$this->orderRecord->id,$this->shopData->shopname);?>">
<input type="hidden" name="name" value="<?php echo hsc($this->orderRecord->orderAddress->billing_first_name);?> <?php echo hsc($this->orderRecord->orderAddress->billing_last_name);?>">
<input type="hidden" name="address1" value="<?php echo hsc($this->orderRecord->orderAddress->billing_address_line_1);?>">
<input type="hidden" name="address2" value="<?php echo hsc($this->orderRecord->orderAddress->billing_address_line_2);?>">
<input type="hidden" name="address3" value="">
<input type="hidden" name="town" value="<?php echo hsc($this->orderRecord->orderAddress->billing_city);?>">
<input type="hidden" name="region" value="">
<input type="hidden" name="postcode" value="<?php echo hsc($this->orderRecord->orderAddress->billing_postal_code);?>">
<input type="hidden" name="country" value="<?php echo hsc($this->orderRecord->orderAddress->billing_country_2_code);?>">
<input type="hidden" name="tel" value="<?php echo hsc($this->orderRecord->orderAddress->billing_phone);?>">
<input type="hidden" name="email" value="<?php echo hsc($this->orderRecord->orderAddress->billing_email);?>">

<input type="hidden" name="authMode" value="A">

<input type=submit value="Buy This" class="trigger-redirect-to-psp">

</div>
</form> 
