<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Ordermail
 *
 * Billing and delivery address side by side, one under the other on a phone (inline blocks).
 */
$blocks = array(
	array(KText::_('ORDER_MAIL_BILLING', 'Billing address'), $this->getAddressLines($this->billingSnapshot)),
	// The delivery address; for an order that is picked up, where and when ("Pick-up at")
	$this->getDeliveryAddressBlock(),
);
if (!$blocks[0][1] && !$blocks[1][1]) {
	return;
}
?>
<table role="presentation" class="cbx-order-mail-addresses" width="100%" style="width:100%;border-collapse:collapse;margin:0 0 20px 0;">
	<tr>
		<td style="font-size:0;">
			<?php foreach ($blocks as $block) {
				if (!$block[1]) { continue; } ?>
				<div style="display:inline-block;width:100%;max-width:260px;vertical-align:top;margin:0 0 12px 0;font-size:14px;line-height:1.5;">
					<div style="color:<?php echo $this->muted;?>;opacity:0.85;font-size:12px;text-transform:uppercase;letter-spacing:0.04em;margin-bottom:2px;"><?php echo hsc($block[0]);?></div>
					<?php echo implode('<br />', array_map('hsc', $block[1]));?>
				</div>
			<?php } ?>
		</td>
	</tr>
</table>
