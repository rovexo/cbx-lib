<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Payment
 *
 * What is paid: the order's lines and totals, under $this->orderTitle. $this->lines and $this->taxesByRate are empty where the reader must not
 * see the store's prices per line; the total stays.
 */
?>
<aside class="cb-card cb-summary-card commerce2-payment-order">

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
					<span class="commerce2-summary-item-price"><?php echo cbdocprice($line->line_total_net, $this->order);?></span>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>

	<dl class="commerce2-summary-totals">
		<?php if (count($this->lines) > 0) { ?>
			<div class="commerce2-summary-line">
				<dt><?php echo KText::_('COMMERCE2_STORE_TOTAL_NET');?></dt>
				<dd><?php echo cbdocprice($this->order->total_net, $this->order);?></dd>
			</div>
			<?php foreach ($this->taxesByRate as $tax) { ?>
				<div class="commerce2-summary-line">
					<dt><?php echo hsc(Commerce2QuoteService::taxAtRateLabel($tax['rate']));?></dt>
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
