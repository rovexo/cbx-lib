<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * The place for Apple's button and what is said around it, inside an element .commerce2-applepay with data-state: loading |
 * ready | busy | unavailable (payment.css shows the parts of a state). Used by applepay.php and by mollie.php.
 * configbox/payments/applepay (Stripe) or applepaysession (Mollie) puts the button into [data-applepay-button].
 */
?>
<div class="commerce2-applepay-pay">

	<div class="commerce2-applepay-button" data-applepay-button="1"></div>

	<p class="cb-hint commerce2-applepay-how"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_HOW', 'Confirm with Face ID, Touch ID or your passcode. You stay in our shop.');?></p>

	<p class="cb-hint commerce2-applepay-busy" role="status" data-label="<?php echo hsc(KText::_('COMMERCE2_PAYMENT_APPLEPAY_BUSY', 'Your payment is being confirmed…'));?>"></p>

	<p class="cb-hint cb-payment-trust"><?php echo ConfigboxStorefrontIconHelper::get('lock');?><span><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_TRUST', 'Your card number is not shared with the shop.');?></span></p>

</div>

<div class="commerce2-applepay-unavailable" tabindex="-1">
	<h3 class="commerce2-applepay-unavailable-title"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_UNAVAILABLE_TITLE', 'Apple Pay is not available here');?></h3>
	<p><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_UNAVAILABLE_TEXT', 'Open the shop in Safari on an iPhone, iPad or Mac with a card in the Wallet, or choose another way to pay. No money was taken.');?></p>
	<a class="cb-btn cb-btn-outline commerce2-applepay-back" href="<?php echo hsc($this->cancelUrl);?>"><?php echo hsc($this->cancelLabel);?></a>
</div>
