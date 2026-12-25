<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The decision: its buttons, the optional message and - for a quote - the internal note. "Return for changes" and
 * "Decline" lead to a second step that asks for the reason; a quote needs one.
 *
 * @var $this ConfigboxViewApprovals
 */
$item = $this->item;
$isQuote = ($item->template === 'quote');
$canDecline = in_array('decline', $item->decisions, true);
$noteId = 'cb-approval-note-'.$item->key;
$messageLabel = $isQuote ? KText::_('APPROVALS_MESSAGE_CUSTOMER', 'Message to the customer') : sprintf(KText::_('ACCOUNT_REQUEST_MESSAGE_TO', 'Message to %s'), $item->person);
$internalNote = ($isQuote && isset($this->adjust[$item->key])) ? (string) $this->adjust[$item->key]['detail']['internalNote'] : '';
?>
<?php if ($isQuote && isset($this->adjust[$item->key])) { ?>
	<div class="cb-request-note" data-request-part="internal"<?php echo ($internalNote !== '') ? ' data-wanted="1"' : '';?>>
		<label class="cb-label" for="<?php echo hsc($noteId.'-internal');?>"><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></label>
		<textarea class="cb-field cb-approval-internal-note" id="<?php echo hsc($noteId.'-internal');?>" name="internal_note" rows="2"><?php echo hsc($internalNote);?></textarea>
		<p class="cb-hint"><?php echo KText::_('APPROVALS_INTERNAL_NOTE_HINT', 'Only your store’s people see this.');?></p>
	</div>
<?php } ?>

<div class="cb-request-note" data-request-part="message">
	<label class="cb-label" for="<?php echo hsc($noteId);?>" data-label="<?php echo hsc($messageLabel);?>" data-label-return="<?php echo hsc(KText::_('APPROVALS_RETURN_REASON', 'What should they change?'));?>" data-label-decline="<?php echo hsc($isQuote ? KText::_('APPROVALS_DECLINE_REASON', 'Why do you decline?') : KText::_('ACCOUNT_REQUEST_DECLINE_REASON', 'Tell them why (optional)'));?>"><?php echo hsc($messageLabel);?></label>
	<textarea class="cb-field" id="<?php echo hsc($noteId);?>" name="decision_note" rows="3"></textarea>
</div>

<div class="cb-request-actions cb-approval-actions">
	<span class="cb-request-step" data-in-step="first">
		<button type="submit" name="decision" value="approve" class="cb-btn cb-btn-primary cb-approval-approve"<?php echo $item->choices ? ' data-label-new="'.hsc(KText::_('ACCOUNT_REQUEST_CREATE_AND_APPROVE', 'Create the company and approve')).'" data-label-approve="'.hsc(KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve')).'"' : '';?>><span data-text><?php echo $isQuote ? KText::_('COMMERCE2_QUOTE_RELEASE_BUTTON', 'Release prices to the customer') : KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?></span></button>
		<?php if ($canDecline && $isQuote) { ?>
			<button type="button" class="cb-btn cb-btn-outline cb-approval-return" data-request-step="return"><?php echo KText::_('QUOTE_DECLINE_RETURN', 'Return for changes');?></button>
		<?php } ?>
		<?php if ($canDecline) { ?>
			<button type="button" class="cb-btn cb-btn-outline cb-approval-decline" data-request-step="decline"><?php echo KText::_('APPROVALS_DECLINE', 'Decline');?></button>
		<?php } ?>
		<span class="cb-request-extras">
			<button type="button" class="cb-link cb-approval-add-message" data-request-add="message"><?php echo KText::_('ACCOUNT_REQUEST_ADD_MESSAGE', 'Add a message');?></button>
			<?php if ($isQuote && isset($this->adjust[$item->key])) { ?>
				<button type="button" class="cb-link cb-approval-add-note" data-request-add="internal"><?php echo KText::_('QUOTE_INTERNAL_NOTE', 'Internal note');?></button>
				<button type="submit" name="adjust" value="1" class="cb-link cb-approval-adjust-apply" data-keeps-open><?php echo KText::_('APPROVALS_SAVE_FOR_LATER', 'Save for later');?></button>
			<?php } ?>
		</span>
	</span>
	<?php if ($canDecline && $isQuote) { ?>
		<span class="cb-request-step" data-in-step="return">
			<button type="submit" name="decision" value="return" class="cb-btn cb-btn-primary cb-approval-return-confirm"><?php echo KText::_('APPROVALS_RETURN_CONFIRM', 'Return the quote');?></button>
		</span>
	<?php } ?>
	<?php if ($canDecline) { ?>
		<span class="cb-request-step" data-in-step="decline">
			<button type="submit" name="decision" value="decline" class="cb-btn cb-btn-primary cb-approval-decline-confirm"><?php echo $isQuote ? KText::_('APPROVALS_DECLINE_QUOTE', 'Decline the quote') : KText::_('ACCOUNT_REQUEST_DECLINE_CONFIRM', 'Decline the request');?></button>
		</span>
		<span class="cb-request-step" data-in-step="return decline">
			<button type="button" class="cb-btn cb-btn-ghost cb-approval-back" data-request-step=""><?php echo KText::_('ACCOUNT_REQUEST_BACK', 'Back');?></button>
		</span>
	<?php } ?>
</div>
<p class="cb-approval-saved" role="status" data-request-saved hidden="hidden"></p>
