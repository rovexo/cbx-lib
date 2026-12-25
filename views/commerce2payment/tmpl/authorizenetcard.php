<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Authorize.net on the payment page (Accept.js): the card fields (the part cardfields) and the card's billing postcode.
 * configbox/payments/authorizenetaccept hands them to Accept.js, which sends them straight to Authorize.net and gives back
 * a payment nonce; the nonce and the postcode go to /confirm. The card never reaches the shop's server. A store's script
 * changes what Accept.js gets with the event cbx:authorizenet-card (detail.secureData, e.g. cardData.fullName), bubbling
 * from [data-authorizenet-card]. The postcode starts with the order's ($this->clientPayload['postalCode']).
 */
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-authorizenet-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_TESTHINT', 'Test mode: no money moves. Use the test card 4111 1111 1111 1111 with any later date and any code; with the postcode 46282 the card is declined.');?></p>
<?php } ?>

<div class="commerce2-authorizenet-card" data-authorizenet-card="1">
	<?php $this->renderView('cardfields');?>
	<div class="cb-card-fields commerce2-card-fields commerce2-authorizenet-postcode">
		<div class="cb-card-field cb-card-field-half">
			<div class="cb-float">
				<label class="cb-label" for="cc_zip"><?php echo KText::_('COMMERCE2_PAYMENT_CARD_POSTCODE', 'Billing postcode');?></label>
				<input class="cb-field" type="text" id="cc_zip" autocomplete="billing postal-code" placeholder=" " maxlength="20" data-card="zip" aria-describedby="cc_zip_error" value="<?php echo hsc((string) ($this->clientPayload['postalCode'] ?? ''));?>" data-message-invalid="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_CARD_POSTCODE_INVALID', 'Enter the postcode of the card\'s billing address.'));?>" />
			</div>
			<p class="cb-error-text" id="cc_zip_error"></p>
		</div>
	</div>
</div>
