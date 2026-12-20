<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The ways out of the cart, in the summary card. Which ones show is decided per Commerce mode
 * (ConfigboxCommerce2Settings::showsClassicCartButtons(), $this->showClassicCartButtons) and by the
 * permission layer:
 *  - off:  the classic ones, per customer group (Checkout, Request a quote, Save cart).
 *  - eval: the Commerce exit (commerce2buttons), plus the classic ones unless the store switched them off.
 *  - live: the Commerce exit only.
 * The Commerce exit is there only for what this customer may do (ConfigboxBuyingOptions); where nothing is left, one
 * sentence stands in its place.
 * Prices that come with a quote (manual pricing) take the classic Checkout and Request a quote away
 * (ConfigboxPermissionHelper). The first exit shown is the primary button.
 */
$showCheckout = ($this->showClassicCartButtons && $this->canCheckout);
$showRequestQuote = ($this->showClassicCartButtons && $this->canRequestQuote);
$showSaveCart = ($this->showClassicCartButtons && $this->canSaveOrder);
?>
<div class="cb-cart-actions">

	<?php if ($showCheckout || $showRequestQuote) { ?>
		<div class="cart-buttons">
			<?php if ($showCheckout) { ?>
				<?php // Opens the checkout under the lines (cart.js): the cart's exits give way to its skeleton at once ?>
				<a rel="nofollow" class="cb-btn cb-btn-primary cb-btn-lg button-checkout trigger-checkout-cart" href="<?php echo $this->urlCheckout;?>"><?php echo KText::_('Checkout');?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a>
			<?php } ?>
			<?php if ($showRequestQuote) { ?>
				<a rel="nofollow" class="cb-btn <?php echo $showCheckout ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-btn-lg button-get-quotation" href="<?php echo $this->urlGetQuotation;?>"><?php echo KText::_('CART_REQUEST_QUOTE', 'Request a quote');?></a>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->showCommerce2Exit) { $this->renderView('commerce2buttons'); } ?>

	<?php if ($this->blockedMessage !== '') { ?>
		<p class="cb-notice cb-cart-blocked" role="note"><?php echo hsc($this->blockedMessage);?></p>
		<?php if ($this->urlSignIn !== '') { ?>
			<a rel="nofollow" class="cb-btn cb-btn-primary cb-btn-lg cb-cart-sign-in" href="<?php echo hsc($this->urlSignIn);?>"><?php echo KText::_('COMMERCE2_PARTNER_ACCOUNT_SIGN_IN', 'Sign in');?></a>
		<?php } ?>
	<?php } ?>

	<?php if ($showSaveCart) { ?>
		<?php // Opens the dialog "Save your cart" over the cart (configbox/saveorder); the page is the way without JavaScript ?>
		<a rel="nofollow" class="cb-link cb-cart-save button-save-order" href="<?php echo $this->urlSaveOrder;?>" data-cb-save-cart data-cart-id="<?php echo (int) $this->cart->id;?>" aria-haspopup="dialog"><?php echo KText::_('CART_SAVE_FOR_LATER', 'Save cart for later');?></a>
	<?php } ?>

</div>
