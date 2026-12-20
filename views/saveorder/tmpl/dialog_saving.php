<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Shown while the cart is being saved without a form (signed in, with everything the form asks for).
 *
 * @var $this ConfigboxViewSaveorder
 */
?>
<div class="cb-save-cart-saving" role="status">
	<span class="cb-save-cart-spinner" aria-hidden="true"></span>
	<span><?php echo KText::_('SAVE_CART_SAVING', 'Saving your cart...');?></span>
</div>
