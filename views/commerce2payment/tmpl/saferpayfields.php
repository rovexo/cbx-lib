<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Saferpay Fields on the payment page: configbox/payments/saferpayfields has Saferpay put its inputs in place of the
 * elements #fields-card-number, #fields-expiration and #fields-cvc (keep those ids; Saferpay asks for them), each in a frame
 * of Saferpay's, so the card never reaches the shop. The frame of the bank's check (3-D Secure) opens in the section
 * .commerce2-bank-check below the form. A store's script changes the fields' options with the event cbx:saferpay-options,
 * bubbling from [data-saferpay-form]. data-errors holds the lines for a field Saferpay finds wrong.
 */
$fields = array(
	'card-number' => array('cardnumber', KText::_('COMMERCE2_PAYMENT_CARD_NUMBER'), false),
	'expiration'  => array('expiration', KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY'), true),
	'cvc'         => array('cvc', KText::_('COMMERCE2_PAYMENT_CARD_CVC'), true),
);
$errors = array(
	'cardnumber' => KText::_('COMMERCE2_PAYMENT_CARD_NUMBER_INVALID'),
	'expiration' => KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_INVALID', 'Enter month and year, for example 08/29.'),
	'expired'    => KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY_PAST', 'This date has passed.'),
	'cvc'        => KText::_('COMMERCE2_PAYMENT_CARD_CVC_INVALID', 'Enter the 3 or 4 digits of the security code.'),
	'unsupported' => KText::_('COMMERCE2_PAYMENT_CARD_UNSUPPORTED', 'This kind of card is not taken here. Please use another card.'),
	'other'      => KText::_('COMMERCE2_PAYMENT_SAFERPAY_ERROR_CARD', 'Please check the card details.'),
);
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-saferpay-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_SAFERPAY_TESTHINT', 'Test mode: no money moves. Use the test card 9010 0031 5000 0001 with any later date and any code; 9010 0049 5000 0001 asks for the bank\'s check, 9010 4031 5315 0003 is declined.');?></p>
<?php } ?>

<div class="cb-card-fields commerce2-saferpay-card" data-saferpay-form="1" data-errors="<?php echo hsc(json_encode($errors));?>">
	<?php foreach ($fields as $id => $field) { ?>
		<div class="cb-card-field<?php echo $field[2] ? ' cb-card-field-half' : '';?>">
			<div class="cb-hosted-field" data-saferpay-field="<?php echo hsc($field[0]);?>">
				<span class="cb-label"><?php echo hsc($field[1]);?></span>
				<div class="cb-hosted-field-input commerce2-saferpay-input" id="fields-<?php echo hsc($id);?>" title="<?php echo hsc($field[1]);?>"></div>
			</div>
		</div>
	<?php } ?>
	<p class="cb-error-text commerce2-saferpay-field-error" role="alert"></p>
</div>
