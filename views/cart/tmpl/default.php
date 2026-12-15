<?php 
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCart */
?>
<div <?php echo $this->getViewAttributes();?> <?php echo $this->viewAttributes;?>>

	<?php if ($this->showPageHeading) { ?>
		<h1 class="page-title"><?php echo hsc($this->pageHeading);?></h1>
	<?php } ?>

	<?php
	// A cart that amends a quote the store returned for changes (Commerce2QuoteService::copyToCart()).
	$amendsQuoteId = $this->cartId ? Commerce2QuoteService::getQuoteAmendedByCart((int) $this->cartId) : 0;
	$amendsQuote = $amendsQuoteId ? ConfigboxQuotePricing::getQuoteRow($amendsQuoteId) : null;
	if ($amendsQuote) { ?>
		<p class="alert alert-info cart-amends-quote" role="note"><?php echo hsc(sprintf(KText::_('CART_AMENDS_QUOTE', 'This cart amends quote %s. Asking for a quote sends it to the store again as revision %s.'), $amendsQuote->quote_number, max(1, (int) $amendsQuote->revision) + 1));?></p>
	<?php } ?>

	<div class="wrapper-cart-summary">
		<?php $this->renderView('summary'); ?>
	</div>

	<?php if ($this->showPricesOnRequest) { ?>
		<p class="cart-prices-on-request cb-prices-on-request"><?php echo hsc(KText::_('PRICES_ON_REQUEST_NOTE', 'Prices on request – you receive them with your quote.'));?></p>
	<?php } ?>

	<?php if ($this->inPunchout) { $this->renderView('punchoutbuttons'); } else { $this->renderView('cartbuttons'); } ?>

	<?php if ($this->showCommerce2Exit && !$this->inPunchout) { $this->renderView('commerce2buttons'); } ?>

	<div class="wrapper-checkout-view"></div>

</div>

