<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The products of a quote that waits for prices, without amounts.
 * @var $this ConfigboxViewCommerce2Quotemail
 */
?>
<table role="presentation" style="border-collapse:collapse;width:100%;margin:0 0 20px 0;">
	<tr>
		<th style="text-align:left;padding:6px 8px;color:<?php echo $this->muted;?>;font-weight:600;"><?php echo hsc(KText::_('QUOTE_PRICING_LINE_PRODUCT', 'Product'));?></th>
		<th style="text-align:right;padding:6px 8px;color:<?php echo $this->muted;?>;font-weight:600;"><?php echo hsc(KText::_('QUOTE_PRICING_LINE_QUANTITY', 'Quantity'));?></th>
	</tr>
	<?php foreach ($this->lines as $line) { ?>
		<tr>
			<td style="padding:6px 8px;border-top:1px solid <?php echo $this->rule;?>;"><?php echo hsc($line['title']);?><?php if ($line['code'] !== '') { ?><br /><span style="color:<?php echo $this->muted;?>;font-size:12px;"><?php echo hsc($line['code']);?></span><?php } ?></td>
			<td style="padding:6px 8px;border-top:1px solid <?php echo $this->rule;?>;text-align:right;"><?php echo (int) $line['quantity'];?></td>
		</tr>
	<?php } ?>
</table>
