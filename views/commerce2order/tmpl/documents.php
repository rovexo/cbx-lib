<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Documents" on the customer's order page: the invoice (PDF), the e-invoice (XML) when the store offers it, and the
 * store's credit notes. The refund itself is told above the lines (part `refund_notice`). Beside the buttons the
 * link "Delivery information" for an order that carries a delivery (part `deliveryinfolink`).
 * Uses $this->documents (see ConfigboxViewCommerce2Order::$documents).
 *
 * @var $this ConfigboxViewCommerce2Order
 */
$docs = $this->documents;
$creditNotes = array_values(array_filter($docs['refunds'], function ($refund) { return $refund['urlCreditNote'] !== ''; }));
if (!$docs['invoice'] && !$creditNotes) {
	return;
}
$icon = ConfigboxStorefrontIconHelper::get('download');
?>
<section class="cb-card commerce2-order-documents">
	<h2 class="cb-eyebrow commerce2-card-title"><?php echo KText::_('COMMERCE2_ORDER_DOCUMENTS_TITLE', 'Documents');?></h2>
	<div class="commerce2-doc-buttons commerce2-order-document-buttons">
		<?php if ($docs['invoice']) { ?>
			<a class="cb-btn cb-btn-outline button-commerce2-invoice-pdf" href="<?php echo hsc($docs['invoice']['urlPdf']);?>" data-invoice-number="<?php echo hsc($docs['invoice']['number']);?>"><?php echo $icon;?><?php echo KText::_('COMMERCE2_ORDER_INVOICE_PDF', 'Invoice (PDF)');?></a>
			<?php if ($docs['invoice']['urlXml'] !== '') { ?>
				<a class="cb-btn cb-btn-outline button-commerce2-invoice-xml" href="<?php echo hsc($docs['invoice']['urlXml']);?>"><?php echo $icon;?><?php echo KText::_('COMMERCE2_ORDER_INVOICE_XML', 'E-invoice (XML)');?></a>
			<?php } ?>
		<?php } ?>
		<?php foreach ($creditNotes as $index => $refund) { ?>
			<a class="cb-btn cb-btn-outline button-commerce2-credit-note" href="<?php echo hsc($refund['urlCreditNote']);?>" data-refund-id="<?php echo (int) $refund['id'];?>"><?php echo $icon;?><?php echo (count($creditNotes) > 1) ? hsc(sprintf(KText::_('COMMERCE2_ORDER_CREDIT_NOTE_N', 'Credit note %d (PDF)'), $index + 1)) : KText::_('COMMERCE2_ORDER_CREDIT_NOTE', 'Credit note (PDF)');?></a>
		<?php } ?>
		<?php if ($this->deliveryInfoPlace === 'documents') { $this->renderView('deliveryinfolink'); } ?>
	</div>
	<?php if ($docs['invoice'] && $docs['invoice']['urlXml'] !== '') { ?>
		<p class="cb-muted commerce2-order-einvoice-hint"><?php echo hsc(sprintf(KText::_('COMMERCE2_ORDER_EINVOICE_HINT', 'E-invoice: %s, for your accounting software.'), $docs['invoice']['formatShort']));?></p>
	<?php } ?>
</section>
