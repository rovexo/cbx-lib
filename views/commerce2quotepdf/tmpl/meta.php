<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewCommerce2Quotepdf */
// Shared by every layout but the invoice: the right column of the parties table - the document's base
// data. Same box and grid as the address blocks (pdfdocument styles, .party-block), so the columns line
// up. The delivery address, where it differs from the billing address, is a column of its own
// (delivery.php).
$isOrder = ($this->layout === 'order');
?>
<div class="party-block data-block">
	<div class="block-label"><?php echo KText::_('Details');?></div>
	<table class="meta">
		<?php if ($isOrder) { ?>
			<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_ORDER_NO', 'Order no.');?></td><td class="order-number"><?php echo hsc($this->quote['quoteNumber']);?></td></tr>
			<?php if ($this->hostOrderRef !== '') { ?>
				<?php // The longest label here: it may wrap, or it pushes the values out of the box beside two addresses ?>
				<tr><td class="key" style="white-space: normal;"><?php echo KText::_('COMMERCE2_STORE_HOST_ORDER_NUMBER', 'Number in the shop');?></td><td class="host-order-number"><?php echo hsc($this->hostOrderRef);?></td></tr>
			<?php } ?>
		<?php } else { ?>
			<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_QUOTE_NO', 'Quote no.');?></td><td class="quote-number"><?php echo hsc($this->quote['quoteNumber']);?></td></tr>
		<?php } ?>
		<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_ISSUE_DATE', 'Issue date');?></td><td class="document-date issue-date"><?php echo hsc($this->documentDate($this->issuedAt()));?></td></tr>
		<?php if (!$isOrder && $this->showPrices && !empty($this->quote['validUntil'])) { ?>
			<?php // Said once, here - past it, the row says the quote expired (it can no longer be accepted). ?>
			<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_VALID_UNTIL', 'Valid until');?></td><td class="valid-until<?php echo !empty($this->quote['expired']) ? ' expired' : '';?>"><?php echo hsc(KenedoTimeHelper::getFormattedOnly($this->quote['validUntil'], 'date'));?><?php if (!empty($this->quote['expired'])) { ?> <strong class="expired-label">(<?php echo KText::_('COMMERCE2_PDF_EXPIRED', 'expired');?>)</strong><?php } ?></td></tr>
		<?php } ?>
		<?php if ($this->layout !== 'customer') { ?>
			<?php if (!empty($this->quote['customerReference'])) { ?>
				<tr><td class="key"><?php echo KText::_('COMMERCE2_STORE_YOUR_REFERENCE', 'Your reference');?></td><td class="customer-reference"><?php echo hsc($this->quote['customerReference']);?></td></tr>
			<?php } ?>
			<?php if (!empty($this->quote['costCenter'])) { ?>
				<tr><td class="key"><?php echo KText::_('COMMERCE2_STORE_COST_CENTER', 'Cost centre');?></td><td class="cost-center"><?php echo hsc($this->quote['costCenter']);?></td></tr>
			<?php } ?>
			<?php if ($isOrder && !empty($this->quote['approvedBy'])) { ?>
				<tr><td class="key"><?php echo KText::_('COMMERCE2_PDF_APPROVED_BY', 'Approved by');?></td><td class="approved-by"><?php echo hsc($this->quote['approvedBy']['name']);?></td></tr>
			<?php } ?>
		<?php } ?>
	</table>
</div>
