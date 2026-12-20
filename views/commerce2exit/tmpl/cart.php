<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Exit
 *
 * The cart beside the cards: $this->summaryHtml with the figures (the checkout's summary.php), or $this->linesHtml where
 * this customer sees no prices. $this->countText is "2 items".
 */
?>
<aside class="cb-card cb-summary-card commerce2-summary-rail commerce2-exit-cart" id="commerce2-exit-cart" aria-labelledby="commerce2-exit-cart-title">
	<div class="commerce2-summary-head">
		<h2 class="cb-title commerce2-summary-title" id="commerce2-exit-cart-title"><?php echo KText::_('COMMERCE2_EXIT_YOUR_CART', 'Your cart');?></h2>
		<span class="cb-hint commerce2-summary-count"><?php echo hsc($this->countText);?></span>
	</div>
	<?php if ($this->summaryHtml !== '') { ?>
		<?php // The figures for the addresses chosen; asked for again when a select changes ?>
		<div class="commerce2-exit-summary" data-summary-url="<?php echo hsc($this->urlSummary);?>"><?php echo $this->summaryHtml;?></div>
	<?php } else { ?>
		<?php echo $this->linesHtml;?>
	<?php } ?>
</aside>
