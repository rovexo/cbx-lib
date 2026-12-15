<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The way out of the cart for a visitor who came from a purchasing system (PunchOut): the cart is not
 * checked out here, it goes back to that system as a requisition. Rendered only while the browser is
 * in a PunchOut session - see ConfigboxPunchoutHelper::getActiveSession().
 */
?>
<div class="cart-buttons cart-buttons-punchout">
	<p class="punchout-cart-note"><?php echo hsc(KText::_('PUNCHOUT_CART_NOTE', 'You came here from your purchasing system. When the cart is as you want it, transfer it - the order is then placed from there.'));?></p>
	<?php if ($this->showContinueButton) { ?>
		<a class="btn btn-default button-continue-shopping" href="<?php echo $this->urlContinueShopping;?>"><?php echo KText::_('Continue Shopping')?></a>
	<?php } ?>
	<a rel="nofollow" class="btn btn-primary button-punchout-return" href="<?php echo $this->urlPunchoutReturn;?>"><?php echo hsc(KText::_('PUNCHOUT_CART_RETURN', 'Transfer cart to purchasing system'));?></a>
</div>
