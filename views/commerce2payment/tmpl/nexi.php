<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Nexi Checkout on our page: the place for Nexi's frame, with the methods, their fields and Nexi's own Pay button.
 * configbox/payments/nexicheckout fills it (Dibs.Checkout) and hides the page's own Pay button, which Nexi's frame
 * cannot be paid from.
 */
?>
<?php if (!empty($this->clientPayload['testMode'])) { ?>
	<p class="cb-notice commerce2-nexi-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_NEXI_TESTHINT', 'Test mode: no money moves. Use the test card 4268 2700 8737 4847 with any later date and any three digits.');?></p>
<?php } ?>

<div class="commerce2-nexi-checkout cb-payment-provider-fields" id="commerce2-nexi-checkout" data-nexi-checkout="1"></div>
