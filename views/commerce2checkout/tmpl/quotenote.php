<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A quote's checkout: which quote is ordered, at its prices, and how long it can still be ordered. Nothing in a
 * cart's checkout.
 *
 * Reads $this->quote, $this->quoteNote ("Quote Q-000123, at the quoted prices") and $this->quoteDaysLeft
 * ("3 days left to order at these prices", '' for a quote without a validity date).
 *
 * @var $this ConfigboxViewCommerce2Checkout
 */
if (!$this->quote) {
	return;
}
?>
<p class="cb-hint commerce2-quote-checkout-note" data-quote-id="<?php echo (int) $this->quoteId;?>">
	<span class="commerce2-quote-checkout-name"><?php echo hsc($this->quoteNote);?></span>
	<?php if ($this->quoteDaysLeft !== '') { ?>
		<span class="commerce2-quote-checkout-days"><?php echo hsc($this->quoteDaysLeft);?></span>
	<?php } ?>
</p>
