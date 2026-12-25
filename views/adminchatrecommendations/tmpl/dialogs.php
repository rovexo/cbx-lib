<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The questions a change asks first: a note with a status (getStatusDialog()), who gets it and by when, and why
 * one is kept back from the software vendor. Each is a form of its own, saved without leaving the page.
 */
$rec = $this->detail;
$close = KText::_('RECOMMENDATIONS_CLOSE', 'Close');
$noteDialogs = array();

foreach ($this->allowedStatuses as $status) {
	$dialog = $this->getStatusDialog($status, $rec);
	if ($dialog) {
		$noteDialogs[$status] = $dialog + array('task' => 'statusAjax', 'status' => $status);
	}
}

if ($this->vendorPending && $this->mayManage) {
	$noteDialogs['keep'] = array(
		'title' => KText::_('RECOMMENDATION_KEEP_TITLE', 'Keep it back from the vendor'),
		'label' => KText::_('RECOMMENDATION_WHY', 'Why?'),
		'placeholder' => '',
		'hint' => KText::_('RECOMMENDATION_KEEP_HINT', 'Only your team sees this.'),
		'required' => KText::_('RECOMMENDATION_REASON_MISSING', 'Write a short reason first.'),
		'button' => KText::_('RECOMMENDATION_VENDOR_KEEP', 'Keep it back'),
		'danger' => false,
		'task' => 'vendorKeepAjax',
		'status' => '',
	);
}
?>
<?php foreach ($noteDialogs as $key => $dialog) {
	$dialogId = 'cbr-dialog-'.$key; ?>
	<div class="modal fade cbr-modal" id="<?php echo hsc($dialogId);?>" tabindex="-1" aria-labelledby="<?php echo hsc($dialogId);?>-title" aria-hidden="true">
		<div class="modal-dialog">
			<form class="modal-content" data-cbr-form="<?php echo hsc($dialog['task']);?>" data-form-issues data-msg-required="<?php echo hsc($dialog['required']);?>" novalidate>
				<?php if ($dialog['status'] !== '') { ?><input type="hidden" name="status" value="<?php echo hsc($dialog['status']);?>" /><?php } ?>
				<div class="modal-header">
					<h2 class="modal-title" id="<?php echo hsc($dialogId);?>-title"><?php echo hsc($dialog['title']);?></h2>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc($close);?>"></button>
				</div>
				<div class="modal-body cbr-form">
					<p class="cbr-note cbr-note--danger" role="alert" data-form-issues-summary hidden></p>
					<div>
						<label class="form-label" for="<?php echo hsc($dialogId);?>-note"><?php echo hsc($dialog['label']);?></label>
						<textarea class="form-control" id="<?php echo hsc($dialogId);?>-note" name="note" rows="3" placeholder="<?php echo hsc($dialog['placeholder']);?>"<?php echo ($dialog['required'] !== '') ? ' required' : '';?>></textarea>
						<?php if ($dialog['hint'] !== '') { ?><p class="form-text"><?php echo hsc($dialog['hint']);?></p><?php } ?>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary cbr-button" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
					<?php echo $this->getBusyButton($dialog['button'], array('type' => 'submit', 'class' => 'btn cbr-button '.($dialog['danger'] ? 'btn-danger' : 'btn-primary'), 'data-cbr-dialog-submit' => $key));?>
				</div>
			</form>
		</div>
	</div>
<?php } ?>

<?php if ($this->mayManage && $this->isActive($rec) && $rec->stakeholder !== ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR) {
	$people = $this->getQuickAssignees($rec);
	if ($rec->assigned_to_id !== null && !isset($people[(string) (int) $rec->assigned_to_id])) {
		$people = array((string) (int) $rec->assigned_to_id => (string) $rec->assigned_to_name) + $people;
	}
	?>
	<div class="modal fade cbr-modal" id="cbr-dialog-assign" tabindex="-1" aria-labelledby="cbr-dialog-assign-title" aria-hidden="true">
		<div class="modal-dialog modal-dialog-scrollable">
			<form class="modal-content" data-cbr-form="assignAjax" data-cbr-assign-form data-form-issues novalidate>
				<div class="modal-header">
					<h2 class="modal-title" id="cbr-dialog-assign-title"><?php echo KText::_('RECOMMENDATION_ASSIGN_TITLE', 'Who has it, and by when');?></h2>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc($close);?>"></button>
				</div>
				<div class="modal-body cbr-form">
					<p class="cbr-note cbr-note--danger" role="alert" data-form-issues-summary hidden></p>
					<div class="cbr-people" role="radiogroup" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE', 'Who has it'));?>">
						<?php foreach (array('0' => KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet')) + $people as $userId => $personName) { ?>
							<label class="cbr-person">
								<input type="radio" class="form-check-input" name="user_id" value="<?php echo (int) $userId;?>"<?php echo ((int) $rec->assigned_to_id === (int) $userId) ? ' checked' : '';?> />
								<span class="cbr-avatar<?php echo !$userId ? ' cbr-avatar--empty' : '';?>" aria-hidden="true"><?php echo $userId ? hsc($this->getInitials($personName)) : '';?></span>
								<span><?php echo hsc($personName);?></span>
							</label>
						<?php } ?>
					</div>
					<div>
						<label class="form-label" for="cbr-assign-other"><?php echo KText::_('RECOMMENDATION_ASSIGN_OTHER', 'Somebody else');?></label>
						<select class="form-select" id="cbr-assign-other" name="user_other" data-cbr-assign-other data-picker-search-url="<?php echo hsc(ConfigboxBackOfficeAccounts::getSearchUrl());?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
							<option value=""><?php echo KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address');?></option>
						</select>
						<?php if (ConfigboxBackOfficeAccounts::getOfferedNote() !== '') { ?>
							<p class="form-text"><?php echo hsc(ConfigboxBackOfficeAccounts::getOfferedNote());?></p>
						<?php } ?>
					</div>
					<div>
						<label class="form-label" for="cbr-assign-deadline"><?php echo KText::_('RECOMMENDATION_FIELD_DEADLINE', 'Deadline');?></label>
						<input type="date" class="form-control" id="cbr-assign-deadline" name="deadline" value="<?php echo hsc((string) $rec->deadline);?>" />
					</div>
					<div>
						<label class="form-label" for="cbr-assign-note"><?php echo KText::_('RECOMMENDATION_ASSIGN_WORD', 'A word for them');?></label>
						<textarea class="form-control" id="cbr-assign-note" name="note" rows="2"></textarea>
						<p class="form-text"><?php echo KText::_('RECOMMENDATION_ASSIGN_WORD_HINT', 'Goes into the e-mail they get.');?></p>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-outline-secondary cbr-button" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
					<?php echo $this->getBusyButton(KText::_('RECOMMENDATION_ASSIGN_SAVE', 'Hand it over'), array('type' => 'submit', 'class' => 'btn btn-primary cbr-button', 'data-cbr-dialog-submit' => 'assign'));?>
				</div>
			</form>
		</div>
	</div>
<?php } ?>
