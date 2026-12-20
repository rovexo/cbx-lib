<?php
defined('CB_VALID_ENTRY') or die();
/**
 * For a guest: somebody with an account signs in right in the dialog (the store's sign-in card replaces the form
 * until they are in), then the form comes back with their address - or the cart is saved at once.
 * The button needs the class trigger-save-cart-sign-in.
 *
 * @var $this ConfigboxViewSaveorder
 */
?>
<div class="cb-save-cart-sign-in">
	<span class="cb-save-cart-sign-in-text"><?php echo KText::_('SAVE_CART_HAVE_ACCOUNT', 'Already have an account?');?></span>
	<button type="button" class="cb-link trigger-save-cart-sign-in"><?php echo KText::_('LOGIN_SUBMIT', 'Sign in');?></button>
</div>
