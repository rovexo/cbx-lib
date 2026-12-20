<?php
defined('CB_VALID_ENTRY') or die();
/**
 * After saving: where the cart is found again. The heading gets the focus.
 *
 * Data: $this->urlAccount (the buttons in dialog_buttons.php lead there).
 *
 * @var $this ConfigboxViewSaveorder
 */
?>
<div class="cb-save-cart-saved">
	<span class="cb-save-cart-saved-icon" aria-hidden="true"><?php echo ConfigboxStorefrontIconHelper::get('check');?></span>
	<h3 class="cb-save-cart-saved-title" tabindex="-1"><?php echo KText::_('SAVE_CART_SAVED_TITLE', 'Your cart is saved');?></h3>
	<p class="cb-save-cart-saved-text"><?php echo $this->savedCartsHaveTab ? KText::_('SAVE_CART_SAVED_TEXT_TAB', 'You find it in your account, under Saved carts. What you change in the cart now does not change it.') : KText::_('SAVE_CART_SAVED_TEXT', 'You find it in your account, in the list of your orders. Open it there to change it or to order.');?></p>
</div>
