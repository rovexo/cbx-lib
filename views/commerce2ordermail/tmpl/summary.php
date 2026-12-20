<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * Number, date and total in one short line - wraps by words on a phone, never sideways.
 */
?>
<p class="cbx-order-mail-summary" style="margin:0 0 16px 0;font-size:15px;line-height:1.5;">
	<span style="white-space:nowrap;"><?php echo hsc(KText::_('ORDER_MAIL_ORDER', 'Order'));?> <strong><?php echo hsc($this->order->order_number);?></strong></span>
	<span style="color:<?php echo $this->muted;?>;opacity:0.7;"> · </span>
	<span style="white-space:nowrap;"><?php echo hsc($this->orderDate);?></span>
	<span style="color:<?php echo $this->muted;?>;opacity:0.7;"> · </span>
	<span style="white-space:nowrap;"><?php echo hsc(KText::_('ORDER_MAIL_TOTAL', 'Total'));?> <strong class="cbx-order-mail-total"><?php echo hsc($this->totalFormatted);?></strong></span>
</p>
