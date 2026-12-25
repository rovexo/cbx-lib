<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The people picker over the step, opened by a role's "Change" (part role, configbox/setupRolePicker fills it from
 * the role's data-picker and the row's data-kinds): The same as for all (a kind of request) / You / Somebody else /
 * Keep as it is / Nobody yet (or, for what visitors ask for, Each group gets its own) / Decide later; Somebody else searches every account of the website as you type. A note says
 * which website group the chosen accounts are put into. "Choose …" writes the choice into the row - it is stored with
 * the step's "Save and continue". On a row that takes several people (data-several) the accounts are checkboxes and
 * the ones ticked stay above the search as chips (.cb-sa-picker-chosen), each with a button that takes it away.
 *
 * Hooks: .cb-sa-picker, .cb-sa-option[data-kind], .cb-sa-picker-kind[value], .cb-sa-picker-search, .cb-sa-picker-results,
 * .cb-sa-picker-account, .cb-sa-picker-chosen, .cb-sa-picker-unchoose[data-account-id], .cb-sa-picker-choose.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="modal fade cb-sa-picker" tabindex="-1" aria-labelledby="cb-sa-picker-title" aria-hidden="true"
	data-text-choose="<?php echo hsc(KText::_('SETUP_PICKER_CHOOSE_NAME', 'Choose %s'));?>"
	data-text-choose-plain="<?php echo hsc(KText::_('SETUP_PICKER_CHOOSE', 'Choose'));?>"
	data-text-count="<?php echo hsc(KText::_('SETUP_PICKER_COUNT', '%d accounts'));?>"
	data-text-none-found="<?php echo hsc(KText::_('SETUP_PICKER_NONE_FOUND', 'No account matches – try part of the name or e-mail address.'));?>"
	data-text-group-note="<?php echo hsc(KText::_('SETUP_PICKER_GROUP_NOTE', '%1$s is put into the website group “%2$s”, which shows the menu item for it.'));?>"
	data-text-other="<?php echo hsc(KText::_('SETUP_ROLE_SOMEBODY_ELSE', 'Somebody else'));?>"
	data-text-other-hint="<?php echo hsc(KText::_('SETUP_PICKER_OTHER_HINT', 'any account of your website'));?>"
	data-text-supervisor="<?php echo hsc(KText::_('SETUP_PICKER_SUPERVISOR', 'One supervisor gets them all first'));?>"
	data-text-supervisor-hint="<?php echo hsc(KText::_('SETUP_PICKER_SUPERVISOR_HINT', 'hands each to somebody with a deadline'));?>"
	data-text-nobody-group-hint="<?php echo hsc(KText::_('SETUP_PICKER_NOBODY_GROUP_HINT', 'this group gets no recommendations for now'));?>"
	data-text-you-name="<?php echo hsc(KText::_('SETUP_ROLE_YOU_NAME', 'You – %s'));?>"
	data-text-other-hint-several="<?php echo hsc(KText::_('SETUP_PICKER_OTHER_HINT_SEVERAL', 'one or more accounts of your website'));?>"
	data-text-choose-many="<?php echo hsc(KText::_('SETUP_PICKER_CHOOSE_MANY', 'Choose these %d people'));?>"
	data-text-group-note-many="<?php echo hsc(KText::_('SETUP_PICKER_GROUP_NOTE_MANY', '%1$s are put into the website group “%2$s”, which shows them the menu item for it.'));?>"
	data-text-remove="<?php echo hsc(KText::_('SETUP_PICKER_REMOVE', 'Take %s away again'));?>">
	<div class="modal-dialog modal-dialog-scrollable">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-picker-title"></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<div class="cb-sa-picker-kinds cb-radio-stacked" role="radiogroup" aria-labelledby="cb-sa-picker-title">
					<div class="form-check cb-sa-option" data-kind="same">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-same" value="same">
						<label class="form-check-label" for="cb-sa-picker-same"><?php echo KText::_('SETUP_ROLE_SAME_FOR_ALL', 'The same as for all');?></label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PICKER_SAME_HINT', 'the people chosen for all requests');?></div>
					</div>
					<div class="form-check cb-sa-option" data-kind="you">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-you" value="you">
						<label class="form-check-label" for="cb-sa-picker-you"><?php echo KText::_('SETUP_ROLE_YOU', 'You');?></label>
						<div class="form-text cb-sa-option-hint cb-sa-picker-you-name"></div>
					</div>
					<div class="form-check cb-sa-option" data-kind="other">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-other" value="other">
						<label class="form-check-label" for="cb-sa-picker-other"><?php echo KText::_('SETUP_ROLE_SOMEBODY_ELSE', 'Somebody else');?></label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PICKER_OTHER_HINT', 'any account of your website');?></div>
					</div>
					<div class="form-check cb-sa-option" data-kind="keep">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-keep" value="keep">
						<label class="form-check-label" for="cb-sa-picker-keep"><?php echo KText::_('SETUP_ROLE_KEEP', 'Keep as it is');?></label>
						<div class="form-text cb-sa-option-hint cb-sa-picker-keep-names"></div>
					</div>
					<div class="form-check cb-sa-option" data-kind="nobody">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-nobody" value="nobody">
						<label class="form-check-label" for="cb-sa-picker-nobody"><?php echo KText::_('SETUP_ROLE_NOBODY', 'Nobody yet');?></label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PICKER_NOBODY_HINT_DECIDED', 'requests wait on the Approvals page – that counts as decided');?></div>
					</div>
					<div class="form-check cb-sa-option" data-kind="none">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-none" value="none">
						<label class="form-check-label" for="cb-sa-picker-none"><?php echo KText::_('SETUP_ROLE_RECOMMENDATIONS_EACH_GROUP', 'Each group gets its own');?></label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PICKER_EACH_GROUP_HINT', 'the people chosen for each group, without a supervisor');?></div>
					</div>
					<div class="form-check cb-sa-option" data-kind="later">
						<input class="form-check-input cb-sa-picker-kind" type="radio" name="cb-sa-picker-kind" id="cb-sa-picker-later" value="later">
						<label class="form-check-label" for="cb-sa-picker-later"><?php echo KText::_('SETUP_ROLE_LATER', 'Decide later');?></label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PICKER_LATER_HINT', 'the step stays open');?></div>
					</div>
				</div>
				<div class="cb-sa-picker-find" hidden>
					<div class="cb-sa-picker-chosen" hidden>
						<p class="cb-sa-picker-chosen-label" id="cb-sa-picker-chosen-label"><?php echo KText::_('SETUP_PICKER_CHOSEN', 'Chosen');?></p>
						<ul class="cb-sa-picker-chosen-list" aria-labelledby="cb-sa-picker-chosen-label" aria-live="polite"></ul>
					</div>
					<div class="cb-sa-picker-search-box">
						<span class="fa fa-search" aria-hidden="true"></span>
						<input type="search" class="form-control cb-sa-picker-search" aria-label="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>" autocomplete="off">
						<span class="cb-sa-picker-count" aria-live="polite"></span>
					</div>
					<ul class="cb-sa-picker-results" role="radiogroup" aria-label="<?php echo hsc(KText::_('SETUP_ROLE_SOMEBODY_ELSE', 'Somebody else'));?>"></ul>
				</div>
				<p class="cb-sa-picker-note" hidden></p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-picker-choose"><?php echo KText::_('SETUP_PICKER_CHOOSE', 'Choose');?></button>
			</div>
		</div>
	</div>
</div>
