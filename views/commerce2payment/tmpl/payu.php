<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * PayU's Secure Form: configbox/payments/payusecureform mounts PayU's inputs into [data-payu-field] (number, date, cvv), each
 * in a frame of PayU's, so the card never reaches the shop. The frame of the bank's check (3-D Secure) opens in the section
 * .commerce2-bank-check below the form. A store's script changes the fields' options with the event cbx:payu-options.
 */
$fields = array(
	'number' => array(KText::_('COMMERCE2_PAYMENT_CARD_NUMBER'), false),
	'date'   => array(KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY'), true),
	'cvv'    => array(KText::_('COMMERCE2_PAYMENT_CARD_CVC'), true),
);
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-payu-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_PAYU_TESTHINT', 'Test mode: no money moves. Use the test card 4444 3333 2222 1111 with the date 12/29 and the code 123; 5000 1050 1812 6595 is declined.');?></p>
<?php } ?>

<div class="cb-card-fields commerce2-payu-card" data-payu-form="1" data-error="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_PAYU_ERROR_CARD', 'Please check the card details.'));?>">
	<?php foreach ($fields as $name => $field) { ?>
		<div class="cb-card-field<?php echo $field[1] ? ' cb-card-field-half' : '';?>">
			<div class="cb-hosted-field" data-payu-field="<?php echo hsc($name);?>">
				<span class="cb-label"><?php echo hsc($field[0]);?></span>
				<div class="cb-hosted-field-input commerce2-payu-input" id="payu-<?php echo hsc($name);?>"></div>
			</div>
		</div>
	<?php } ?>
	<p class="cb-error-text commerce2-payu-field-error" role="alert"></p>
</div>
