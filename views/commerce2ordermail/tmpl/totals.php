<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * Delivery ($this->deliveryCostsText - the order confirmation), net (and the discount where there is one), the tax per
 * frozen rate, the total - in the order's currency. Under them, for an order that was taken without a delivery method
 * ($this->deliveryLaterNote), when the buyer learns the delivery cost.
 */
$rows = array();
if ((float) $this->order->total_discount != 0.0) {
	$rows[] = array(KText::_('ORDER_MAIL_SUBTOTAL', 'Subtotal'), cbdocprice((float) $this->order->total_net + (float) $this->order->total_discount, $this->order), false);
	$rows[] = array(KText::_('ORDER_MAIL_DISCOUNT', 'Discount'), '-'.cbdocprice($this->order->total_discount, $this->order), false);
}
// Delivery, as the checkout said it (the order confirmation only): included, or on top
if ($this->deliveryCostsText !== '') {
	$rows[] = array(KText::_('CHECKOUT_DELIVERY_LABEL', 'Delivery'), $this->deliveryCostsText, false);
}
$rows[] = array(KText::_('ORDER_MAIL_NET', 'Net'), cbdocprice($this->order->total_net, $this->order), false);
if ($this->taxesByRate) {
	foreach ($this->taxesByRate as $tax) {
		$rows[] = array(Commerce2QuoteService::taxAtRateLabel($tax['rate'], isset($tax['name']) ? $tax['name'] : ''), cbdocprice($tax['amount'], $this->order), false);
	}
}
elseif ((float) $this->order->total_tax != 0.0) {
	$rows[] = array(KText::_('ORDER_MAIL_TAX', 'Tax'), cbdocprice($this->order->total_tax, $this->order), false);
}
$rows[] = array(KText::_('ORDER_MAIL_TOTAL', 'Total'), cbdocprice($this->order->total_gross, $this->order), true);
?>
<table role="presentation" class="cbx-order-mail-totals" width="100%" style="width:100%;border-collapse:collapse;margin:0 0 28px 0;">
	<?php foreach ($rows as $i => $row) {
		$top = ($i === 0 || $row[2]) ? 'border-top:1px solid '.$this->rule.';' : ''; ?>
		<tr<?php echo $row[2] ? ' class="cbx-order-mail-grand-total"' : '';?>>
			<td style="padding:<?php echo $row[2] ? '10px' : '4px';?> 12px 4px 0;<?php echo $top;?><?php echo $row[2] ? 'font-weight:bold;font-size:15px;' : 'color:'.$this->muted.';';?>"><?php echo hsc($row[0]);?></td>
			<td style="padding:<?php echo $row[2] ? '10px' : '4px';?> 0 4px 0;text-align:right;white-space:nowrap;<?php echo $top;?><?php echo $row[2] ? 'font-weight:bold;font-size:15px;' : '';?>"><?php echo hsc($row[1]);?></td>
		</tr>
	<?php } ?>
</table>
<?php if ($this->deliveryLaterNote !== '') { ?>
	<p class="cbx-order-mail-delivery-later" style="margin:-16px 0 28px 0;color:<?php echo $this->muted;?>;font-size:13px;"><?php echo hsc($this->deliveryLaterNote);?></p>
<?php } ?>
