<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The order's invoice (ConfigboxCommerceInvoice): its number, date and e-invoice format (the downloads are the head's
 * menu, part invoice_menu), and "Issue invoice" when it has none yet. Uses $this->invoiceCard (see ConfigboxViewSalesOrder::$invoiceCard).
 *
 * @var $this ConfigboxViewSalesOrder
 */
$card = $this->invoiceCard;
$invoice = $card['invoice'];
?>
<div class="card cb-doc-card cb-order-invoice mt-4" data-invoice-state="<?php echo $invoice ? 'issued' : 'none';?>">
	<div class="card-body">
		<h3 class="cb-doc-heading"><?php echo KText::_('ORDER_INVOICE_TITLE', 'Invoice');?></h3>

		<?php if ($invoice) {
			// "Invoice 2026-0918 · Dec 21, 2026 · ZUGFeRD: the PDF has the XML inside." - the downloads are in the head's menu
			$facts = array(hsc(sprintf(KText::_('ORDER_INVOICE_LINE', 'Invoice %s'), $invoice->invoice_number)), hsc(KenedoTimeHelper::getFormatted((string) $invoice->issued_at, 'date')));
			if ($card['format'] !== '') {
				$facts[] = hsc(sprintf($card['formatEmbedded'] ? KText::_('ORDER_INVOICE_FORMAT_EMBEDDED', '%s: the PDF has the XML inside.') : KText::_('ORDER_INVOICE_FORMAT_SEPARATE', '%s: the XML is a file of its own.'), $card['format']));
			}
			if (!empty($invoice->emailed_at)) {
				$facts[] = hsc(sprintf(KText::_('ORDER_INVOICE_EMAILED_ON', 'sent by e-mail on %s'), KenedoTimeHelper::getFormatted((string) $invoice->emailed_at, 'date')));
			} ?>
			<p class="mb-0 cb-order-invoice-facts" data-invoice-number="<?php echo hsc($invoice->invoice_number);?>"><?php echo implode(' &middot; ', $facts);?></p>
		<?php } else { ?>
			<p class="text-body-secondary cb-order-invoice-none">
				<?php if ($card['refusal'] !== '') { ?>
					<?php echo hsc($card['refusal']);?>
				<?php } elseif ($card['mode'] === ConfigboxCommerceInvoice::MODE_PAID) { ?>
					<?php echo KText::_('ORDER_INVOICE_NONE_PAID_MODE', 'No invoice yet. It is issued when the order is paid – or now, with Issue invoice.');?>
				<?php } else { ?>
					<?php echo KText::_('ORDER_INVOICE_NONE', 'No invoice yet.');?>
				<?php } ?>
			</p>
			<?php if ($card['refusal'] === '') { ?>
				<form method="post" action="<?php echo hsc($card['urlIssue']);?>" class="d-inline cb-order-invoice-issue-form" data-cb-busy-form>
					<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
					<button type="submit" class="btn btn-sm btn-primary cb-order-invoice-issue" data-busy-label="<?php echo hsc(KText::_('ORDER_INVOICE_ISSUING', 'Issuing the invoice...'));?>"><?php echo KText::_('ORDER_INVOICE_ISSUE', 'Issue invoice');?></button>
				</form>
				<p class="small text-body-secondary mt-2 mb-0"><?php echo KText::_('ORDER_INVOICE_ISSUE_HINT', 'The invoice gets the next number and can\'t be changed afterwards. The customer gets it by e-mail when "Send invoice via email" is on.');?></p>
			<?php } ?>
		<?php } ?>
	</div>
</div>
