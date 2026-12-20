<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The head of a quote in the back office: number, kind, status, the agent's part, the PDFs and what it waits for.
 *
 * Uses $this->quote, isPartnerQuote, agentEntries, approvalWaits, urlPdf, urlPdfCustomer, orderNumber, urlOrder.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
	<h2 class="h5 m-0"><?php echo hsc($quote['quoteNumber']);?></h2>
	<?php if ($this->isPartnerQuote) { ?>
		<span class="badge text-bg-secondary cb-quote-kind cb-quote-kind-partner"><?php echo KText::_('QUOTE_KIND_PARTNER', 'Sales partner quote');?></span>
	<?php } else { ?>
		<span class="badge text-bg-secondary cb-quote-kind cb-quote-kind-direct"><?php echo KText::_('QUOTE_KIND_DIRECT', 'Direct customer quote');?></span>
	<?php } ?>
	<?php if (empty($quote['expired'])) { ?>
		<?php echo KenedoViewHelper::getBadgeHtml(ConfigboxCommerceEnums::quoteStatusBadges()[$quote['status']] ?? 'secondary', ConfigboxCommerceEnums::quoteStatus()[$quote['status']] ?? $quote['status'], 'cb-quote-status-badge');?>
	<?php } else { ?>
		<span class="badge text-bg-danger cb-quote-expired-badge"><?php echo hsc(!empty($quote['validUntil']) ? sprintf(KText::_('COMMERCE2_QUOTE_EXPIRED_ON', 'Expired on %s'), KenedoTimeHelper::getFormattedOnly($quote['validUntil'], 'date')) : KText::_('COMMERCE2_QUOTE_STATUS_EXPIRED'));?></span>
	<?php } ?>
	<?php if (!empty($quote['placedByAgent'])) { ?>
		<span class="badge text-bg-info cb-quote-by-agent"><?php echo hsc(sprintf(KText::_('AGENT_DOC_BY_AGENT', 'By an AI agent: %s'), $quote['placedByAgent']));?></span>
	<?php } ?>
	<?php if (!empty($quote['storeApproval'])) {
		$storeStatus = $quote['storeApproval']['status']; ?>
		<?php if ($storeStatus === ConfigboxAgentAccess::STORE_PENDING) { ?>
			<a class="badge text-bg-warning text-decoration-none ajax-target-link cb-quote-store-approval" href="<?php echo KLink::getRoute(ConfigboxAgentAccess::getOrderQueueLink(), false);?>"><?php echo KText::_('AGENT_ORDER_STATUS_WAITING', 'Waiting for your approval');?></a>
		<?php } elseif ($storeStatus === ConfigboxAgentAccess::STORE_DECLINED) { ?>
			<span class="badge text-bg-secondary cb-quote-store-approval"><?php echo KText::_('AGENT_ORDER_STATUS_DECLINED', 'Agent order declined');?></span>
		<?php } else { ?>
			<span class="badge text-bg-success cb-quote-store-approval"><?php echo KText::_('AGENT_ORDER_STATUS_APPROVED', 'Agent order approved');?></span>
		<?php } ?>
	<?php } ?>
	<?php if ($this->urlOrder !== '') { ?>
		<a class="ajax-target-link cb-quote-order-link" href="<?php echo $this->urlOrder;?>"><?php echo hsc(sprintf(KText::_('QUOTE_BECAME_ORDER', 'Became order %s'), $this->orderNumber));?></a>
	<?php } ?>
	<?php // What AI assistants did for this quote - everything that led to it, and what was done to it. ?>
	<?php if ($this->agentEntries) { ?>
		<a class="btn btn-sm btn-outline-secondary ms-auto ajax-target-link cb-quote-agent-activity" href="<?php echo hsc(KLink::getRoute(ConfigboxAgentLogHelper::getAdminLink(array('ledto' => 'quote:'.(int) $this->record->id)), false));?>"><?php echo KText::_('AGENTLOG_WHAT_THE_AGENT_DID', 'What the agent did for this');?> <span class="badge text-bg-secondary"><?php echo (int) $this->agentEntries;?></span></a>
	<?php } ?>
	<div class="d-flex flex-wrap gap-2 <?php echo $this->agentEntries ? '' : 'ms-auto';?> cb-quote-pdf-buttons">
		<?php if ($this->urlPdfCustomer) { ?>
			<a class="btn btn-primary cb-quote-pdf-customer" href="<?php echo $this->urlPdfCustomer;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf-o me-1" aria-hidden="true"></span><?php echo KText::_('QUOTE_PDF_FOR_END_CUSTOMER', 'PDF for the end customer');?></a>
			<a class="btn btn-primary cb-quote-pdf" href="<?php echo $this->urlPdf;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf-o me-1" aria-hidden="true"></span><?php echo KText::_('QUOTE_PDF_FOR_SALES_PARTNER', 'PDF for the sales partner');?></a>
		<?php } else { ?>
			<a class="btn btn-primary cb-quote-pdf" href="<?php echo $this->urlPdf;?>" target="_blank" rel="noopener"><span class="fa fa-file-pdf-o me-1" aria-hidden="true"></span><?php echo KText::_('COMMERCE2_QUOTE_OPEN_PDF', 'Open PDF');?></a>
		<?php } ?>
	</div>
</div>

<?php // Since when it waits for an approval - the customer's company's or the store's own.
foreach ($this->approvalWaits as $class => $text) { ?>
	<div class="text-body-secondary mb-2 <?php echo $class;?>"><?php echo hsc($text);?></div>
<?php } ?>
