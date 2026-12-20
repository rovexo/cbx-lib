<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The buyer's reference and what was written with a quote. Who raised it is in the Dates box (facts), where it is
 * not the customer or the sales partner.
 *
 * Uses $this->quote, storeMessage, storeMessageLabel.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
?>
<div class="cb-doc-boxes mb-3 cb-quote-words">
	<?php if (!empty($quote['customerReference'])) { ?>
		<div>
			<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_LABEL_CUSTOMER_REFERENCE', 'Customer reference');?></div>
			<div><?php echo hsc($quote['customerReference']);?></div>
		</div>
	<?php } ?>
	<?php if (!empty($quote['note'])) { ?>
		<div>
			<div class="text-body-secondary"><?php echo KText::_('COMMERCE2_QUOTE_LABEL_BUYER_NOTE', 'Note from the buyer');?></div>
			<div class="cb-quote-buyer-note"><?php echo nl2br(hsc($quote['note']));?></div>
		</div>
	<?php } ?>
	<?php if ($this->storeMessage !== '') { ?>
		<div>
			<div class="text-body-secondary"><?php echo hsc($this->storeMessageLabel);?></div>
			<div class="cb-quote-store-message"><?php echo nl2br(hsc($this->storeMessage));?></div>
		</div>
	<?php } ?>
	<?php if (!empty($quote['storeApproval']['note'])) { ?>
		<div>
			<div class="text-body-secondary"><?php echo KText::_('AGENT_ORDER_YOUR_MESSAGE', 'Your message with the decision');?></div>
			<div class="cb-quote-store-approval-note"><?php echo nl2br(hsc($quote['storeApproval']['note']));?></div>
		</div>
	<?php } ?>
</div>
