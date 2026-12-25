<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewEmailcommercerefund */
?>
<p><?php echo hsc(sprintf(KText::_('EMAIL_REFUND_TEXT', 'We have refunded %1$s for your order %2$s on %3$s.'), $this->amount, $this->order->order_number, KenedoTimeHelper::getFormattedOnly((string) $this->refund->refunded_on, 'date')));?></p>
<?php if ($this->items) { ?>
	<p><?php echo hsc(implode(', ', $this->items));?></p>
<?php } ?>
<?php if (!empty($this->refund->note)) { ?>
	<p><?php echo nl2br(hsc($this->refund->note));?></p>
<?php } ?>
<?php if ($this->orderLink !== '') { ?>
	<p><a href="<?php echo hsc($this->orderLink);?>"><?php echo KText::_('EMAIL_REFUND_LINK', 'Your order, with its credit note once it is there');?></a></p>
<?php } ?>
