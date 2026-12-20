<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The answer without prices, on a quote that waits for them: returned for changes or declined, with a message.
 *
 * Uses $this->quote, urlDecline.
 *
 * @var $this ConfigboxViewQuote
 */
$quote = $this->quote;
$declineId = 'cb-quote-decline-'.(int) $quote['quoteId'];
?>
<form method="post" action="<?php echo $this->urlDecline;?>" id="<?php echo $declineId;?>" class="cb-doc-section cb-quote-decline-form">
	<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
	<input type="hidden" name="id" value="<?php echo (int) $quote['quoteId'];?>" />
	<h3 class="cb-doc-heading"><?php echo KText::_('QUOTE_DECLINE_HEADING', 'Or answer without prices');?></h3>
	<label class="form-label mb-1" for="<?php echo $declineId;?>-message"><?php echo KText::_('QUOTE_DECLINE_MESSAGE', 'Message to the customer');?><span class="cb-doc-required" aria-hidden="true">*</span></label>
	<textarea class="form-control mb-2 cb-quote-decline-message" id="<?php echo $declineId;?>-message" name="store_message" rows="3" required></textarea>
	<div class="d-flex flex-wrap align-items-center gap-2">
		<button type="submit" name="outcome" value="returned" class="btn btn-outline-warning cb-quote-return-button">
			<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
			<?php echo KText::_('QUOTE_RETURN_BUTTON', 'Return for changes');?>
		</button>
		<button type="submit" name="outcome" value="declined" class="btn btn-outline-danger cb-quote-decline-button">
			<span class="spinner-border spinner-border-sm me-1 d-none" aria-hidden="true"></span>
			<?php echo KText::_('QUOTE_DECLINE_BUTTON', 'Decline');?>
		</button>
		<div class="text-body-secondary cb-doc-hint"><?php echo KText::_('QUOTE_DECLINE_HINT', 'The customer gets your message by e-mail and sees it on the quote. Returned, they can amend the quote and ask again; declined is final - they can only copy it into a new request.');?></div>
	</div>
</form>
