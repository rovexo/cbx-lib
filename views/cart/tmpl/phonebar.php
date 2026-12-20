<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCart
 *
 * A phone's bottom bar (below 768 px; storefront.css' cb-pricebar, as the configurator's): the payable amount
 * and the summary card's first exit ($this->primaryExit), shown only while that exit is out of view
 * (configbox/cart::initPhoneBar). It lies over the page, so showing it moves nothing; it goes away while the
 * checkout is open. Its button presses the card's exit (data-exit names its class), so both do the same.
 * The button has the exit's short label; its accessible name is the full one, the visible words in it. A label
 * that still does not fit beside the total goes under it, at the full width (cart.css).
 */
$exit = $this->primaryExit;
$barLabel = !empty($exit['barLabel']) ? $exit['barLabel'] : $exit['label'];
$accessibleName = (mb_stripos($exit['label'], $barLabel) === false) ? $barLabel.' – '.$exit['label'] : $exit['label'];
?>
<div class="cb-pricebar cb-cart-phonebar" data-cb-obstruction="bottom" aria-hidden="true">
	<div class="cb-pricebar-inner">

		<div class="cb-pricebar-price">
			<?php if ($this->displayPricing) { ?>
				<span class="cb-pricebar-amount cb-cart-phonebar-total"><?php echo cbprice($this->totalPayable);?></span>
				<span class="cb-pricebar-meta"><?php echo KText::_('Payable amount');?></span>
			<?php } elseif ($this->noTotalSentence !== '') { ?>
				<span class="cb-pricebar-meta cb-cart-phonebar-no-total"><?php echo hsc($this->noTotalSentence);?></span>
			<?php } ?>
		</div>

		<div class="cb-pricebar-actions">
			<a rel="nofollow" class="cb-btn cb-btn-primary cb-cart-phonebar-exit" href="<?php echo $exit['href'];?>" data-exit="<?php echo hsc($exit['hook']);?>"<?php echo ($accessibleName !== $barLabel) ? ' aria-label="'.hsc($accessibleName).'"' : '';?> tabindex="-1"><?php echo hsc($barLabel);?></a>
		</div>

	</div>
</div>
