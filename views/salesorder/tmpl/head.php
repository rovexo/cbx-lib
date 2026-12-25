<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The head of a Commerce order in the back office: number, status, how it came about, the payment's state, the quote
 * it came from and the PDFs. A provisional order (it waits for its online payment) says so instead of the PDFs.
 *
 * Uses $this->order, orderRow, originKey, originLabel, paymentState, paymentStateLabel, quoteNumber, urlQuote, urlPdf,
 * urlPdfCustomer, isProvisional.
 *
 * @var $this ConfigboxViewSalesOrder
 */
$order = $this->order;
$statuses = ConfigboxCommerceEnums::orderStatus();
$badges = $this->getPaymentStateBadges();
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3 cb-order-head">
	<h2 class="h5 m-0 cb-order-number"><?php echo hsc($order['orderNumber']);?></h2>
	<?php if ($this->isProvisional) { ?>
		<span class="badge text-bg-warning cb-order-provisional-badge"><?php echo KText::_('ORDER_PROVISIONAL_BADGE', 'Waiting for its online payment');?></span>
	<?php } else { ?>
		<?php echo KenedoViewHelper::getBadgeHtml(ConfigboxCommerceEnums::orderStatusBadges()[$order['status']] ?? 'secondary', $statuses[$order['status']] ?? $order['status'], 'cb-order-status-badge');?>
		<?php echo KenedoViewHelper::getBadgeHtml($badges[$this->paymentState] ?? 'secondary', $this->paymentStateLabel, 'cb-order-payment-badge');?>
	<?php } ?>
	<?php // Refunded in part / Refunded (ConfigboxOrderRefund), next to the payment's state
	if ($this->refundCard && $this->refundCard['state']->state !== 'none') { ?>
		<span class="badge text-bg-info cb-order-refund-head-badge" data-refund-state="<?php echo hsc($this->refundCard['state']->state);?>"><?php echo ($this->refundCard['state']->state === 'full') ? KText::_('ORDER_REFUND_STATE_FULL', 'Refunded') : KText::_('ORDER_REFUND_STATE_PARTIAL', 'Refunded in part');?></span>
	<?php } ?>
	<span class="badge text-bg-secondary cb-order-origin" data-origin="<?php echo hsc($this->originKey);?>"><?php echo hsc($this->originLabel);?></span>
	<?php if ($this->urlQuote !== '') { ?>
		<a class="ajax-target-link cb-order-quote-link" href="<?php echo $this->urlQuote;?>"><?php echo hsc(sprintf(KText::_('ORDER_FROM_QUOTE', 'From quote %s'), $this->quoteNumber));?></a>
	<?php } ?>
	<?php if ($this->urlPdf !== '') { ?>
		<div class="d-flex flex-wrap gap-2 ms-auto cb-order-pdf-buttons">
			<?php if ($this->urlPdfCustomer !== '') { ?>
				<a class="btn btn-primary cb-order-pdf-customer" href="<?php echo $this->urlPdfCustomer;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf me-1" aria-hidden="true"></span><?php echo KText::_('QUOTE_PDF_FOR_END_CUSTOMER', 'PDF for the end customer');?></a>
				<a class="btn btn-primary cb-order-pdf" href="<?php echo $this->urlPdf;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf me-1" aria-hidden="true"></span><?php echo KText::_('QUOTE_PDF_FOR_SALES_PARTNER', 'PDF for the sales partner');?></a>
			<?php } else { ?>
				<a class="btn btn-primary cb-order-pdf" href="<?php echo $this->urlPdf;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf me-1" aria-hidden="true"></span><?php echo KText::_('ORDER_OPEN_CONFIRMATION_PDF', 'Order confirmation (PDF)');?></a>
			<?php } ?>
			<?php // The invoice's downloads (part invoice_menu) once it is issued
			if ($this->invoiceCard && $this->invoiceCard['invoice']) {
				$this->renderView('invoice_menu');
			} ?>
		</div>
	<?php } ?>
</div>

<?php if ($this->isProvisional) { ?>
	<div class="alert alert-warning cb-order-provisional-note" role="note">
		<?php echo hsc(sprintf(KText::_('ORDER_PROVISIONAL_NOTE', 'Not an order yet: the customer started an online payment that has not gone through. It becomes an order with its own number once the money is in. The customer does not see it, and it is removed after %s days if no money moved.'), ConfigboxCommerce2Provisional::getRetentionDays()));?>
	</div>
<?php } ?>
