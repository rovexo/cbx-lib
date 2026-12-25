<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The checkout summary's lines: quantity, product and price, the main selections ($this->showSelections - the
 * pre-contract information of what is ordered) and the delivery time ($this->getDispatchText()). With
 * $this->showLineDetails each line has its picture too. Without figures (a customer who sees no prices) the lines stand without
 * a price - the cart-exit screen renders this template alone then.
 *
 * @var $this ConfigboxViewCommerce2Checkout
 */
?>
<ul class="commerce2-summary-items">
	<?php foreach ($this->cart->positions as $key => $p) {
		$f = $this->figures ? $this->figures->lines[$key] : null;
		$picture = $this->showLineDetails ? $this->getPictureHtml($p) : '';
		$selections = ($this->showLineDetails || $this->showSelections) ? $this->getSelectionsText($p) : '';
		$dispatch = $this->getDispatchText($p);
		?>
		<li class="commerce2-summary-item<?php echo ($picture !== '') ? ' commerce2-summary-item-pictured' : '';?>">
			<?php if ($picture !== '') { ?>
				<span class="commerce2-summary-item-picture" aria-hidden="true"><?php echo $picture;?></span>
			<?php } ?>
			<span class="commerce2-summary-item-qty"><?php echo ConfigboxCurrencyHelper::getFormattedInteger($p->quantity);?></span>
			<span class="commerce2-summary-item-title"><?php echo hsc($p->productTitle);?></span>
			<?php if ($f) { ?>
				<span class="commerce2-summary-item-price"><?php echo $this->formatPrice($this->showNetPrices ? $f->net : $f->gross);?></span>
			<?php } ?>
			<?php if ($selections !== '') { ?>
				<span class="commerce2-summary-item-selections"><?php echo hsc($selections);?></span>
			<?php } ?>
			<?php if ($dispatch !== '') { ?>
				<span class="commerce2-summary-item-dispatch"><?php echo hsc($dispatch);?></span>
			<?php } ?>
		</li>
	<?php } ?>
</ul>
