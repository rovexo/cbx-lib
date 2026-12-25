<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this ConfigboxViewCommerce2Buyertype
 *
 * What the EU's VIES service said about the VAT ID given with "a company" ($this->getVatNotice()): confirmed (with the
 * reverse-charge line where the order is VAT-free), not confirmed (VAT is charged), the service not answering (VAT
 * charged for now, refunded once confirmed) - or, without a VAT ID, that VAT is charged. The checkout's summary request
 * renders this part again (data.buyerVatNotice) and the page puts it in place. An icon leads the notice: a warning for a
 * number the register refused, else the info icon.
 */
$notice = $this->getVatNotice();
if (!$notice) {
	return;
}
if ($notice->tone === 'none') { ?>
	<p class="cb-hint cb-buyer-type-vat-none"><?php echo hsc($notice->text);?></p>
	<?php
	return;
}
?>
<div class="cb-notice cb-buyer-type-vat cb-buyer-type-vat-<?php echo hsc($notice->tone);?><?php echo ($notice->tone === 'rejected') ? ' cb-notice-danger' : '';?>" role="status" data-vat-id-status="<?php echo hsc($this->vatCheck->status);?>">
	<?php echo ConfigboxStorefrontIconHelper::get(($notice->tone === 'rejected') ? 'warning' : 'info');?>
	<div class="cb-buyer-type-vat-body">
		<strong class="cb-buyer-type-vat-title"><?php echo hsc($notice->title);?></strong>
		<?php if ($notice->text !== '') { ?>
			<span class="cb-buyer-type-vat-text"><?php echo hsc($notice->text);?></span>
		<?php } ?>
	</div>
</div>
