<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Authorize.net: the customer pays on Authorize.net's payment form (Accept Hosted). configbox/payments/authorizenethosted
 * posts the attempt's form token ($this->clientPayload['fields']['token']) there at once; Pay asks for a new token and
 * posts that one. The form is sent from inside [data-authorizenet-form]; a store's script changes it with the event
 * cbx:authorizenet-form.
 */
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-authorizenet-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_TESTHINT', 'Test mode: no money moves. Use the test card 4111 1111 1111 1111 with any later date and any code; with the postcode 46282 the card is declined.');?></p>
<?php } ?>

<div class="commerce2-authorizenet-form" data-authorizenet-form="1">
	<p class="cb-hint"><?php echo KText::_('COMMERCE2_PAYMENT_AUTHORIZENET_REDIRECT', 'You pay on Authorize.net\'s secure payment form and then come back to the shop.');?></p>
</div>
