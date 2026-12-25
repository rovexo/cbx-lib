<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * What the customer pays with at Mollie ($this->methods: {id, title, image}), and the card's fields. With one method
 * there is nothing to choose. configbox/payments/molliecomponents mounts Mollie's fields into [data-mollie-field] and
 * shows the panel of the chosen method ([data-method-panel]: the card's, Apple Pay's, or the one of all others).
 */
$single = (count($this->methods) === 1);
$ids = array_column($this->methods, 'id');
$hasCard = in_array('creditcard', $ids, true);
$firstPanel = in_array($ids[0] ?? '', array('creditcard', 'applepay'), true) ? $ids[0] : 'other';
$fields = array(
	'cardHolder'       => array(KText::_('COMMERCE2_PAYMENT_CARD_HOLDER', 'Name on the card'), false),
	'cardNumber'       => array(KText::_('COMMERCE2_PAYMENT_CARD_NUMBER'), false),
	'expiryDate'       => array(KText::_('COMMERCE2_PAYMENT_CARD_EXPIRY'), true),
	'verificationCode' => array(KText::_('COMMERCE2_PAYMENT_CARD_CVC'), true),
);
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-mollie-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_MOLLIE_TESTHINT', 'Test mode: no money moves. Use the test card 4543 4740 0224 9996 with any later date and any code. On the next page you choose how the payment ends.');?></p>
<?php } ?>

<fieldset class="cb-payment-methods commerce2-mollie-methods"<?php echo $single ? ' hidden="hidden"' : '';?>>
	<legend class="visually-hidden"><?php echo KText::_('COMMERCE2_PAYMENT_METHODS_TITLE', 'How would you like to pay?');?></legend>
	<?php foreach ($this->methods as $i => $method) { ?>
		<label class="cb-option" data-method="<?php echo hsc($method['id']);?>">
			<input type="radio" name="method" value="<?php echo hsc($method['id']);?>" <?php echo ($i === 0) ? 'checked="checked"' : '';?> />
			<span class="cb-option-text">
				<span class="cb-option-title"><?php echo hsc($method['title']);?></span>
			</span>
			<?php if (!empty($method['image'])) { ?>
				<img class="cb-payment-method-logo" src="<?php echo hsc($method['image']);?>" alt="" width="32" height="24" />
			<?php } ?>
		</label>
	<?php } ?>
</fieldset>

<?php if ($hasCard) { ?>
	<div class="cb-card-fields cb-payment-method-panel commerce2-mollie-card" data-method-panel="creditcard"<?php echo ($firstPanel === 'creditcard') ? '' : ' hidden="hidden"';?>>
		<?php foreach ($fields as $name => $field) { ?>
			<div class="cb-card-field<?php echo $field[1] ? ' cb-card-field-half' : '';?>">
				<div class="cb-hosted-field" data-mollie-field="<?php echo hsc($name);?>">
					<span class="cb-label"><?php echo hsc($field[0]);?></span>
					<div class="cb-hosted-field-input" id="mollie-<?php echo hsc($name);?>"></div>
				</div>
				<p class="cb-error-text" role="alert"></p>
			</div>
		<?php } ?>
	</div>
<?php } ?>

<?php if (in_array('applepay', $ids, true)) { ?>
	<div class="commerce2-applepay cb-payment-method-panel" data-method-panel="applepay" data-state="loading"<?php echo ($firstPanel === 'applepay') ? '' : ' hidden="hidden"';?>>
		<?php $this->renderView('applepaybutton');?>
	</div>
<?php } ?>

<p class="cb-hint cb-payment-method-panel" data-method-panel="other"<?php echo ($firstPanel === 'other') ? '' : ' hidden="hidden"';?>><?php echo KText::_('COMMERCE2_PAYMENT_METHOD_AT_BANK', 'You confirm the payment on the next page and then come back to the shop.');?></p>
