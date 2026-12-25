<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The decision under a request: Approve and Decline, a message, and - after Decline - the second step that asks
 * for the reason. A person who may look and not decide reads who does.
 *
 * @var $this ConfigboxViewCompanies
 */
$card = $this->card;

if ($card->locked !== '') { ?>
	<p class="cb-request-locked"><?php echo hsc($card->locked);?></p>
	<?php return;
}

$noteId = 'cb-request-note-'.$card->key;
$note = (string) $this->getCardValue($card->key, 'decision_note', '');
?>
<div class="cb-request-note" data-request-part="message"<?php echo ($note !== '') ? ' data-wanted="1"' : '';?>>
	<label class="cb-request-label" for="<?php echo hsc($noteId);?>" data-label="<?php echo hsc(sprintf(KText::_('ACCOUNT_REQUEST_MESSAGE_TO', 'Message to %s'), $card->person));?>" data-label-decline="<?php echo hsc(KText::_('ACCOUNT_REQUEST_DECLINE_REASON', 'Tell them why (optional)'));?>"><?php echo hsc(sprintf(KText::_('ACCOUNT_REQUEST_MESSAGE_TO', 'Message to %s'), $card->person));?></label>
	<textarea class="form-control cb-request-message" id="<?php echo hsc($noteId);?>" name="decision_note" rows="3"><?php echo hsc($note);?></textarea>
</div>

<div class="cb-request-actions">
	<span class="cb-request-step" data-in-step="first">
		<?php if ($card->openUrl !== '') { ?>
			<a class="btn btn-primary ajax-target-link cb-request-open-company" href="<?php echo hsc($card->openUrl);?>"><?php echo KText::_('COMPANY_CHANGE_OPEN_COMPANY', 'Open the company to apply it');?></a>
		<?php } else { ?>
			<button type="submit" name="decision" value="approve" class="btn btn-primary cb-request-approve"<?php echo ($card->choices) ? ' data-label-new="'.hsc(KText::_('ACCOUNT_REQUEST_CREATE_AND_APPROVE', 'Create the company and approve')).'" data-label-approve="'.hsc(KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve')).'"' : '';?>>
				<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
				<span data-text><?php echo KText::_('COMMERCE2_PARTNER_APPROVE', 'Approve');?></span>
			</button>
		<?php } ?>
		<button type="button" class="btn btn-outline-secondary cb-request-decline" data-request-step="decline"><?php echo KText::_('COMMERCE2_PARTNER_DECLINE', 'Decline');?></button>
		<?php if ($card->openUrl === '') { ?>
			<button type="button" class="btn btn-link cb-request-add-message" data-request-add="message"><?php echo KText::_('ACCOUNT_REQUEST_ADD_MESSAGE', 'Add a message');?></button>
		<?php } ?>
	</span>
	<span class="cb-request-step" data-in-step="decline">
		<button type="submit" name="decision" value="reject" class="btn btn-danger cb-request-decline-confirm">
			<span class="spinner-border spinner-border-sm d-none" aria-hidden="true"></span>
			<?php echo KText::_('ACCOUNT_REQUEST_DECLINE_CONFIRM', 'Decline the request');?>
		</button>
		<button type="button" class="btn btn-link cb-request-back" data-request-step=""><?php echo KText::_('ACCOUNT_REQUEST_BACK', 'Back');?></button>
	</span>
	<span class="cb-request-mailed"><?php echo hsc($card->mailed);?></span>
</div>
