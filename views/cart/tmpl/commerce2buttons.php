<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The Commerce 2 cart exit (the screen to check out or ask for a quote). Rendered by cartbuttons only
 * while Commerce 2 is on (eval or live, $this->showCommerce2Exit). It is the primary button where no
 * classic exit stands before it: in live, and for customers whose prices come with a quote. Beside the classic
 * exits (eval) it says it is a preview ($this->commerce2ExitLabel).
 *
 * Where the exit screen would offer no choice ($this->commerce2Direct: a signed-in buyer who is no sales partner or
 * agent, no classic buttons) the cart leads on itself: "Checkout" into the checkout ($this->urlCommerce2Checkout) and
 * "Request a quote" to the quote request ($this->urlCommerce2Quote), each only where this buyer may do it.
 */
$isPrimary = !$this->showClassicCartButtons || (!$this->canCheckout && !$this->canRequestQuote);
?>
<?php if ($this->commerce2Direct && ($this->urlCommerce2Checkout !== '' || $this->urlCommerce2Quote !== '')) { ?>
	<?php // Nothing to choose on the exit screen: straight to the checkout, and to the quote request (data-exit-url: the exit screen all the same) ?>
	<div class="cart-buttons cart-buttons-commerce2 cart-buttons-commerce2-direct" data-exit-url="<?php echo hsc($this->urlCommerce2Exit);?>">
		<?php if ($this->urlCommerce2Checkout !== '') { ?>
			<a rel="nofollow" class="cb-btn cb-btn-primary cb-btn-lg button-commerce2-checkout-direct" href="<?php echo $this->urlCommerce2Checkout;?>"><?php echo KText::_('Checkout');?><?php echo ConfigboxStorefrontIconHelper::get('arrow-right');?></a>
		<?php } ?>
		<?php if ($this->urlCommerce2Quote !== '') { ?>
			<a rel="nofollow" class="cb-btn <?php echo ($this->urlCommerce2Checkout !== '') ? 'cb-btn-outline' : 'cb-btn-primary';?> cb-btn-lg button-commerce2-quote-direct" href="<?php echo $this->urlCommerce2Quote;?>"><?php echo KText::_('CART_REQUEST_QUOTE', 'Request a quote');?></a>
		<?php } ?>
	</div>
<?php } else { ?>
	<div class="cart-buttons cart-buttons-commerce2">
		<a rel="nofollow" class="cb-btn <?php echo $isPrimary ? 'cb-btn-primary' : 'cb-btn-outline';?> cb-btn-lg button-commerce2-exit" href="<?php echo $this->urlCommerce2Exit;?>"><?php echo hsc($this->commerce2ExitLabel);?></a>
	</div>
<?php } ?>
