<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// Shared by every layout: the delivery address - where it differs from the billing address - as the
// middle column of the parties table (the table then carries `parties-three`). A column of its own
// rather than under the details: three boxes side by side take half the height of two stacked ones.
if (!$this->deliveryLines) {
	return;
}
?>
		<td class="parties-gap"></td>
		<td class="parties-col parties-delivery">
			<div class="party-block delivery">
				<div class="block-label"><?php echo KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');?></div>
				<?php foreach ($this->deliveryLines as $line) { ?><div><?php echo hsc($line);?></div><?php } ?>
			</div>
		</td>
