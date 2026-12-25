<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Braintree's Drop-in: configbox/payments/braintreedropin mounts it into [data-braintree-dropin] with the attempt's client
 * token ($this->clientPayload['clientToken']). The card's fields are Braintree's, each in a frame of its own; the bank's check
 * (3-D Secure) opens over the page. A store's script changes the Drop-in's options with the event cbx:braintree-options.
 */
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-braintree-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_BRAINTREE_TESTHINT', 'Test mode: no money moves. Use the test card 4111 1111 1111 1111 with any later date and any code; 4000 1111 1111 1115 is declined.');?></p>
<?php } ?>

<div class="commerce2-braintree-dropin cb-payment-provider-fields" data-braintree-dropin="1"></div>
