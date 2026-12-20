<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewUserorder */
?>
<div class="buttons">

	<a class="cb-btn cb-btn-outline" href="<?php echo $this->urlBackToAccount;?>"><?php echo KText::_('Go to your customer account');?></a>

	<?php if ($this->canCheckout) { ?>
		<a class="cb-btn cb-btn-primary" href="<?php echo $this->urlCheckoutOrder;?>"><?php echo KText::_('Checkout');?></a>
	<?php } ?>

</div>