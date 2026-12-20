<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Checkout
 *
 * Why the customer is back in the checkout: they cancelled the payment at the provider, or it did not go through
 * ($this->paymentNotice: cancelled, failed or ''). No order was made, no money taken; the cart and the addresses are
 * as they were.
 */
if ($this->paymentNotice === '') {
	return;
}
$title = ($this->paymentNotice === 'cancelled')
	? KText::_('COMMERCE2_PAYMENT_CANCELLED_TITLE', 'You cancelled the payment.')
	: KText::_('COMMERCE2_PAYMENT_FAILED_TITLE', 'The payment did not go through.');
?>
<div class="cb-notice commerce2-payment-notice<?php echo ($this->paymentNotice === 'failed') ? ' cb-notice-danger' : '';?>" role="status" data-payment-notice="<?php echo hsc($this->paymentNotice);?>">
	<strong><?php echo hsc($title);?></strong>
	<span><?php echo KText::_('PAYMENTS_RESULT_NO_MONEY', 'No money was taken.');?></span>
</div>
