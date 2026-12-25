<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Redsys on the payment page ($this->methods: card, bizum, or redsys for Redsys's page). The card's fields are Redsys's
 * (inSite): configbox/payments/redsysinsite mounts them into [data-redsys-field], and Redsys's own pay button into
 * [data-redsys-button] - inSite gives the card's operation id only to its own button, so the page's "Pay" stands in for
 * the other methods only. The panels: [data-method-panel] card / other.
 */
$single = (count($this->methods) === 1);
$hasCard = in_array('card', array_column($this->methods, 'id'), true);
$firstIsCard = (($this->methods[0]['id'] ?? '') === 'card');
$fields = array(
	'card-number'     => array(KText::_('COMMERCE2_PAYMENT_CARD_NUMBER'), false),
	'card-expiration' => array(KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY'), true),
	'cvv'             => array(KText::_('COMMERCE2_PAYMENT_CARD_CVC'), true),
);
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-redsys-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_REDSYS_TESTHINT', 'Test mode: no money moves. Use the test card 4548 8100 0000 0003 with the date 12/49 and the code 123. With the code 172 the bank declines.');?></p>
<?php } ?>

<fieldset class="cb-payment-methods commerce2-redsys-methods"<?php echo $single ? ' hidden="hidden"' : '';?>>
	<legend class="visually-hidden"><?php echo KText::_('COMMERCE2_PAYMENT_METHODS_TITLE', 'How would you like to pay?');?></legend>
	<?php foreach ($this->methods as $i => $method) { ?>
		<label class="cb-option" data-method="<?php echo hsc($method['id']);?>">
			<input type="radio" name="method" value="<?php echo hsc($method['id']);?>" <?php echo ($i === 0) ? 'checked="checked"' : '';?> />
			<span class="cb-option-text">
				<span class="cb-option-title"><?php echo hsc($method['title']);?></span>
			</span>
		</label>
	<?php } ?>
</fieldset>

<?php if ($hasCard) {
	// Redsys's error codes of the fields (msg1 ... msg18), in four sentences of ours
	$errors = array(
		'number' => KText::_('COMMERCE2_PAYMENT_REDSYS_ERROR_NUMBER', 'Please check the card number.'),
		'expiry' => KText::_('COMMERCE2_PAYMENT_REDSYS_ERROR_EXPIRY', 'Please check the expiry date.'),
		'cvv'    => KText::_('COMMERCE2_PAYMENT_REDSYS_ERROR_CVV', 'Please check the security code.'),
		'other'  => KText::_('COMMERCE2_PAYMENT_REDSYS_ERROR_OTHER', 'The card could not be checked. Please try again.'),
	);
	?>
	<div class="cb-card-fields cb-payment-method-panel commerce2-redsys-card" data-method-panel="card" data-errors="<?php echo hsc(json_encode($errors));?>"<?php echo $firstIsCard ? '' : ' hidden="hidden"';?>>
		<?php foreach ($fields as $name => $field) { ?>
			<div class="cb-card-field<?php echo $field[1] ? ' cb-card-field-half' : '';?>">
				<div class="cb-hosted-field" data-redsys-field="<?php echo hsc($name);?>">
					<span class="cb-label"><?php echo hsc($field[0]);?></span>
					<div class="cb-hosted-field-input commerce2-redsys-input" id="redsys-<?php echo hsc($name);?>"></div>
				</div>
			</div>
		<?php } ?>
		<p class="cb-error-text commerce2-redsys-field-error" role="alert"></p>
		<?php // inSite writes the card's operation id and its error codes into these ?>
		<input type="hidden" id="redsys-token" value="" />
		<input type="hidden" id="redsys-error" value="" />
		<div class="commerce2-redsys-pay" data-redsys-button="1" id="redsys-pay-button"></div>
	</div>
<?php } ?>

<p class="cb-hint cb-payment-method-panel" data-method-panel="other"<?php echo $firstIsCard ? ' hidden="hidden"' : '';?>><?php echo KText::_('COMMERCE2_PAYMENT_METHOD_AT_BANK', 'You confirm the payment on the next page and then come back to the shop.');?></p>
