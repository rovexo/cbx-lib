<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * The cart page: one card per line on the left, the summary card on the right (sticky on wide screens). The
 * classic checkout opens in .wrapper-checkout-view under the lines (cart.js); the summary card then stays
 * beside it as "your order", its figures reloaded as the delivery and payment choices change. Opening the
 * checkout gives the tab the title "Checkout" and adds a history entry, so Back returns to the cart.
 */
?>
<div <?php echo $this->getViewAttributes();?> <?php echo $this->viewAttributes;?>>

	<h1 class="page-title cb-cart-title"><?php echo hsc($this->pageHeading);?></h1>

	<?php if ($this->quoteNote !== '') { ?>
		<p class="cb-notice cart-amends-quote" role="note"><?php echo hsc($this->quoteNote);?></p>
	<?php } ?>

	<div class="cb-cart-layout">

		<section class="cb-cart-lines" aria-label="<?php echo hsc(KText::_('CART_LINES_LABEL', 'Items in your cart'));?>">
			<?php $this->renderView('positions'); ?>

			<?php if ($this->showContinueButton && !$this->inPunchout) { ?>
				<a class="cb-link cb-cart-add-another" href="<?php echo $this->urlContinueShopping;?>"><?php echo KText::_('CART_ADD_ANOTHER_PRODUCT', 'Add another product');?></a>
			<?php } ?>
		</section>

		<aside class="cb-card cb-summary-card cb-cart-summary-card" <?php echo $this->showSummaryHeading ? 'aria-labelledby="cb-cart-summary-title"' : 'aria-label="'.hsc(KText::_('CART_ACTIONS_LABEL', 'Cart actions')).'"';?>>

			<?php if ($this->showSummaryHeading) { ?>
				<h2 class="cb-title" id="cb-cart-summary-title"><?php echo KText::_('CART_SUMMARY_TITLE', 'Summary');?></h2>
			<?php } ?>

			<div class="wrapper-cart-summary">
				<?php $this->renderView('summary'); ?>
			</div>

			<?php if ($this->showPricesOnRequest) { ?>
				<p class="cb-notice cart-prices-on-request cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>
			<?php } ?>

			<?php
			if ($this->inPunchout) {
				$this->renderView('punchoutbuttons');
			}
			else {
				$this->renderView('cartbuttons');
			}
			?>

		</aside>

		<div class="wrapper-checkout-view" aria-live="polite"></div>

	</div>

	<?php
	// A phone's bottom bar: the total and the summary card's first exit, while that exit is out of view
	if ($this->primaryExit) {
		$this->renderView('phonebar');
	}
	?>

	<?php
	$this->renderView('dialogs');

	if ($this->useGaEnhancedTracking) {
		$this->renderView('metadata');
	}
	?>

</div>
