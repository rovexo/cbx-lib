<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * A recommendation of one's own (3.8.290). It gets the same fields the analysis fills - title, text,
 * group, payoff (effect and effort) and severity - plus what it is based on, and optionally who gets it
 * and by when. From then on it behaves exactly like one of the analysis.
 */

$isAdmin = ConfigboxRecommendationWorkflow::isAdmin() || ConfigboxRecommendationWorkflow::isSupervisor();
$ownAudiences = ConfigboxRecommendationWorkflow::getAudiencesOf($this->currentUserId);
$searchUrl = ConfigboxBackOfficeAccounts::getSearchUrl();
$scale = array(
	1 => KText::_('RECOMMENDATION_SCALE_1', '1 - very little'),
	2 => KText::_('RECOMMENDATION_SCALE_2', '2 - little'),
	3 => KText::_('RECOMMENDATION_SCALE_3', '3 - some'),
	4 => KText::_('RECOMMENDATION_SCALE_4', '4 - much'),
	5 => KText::_('RECOMMENDATION_SCALE_5', '5 - very much'),
);
?>
<div class="modal fade cbr-modal" id="cbr-create" tabindex="-1" aria-labelledby="cbr-create-title" aria-hidden="true" data-cbr-create>
	<div class="modal-dialog modal-lg modal-dialog-scrollable">
		<form class="modal-content" method="post" data-cbr-create-form novalidate>
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cbr-create-title"><?php echo KText::_('RECOMMENDATIONS_CREATE', 'Add a recommendation');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<p class="text-body-secondary"><?php echo KText::_('RECOMMENDATIONS_CREATE_INTRO', 'Something you learned yourself - from a call, an e-mail or a visit. It is listed and worked on like the recommendations from the conversations.');?></p>
				<p class="alert alert-danger" role="alert" data-cbr-create-error hidden></p>

				<div class="mb-3">
					<label class="form-label" for="cbr-create-title-input"><?php echo KText::_('RECOMMENDATION_FIELD_TITLE', 'Title');?> <span class="text-danger" aria-hidden="true">*</span></label>
					<input type="text" class="form-control" id="cbr-create-title-input" name="title" maxlength="255" required />
				</div>
				<div class="mb-3">
					<label class="form-label" for="cbr-create-body"><?php echo KText::_('RECOMMENDATION_FIELD_BODY', 'What it is about');?></label>
					<textarea class="form-control" id="cbr-create-body" name="body" rows="4"></textarea>
				</div>
				<div class="row g-3 mb-3">
					<div class="col-md-6">
						<label class="form-label" for="cbr-create-audience"><?php echo KText::_('RECOMMENDATION_FIELD_AUDIENCE', 'For');?> <span class="text-danger" aria-hidden="true">*</span></label>
						<select class="form-select" id="cbr-create-audience" name="stakeholder" required>
							<?php foreach ($this->audienceLabels as $key => $label) {
								if (!$isAdmin && !in_array($key, $ownAudiences, true)) {
									continue;
								} ?>
								<option value="<?php echo hsc($key);?>"><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
					</div>
					<div class="col-md-6">
						<label class="form-label" for="cbr-create-severity"><?php echo KText::_('RECOMMENDATION_FIELD_SEVERITY', 'How serious');?></label>
						<select class="form-select" id="cbr-create-severity" name="severity">
							<option value=""><?php echo KText::_('RECOMMENDATION_SEVERITY_NONE', 'Not said');?></option>
							<option value="low"><?php echo KText::_('low severity');?></option>
							<option value="medium"><?php echo KText::_('medium severity');?></option>
							<option value="high"><?php echo KText::_('high severity');?></option>
						</select>
					</div>
					<div class="col-md-6">
						<label class="form-label" for="cbr-create-effect"><?php echo KText::_('RECOMMENDATION_FIELD_EFFECT', 'How much it helps');?></label>
						<select class="form-select" id="cbr-create-effect" name="effect">
							<?php foreach ($scale as $value => $label) { ?>
								<option value="<?php echo $value;?>" <?php echo ($value === 3) ? 'selected' : '';?>><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
					</div>
					<div class="col-md-6">
						<label class="form-label" for="cbr-create-effort"><?php echo KText::_('RECOMMENDATION_FIELD_EFFORT', 'How much work it is');?></label>
						<select class="form-select" id="cbr-create-effort" name="effort">
							<?php foreach ($scale as $value => $label) { ?>
								<option value="<?php echo $value;?>" <?php echo ($value === 3) ? 'selected' : '';?>><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
						<div class="form-text"><?php echo KText::_('RECOMMENDATION_PAYOFF_HINT', 'The payoff - help divided by work - ranks it in the list.');?></div>
					</div>
				</div>
				<div class="mb-3 form-check">
					<input type="checkbox" class="form-check-input" id="cbr-create-blocks" name="blocks_purchase" value="1" />
					<label class="form-check-label" for="cbr-create-blocks"><?php echo KText::_('RECOMMENDATION_FIELD_BLOCKS', 'It keeps people from buying');?></label>
				</div>
				<div class="mb-3">
					<label class="form-label" for="cbr-create-evidence"><?php echo KText::_('RECOMMENDATION_FIELD_EVIDENCE_NOTES', 'What it is based on');?></label>
					<textarea class="form-control" id="cbr-create-evidence" name="evidence_notes" rows="3" placeholder="<?php echo hsc(KText::_('RECOMMENDATION_EVIDENCE_PLACEHOLDER', 'For example: three customers asked on the phone this month'));?>"></textarea>
				</div>
				<div class="row g-3">
					<div class="col-md-7">
						<label class="form-label" for="cbr-create-assignee"><?php echo KText::_('RECOMMENDATION_ASSIGN_TO', 'Hand it to');?></label>
						<select class="form-select" id="cbr-create-assignee" name="user_id" data-picker-search-url="<?php echo hsc($searchUrl);?>" data-picker-min-chars="0" placeholder="<?php echo hsc(KText::_('ACCOUNT_LIST_PICK', 'Type a name or e-mail address'));?>">
							<option value=""><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet');?></option>
						</select>
					</div>
					<div class="col-md-5">
						<label class="form-label" for="cbr-create-deadline"><?php echo KText::_('RECOMMENDATION_FIELD_DEADLINE', 'Deadline');?></label>
						<input type="date" class="form-control" id="cbr-create-deadline" name="deadline" />
					</div>
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('Cancel');?></button>
				<button type="submit" class="btn btn-primary" data-cbr-create-submit>
					<span class="cbr-idle"><?php echo KText::_('RECOMMENDATIONS_CREATE_SAVE', 'Add it');?></span>
					<span class="cbr-busy"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_SAVING', 'Saving…');?></span>
				</button>
			</div>
		</form>
	</div>
</div>
