<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * Apple Pay as a payment method of its own: the amount, and Apple's button (applepaybutton.php, which explains data-state).
 */
?>
<div class="commerce2-applepay" data-state="loading">

	<?php if (!empty($this->clientPayload['testMode'])) { ?>
		<p class="cb-notice commerce2-applepay-testhint"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_TESTHINT', 'Test mode: no money moves. Pay with a real card in your Wallet, it is not charged.');?></p>
	<?php } ?>

	<p class="commerce2-applepay-amount">
		<span class="cb-hint"><?php echo KText::_('COMMERCE2_PAYMENT_APPLEPAY_TO_PAY', 'To pay');?></span>
		<strong><?php echo cbdocprice($this->order->total_gross, $this->order);?></strong>
	</p>

	<?php $this->renderView('applepaybutton');?>

</div>
