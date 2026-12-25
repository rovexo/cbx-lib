<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * A recommendation of one's own. It gets the fields the analysis fills, plus what it is based on and the
 * fields a store added to recommendations; from then on it is worked on like any other. Saved by createAjax,
 * with what is wrong shown at the fields.
 */
$ownAudiences = ConfigboxRecommendationWorkflow::getAudiencesOf($this->currentUserId);
$required = KText::_('RECOMMENDATION_FIELD_MISSING', 'Fill this in.');
$scales = array(
	array('effect', KText::_('RECOMMENDATION_ASK_EFFECT', 'How much does it help?'), KText::_('RECOMMENDATION_ASK_EFFECT_HINT', '1 is very little, 5 is very much')),
	array('effort', KText::_('RECOMMENDATION_ASK_EFFORT', 'How much work is it?'), KText::_('RECOMMENDATION_ASK_EFFORT_HINT', 'Help and work together decide where it stands in the list.')),
);
?>
<div class="modal fade cbr-modal" id="cbr-create" tabindex="-1" aria-labelledby="cbr-create-title" aria-hidden="true" data-cbr-create>
	<div class="modal-dialog modal-dialog-scrollable cbr-modal-wide">
		<form class="modal-content" method="post" data-cbr-form="createAjax" data-cbr-create-form data-form-issues data-msg-required="<?php echo hsc($required);?>" novalidate>
			<div class="modal-header">
				<h2 class="modal-title" id="cbr-create-title"><?php echo KText::_('RECOMMENDATIONS_CREATE', 'Add a recommendation');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body cbr-form">
				<p class="cbr-muted"><?php echo KText::_('RECOMMENDATIONS_CREATE_LEAD', 'Something you learned yourself, from a call, an e-mail or a visit.');?></p>
				<p class="cbr-note cbr-note--danger" role="alert" data-form-issues-summary hidden></p>
				<div>
					<label class="form-label" for="cbr-create-title-input"><?php echo KText::_('RECOMMENDATION_FIELD_TITLE', 'Title');?></label>
					<input type="text" class="form-control" id="cbr-create-title-input" name="title" maxlength="255" required data-msg-required="<?php echo hsc(KText::_('RECOMMENDATION_CREATE_TITLE_MISSING', 'Give it a title.'));?>" />
				</div>
				<div>
					<label class="form-label" for="cbr-create-body"><?php echo KText::_('RECOMMENDATION_FIELD_BODY', 'What it is about');?></label>
					<textarea class="form-control" id="cbr-create-body" name="body" rows="3"></textarea>
				</div>
				<div>
					<label class="form-label" for="cbr-create-evidence"><?php echo KText::_('RECOMMENDATION_FIELD_EVIDENCE_NOTES', 'What it is based on');?></label>
					<textarea class="form-control" id="cbr-create-evidence" name="evidence_notes" rows="2" placeholder="<?php echo hsc(KText::_('RECOMMENDATION_EVIDENCE_PLACEHOLDER', 'For example: three customers asked on the phone this month'));?>"></textarea>
				</div>
				<div>
					<label class="form-label" for="cbr-create-audience"><?php echo KText::_('RECOMMENDATION_FIELD_AUDIENCE', 'For');?></label>
					<select class="form-select" id="cbr-create-audience" name="stakeholder" required>
						<?php foreach ($this->audienceLabels as $key => $label) {
							if (!$this->mayReview && !in_array($key, $ownAudiences, true)) {
								continue;
							} ?>
							<option value="<?php echo hsc($key);?>"><?php echo hsc($label);?></option>
						<?php } ?>
					</select>
				</div>
				<?php foreach ($scales as $scale) { ?>
					<fieldset class="cbr-scale">
						<legend class="form-label"><?php echo hsc($scale[1]);?></legend>
						<div class="cbr-scale-steps">
							<?php for ($i = 1; $i <= 5; $i++) { ?>
								<label class="cbr-choice"><input type="radio" class="form-check-input" name="<?php echo $scale[0];?>" value="<?php echo $i;?>"<?php echo ($i === 3) ? ' checked' : '';?> /> <?php echo $i;?></label>
							<?php } ?>
						</div>
						<p class="form-text"><?php echo hsc($scale[2]);?></p>
					</fieldset>
				<?php } ?>
				<div class="form-check">
					<input type="checkbox" class="form-check-input" id="cbr-create-blocks" name="blocks_purchase" value="1" />
					<label class="form-check-label" for="cbr-create-blocks"><?php echo KText::_('RECOMMENDATION_FIELD_BLOCKS', 'It keeps people from buying');?></label>
				</div>
				<?php foreach ($this->storeFields as $name => $property) { ?>
					<div class="cbr-store-field" data-cbr-store-field="<?php echo hsc($name);?>">
						<label class="form-label" for="<?php echo hsc($name);?>"><?php echo hsc($property->getPropertyDefinition('label', $name));?></label>
						<?php $property->setData((object) array('id' => 0, $name => $property->getPropertyDefinition('default', '')));?>
						<?php echo $property->getBodyAdmin();?>
					</div>
				<?php } ?>
				<details class="cbr-fold cbr-fold--plain" data-cbr-create-more>
					<summary><span class="fa fa-chevron-right cbr-chevron" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATIONS_CREATE_MORE', 'Person, deadline and how serious');?></summary>
					<div class="cbr-fold-body cbr-form">
						<div>
							<label class="form-label" for="cbr-create-assignee"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE', 'Who has it');?></label>
							<select class="form-select" id="cbr-create-assignee" name="user_id" data-picker-search-url="<?php echo hsc(ConfigboxBackOfficeAccounts::getSearchUrl());?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
								<option value=""><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet');?></option>
							</select>
						</div>
						<div>
							<label class="form-label" for="cbr-create-deadline"><?php echo KText::_('RECOMMENDATION_FIELD_DEADLINE', 'Deadline');?></label>
							<input type="date" class="form-control" id="cbr-create-deadline" name="deadline" />
						</div>
						<div>
							<label class="form-label" for="cbr-create-severity"><?php echo KText::_('RECOMMENDATION_FIELD_SEVERITY', 'How serious');?></label>
							<select class="form-select" id="cbr-create-severity" name="severity">
								<option value=""><?php echo KText::_('RECOMMENDATION_SEVERITY_NONE', 'Not said');?></option>
								<?php foreach (array('low', 'medium', 'high') as $severity) { ?>
									<option value="<?php echo $severity;?>"><?php echo hsc($this->getSeverityLabel($severity));?></option>
								<?php } ?>
							</select>
						</div>
					</div>
				</details>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary cbr-button" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
				<?php echo $this->getBusyButton(KText::_('RECOMMENDATIONS_CREATE_SAVE', 'Add it'), array('type' => 'submit', 'class' => 'btn btn-primary cbr-button', 'data-cbr-create-submit' => ''));?>
			</div>
		</form>
	</div>
</div>
