<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewPaymentresult */
?>
<div class="cb-payment-actions payment-result-links wrapper-buttons">
	<a class="cb-btn cb-btn-primary button-go-to-order" href="<?php echo hsc($this->linkToOrder);?>"><?php echo KText::_('See your order status');?></a>
	<a class="cb-btn cb-btn-outline button-go-to-profile" href="<?php echo hsc($this->linkToCustomerProfile);?>"><?php echo KText::_('Go to your customer account');?></a>
	<?php if ($this->showContinueButton) { ?>
		<a class="cb-btn cb-btn-outline button-continue-shopping" href="<?php echo hsc($this->urlContinueShopping);?>"><?php echo KText::_('Continue Shopping');?></a>
	<?php } ?>
</div>
