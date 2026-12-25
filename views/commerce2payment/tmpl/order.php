<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * What is paid: the order's lines and totals, under $this->orderTitle. $this->lines and $this->taxesByRate are empty where the reader must not
 * see the store's prices per line; the total stays.
 * Net or with tax as the checkout showed them ($this->showNetPrices: the customer group and the order's buyer type). With
 * tax: the lines with their tax, no net total, and each tax reads "incl. 19 % VAT" (getTaxLineLabel()). A discount: the
 * lines' subtotal and the discount above the totals (getSubtotal(), getDiscount()).
 */
?>
<aside class="cb-card cb-summary-card commerce2-payment-order" data-cb-prices="<?php echo $this->showNetPrices ? 'net' : 'gross';?>">

	<h2 class="cb-title"><?php echo hsc($this->orderTitle);?></h2>

	<?php if (count($this->lines) > 0) { ?>
		<ul class="commerce2-summary-items">
			<?php foreach ($this->lines as $line) {
				$snapshot = json_decode((string) $line->product_snapshot, true);
				$title = !empty($snapshot['title']) ? $snapshot['title'] : ('#'.$line->id);
			?>
				<li class="commerce2-summary-item">
					<span class="commerce2-summary-item-qty"><?php echo (int) $line->quantity;?></span>
					<span class="commerce2-summary-item-title"><?php echo hsc($title);?></span>
					<span class="commerce2-summary-item-price"><?php echo cbdocprice($this->getLineAmount($line), $this->order);?></span>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>

	<dl class="commerce2-summary-totals">
		<?php if (count($this->lines) > 0) { ?>
			<?php if ($this->getDiscount() != 0.0) { ?>
				<div class="commerce2-summary-line commerce2-summary-subtotal">
					<dt><?php echo KText::_('COMMERCE2_STORE_SUBTOTAL', 'Subtotal');?></dt>
					<dd><?php echo cbdocprice($this->getSubtotal(), $this->order);?></dd>
				</div>
				<div class="commerce2-summary-line commerce2-summary-discount">
					<dt><?php echo KText::_('COMMERCE2_STORE_DISCOUNT', 'Discount');?></dt>
					<dd>-<?php echo cbdocprice($this->getDiscount(), $this->order);?></dd>
				</div>
			<?php } ?>
			<?php if ($this->showNetPrices) { ?>
				<div class="commerce2-summary-line commerce2-summary-net">
					<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt>
					<dd><?php echo cbdocprice($this->order->total_net, $this->order);?></dd>
				</div>
			<?php } ?>
			<?php foreach ($this->taxesByRate as $tax) { ?>
				<div class="commerce2-summary-line commerce2-summary-tax">
					<dt><?php echo hsc($this->getTaxLineLabel($tax));?></dt>
					<dd><?php echo cbdocprice($tax['amount'], $this->order);?></dd>
				</div>
			<?php } ?>
		<?php } ?>
		<div class="commerce2-summary-line commerce2-summary-grand">
			<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_GROSS');?></dt>
			<dd><?php echo cbdocprice($this->order->total_gross, $this->order);?></dd>
		</div>
	</dl>

</aside>
