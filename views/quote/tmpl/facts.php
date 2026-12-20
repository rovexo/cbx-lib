<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The boxes of facts of a quote in the back office: the customer, the sales partner and its terms, the dates, the
 * partner's deal. A line more in a box needs no override: the event onConfigboxGetDocumentFacts adds it.
 *
 * Uses $this->quote, row, isPartnerQuote, customerFacts, partnerFacts, dateFacts, dealFacts, dealStatus, dealStageKey.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
$customerHtml = ConfigboxCommerceHelper::getDocumentFactsHtml('quote', 'customer', $this->customerFacts, $this->row);
?>
<div class="cb-doc-boxes mb-3 cb-quote-parties">
	<section class="cb-doc-box cb-quote-customer-details">
		<h3 class="cb-doc-heading"><?php echo KText::_('COMMERCE2_DOC_LABEL_CUSTOMER');?></h3>
		<?php if ($customerHtml !== '') { ?>
			<?php echo $customerHtml;?>
		<?php } elseif (!empty($quote['customerUndisclosed'])) { ?>
			<div class="text-body-secondary cb-quote-customer-undisclosed"><?php echo KText::_('COMMERCE2_QUOTE_CUSTOMER_UNDISCLOSED', 'Not disclosed by the sales partner');?></div>
		<?php } else { ?>
			<div class="text-body-secondary">—</div>
		<?php } ?>
	</section>
	<section class="cb-doc-box cb-quote-partner-details">
		<?php if ($this->isPartnerQuote) { ?>
			<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_FACT_PARTNER', 'Sales partner');?></h3>
			<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('quote', 'partner', $this->partnerFacts, $this->row);?>
		<?php } else { ?>
			<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_KIND_DIRECT', 'Direct customer quote');?></h3>
			<div class="text-body-secondary"><?php echo KText::_('QUOTE_KIND_DIRECT_HINT', 'The customer asked for this quote themselves - no sales partner is involved.');?></div>
		<?php } ?>
	</section>
	<div class="cb-doc-box-stack">
		<section class="cb-doc-box cb-quote-dates">
			<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_DATES', 'Dates');?></h3>
			<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('quote', 'dates', $this->dateFacts, $this->row);?>
		</section>
		<?php if ($this->dealFacts) { ?>
			<section class="cb-doc-box cb-quote-deal" data-deal-status="<?php echo hsc($this->dealStatus);?>" data-stage-key="<?php echo hsc($this->dealStageKey);?>">
				<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_DEAL_TITLE', 'The partner\'s deal with its customer');?></h3>
				<?php echo ConfigboxCommerceHelper::getDocumentFactsHtml('quote', 'deal', $this->dealFacts, $this->row);?>
				<div class="text-body-secondary mt-2"><?php echo KText::_('QUOTE_DEAL_HINT', 'The sales partner keeps this up to date in its area. It does not change the quote.');?></div>
			</section>
		<?php } ?>
	</div>
</div>
