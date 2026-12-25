<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The dialog with the filters no shortcut covers. The script goes to the list's address with them, so every
 * filter is in the address and a filtered list can be bookmarked.
 */
$isVendor = ($this->section === 'vendor');
$statuses = array('active' => KText::_('RECOMMENDATIONS_FILTER_ACTIVE', 'Needs action'));
foreach (array(ConfigboxRecommendationWorkflow::STATUS_REVIEW, ConfigboxRecommendationWorkflow::STATUS_OPEN, ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS, ConfigboxRecommendationWorkflow::STATUS_COMPLETED, ConfigboxRecommendationWorkflow::STATUS_DISMISSED) as $status) {
	$statuses[$status] = $this->statusLabels[$status];
}
$statuses['all'] = KText::_('RECOMMENDATIONS_FILTER_ALL', 'All');

$fields = array();
if (!$isVendor) {
	$audiences = $this->audienceLabels;
	unset($audiences[ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR]);
	$fields[] = array('f_audience', KText::_('RECOMMENDATIONS_FILTER_AUDIENCE', 'For'), array('' => KText::_('RECOMMENDATIONS_FILTER_AUDIENCE_ANY', 'Every group')) + $audiences, $this->filters['audience']);
	$fields[] = array('f_assignee', KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE', 'Who has it'), $this->assigneeChoices, $this->filters['assignee']);
	$fields[] = array('f_status', KText::_('RECOMMENDATIONS_FILTER_STATUS', 'Status'), $statuses, $this->filters['status']);
}
$fields[] = array('f_source', KText::_('RECOMMENDATIONS_FILTER_SOURCE', 'Written by'), array(
	'' => KText::_('RECOMMENDATIONS_FILTER_SOURCE_ANY', 'Anybody'),
	'ai' => KText::_('RECOMMENDATIONS_FILTER_SOURCE_AI', 'The conversation analysis'),
	'person' => KText::_('RECOMMENDATIONS_FILTER_SOURCE_PERSON', 'A person'),
), $this->filters['source']);
if ($this->isJournalUser) {
	$fields[] = array('filter_source', KText::_('RECOMMENDATIONS_FILTER_FROM', 'Came from'), $this->getSourceChoices(), $this->source);
}
?>
<div class="modal fade cbr-modal" id="cbr-filters" tabindex="-1" aria-labelledby="cbr-filters-title" aria-hidden="true">
	<div class="modal-dialog cbr-modal-narrow">
		<form class="modal-content" data-cbr-filters data-cbr-base-url="<?php echo hsc($this->getScreenUrl(array(), ''));?>">
			<?php if ($isVendor) { ?>
				<input type="hidden" name="section" value="vendor" />
				<input type="hidden" name="f_vendor" value="<?php echo ($this->filters['vendor'] !== 'all' && $this->filters['vendor'] !== ConfigboxRecommendationWorkflow::VENDOR_PENDING) ? hsc($this->filters['vendor']) : '';?>" />
			<?php } else { ?>
				<input type="hidden" name="f_overdue" value="<?php echo $this->filters['overdue'] ? '1' : '';?>" />
			<?php } ?>
			<div class="modal-header">
				<h2 class="modal-title" id="cbr-filters-title"><?php echo KText::_('RECOMMENDATIONS_FILTERS', 'Filters');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body cbr-form">
				<?php foreach ($fields as $field) { ?>
					<div>
						<label class="form-label" for="cbr-filter-<?php echo hsc($field[0]);?>"><?php echo hsc($field[1]);?></label>
						<select class="form-select<?php echo (count($field[2]) > 10) ? ' cb-list-filter' : '';?>" id="cbr-filter-<?php echo hsc($field[0]);?>" name="<?php echo hsc($field[0]);?>">
							<?php foreach ($field[2] as $value => $label) { ?>
								<option value="<?php echo hsc($value);?>"<?php echo ((string) $field[3] === (string) $value) ? ' selected' : '';?>><?php echo hsc($label);?></option>
							<?php } ?>
						</select>
					</div>
				<?php } ?>
			</div>
			<div class="modal-footer">
				<a class="btn btn-link cbr-button" href="<?php echo hsc($this->getScreenUrl(array('section' => $isVendor ? 'vendor' : ''), ''));?>"><?php echo KText::_('RECOMMENDATIONS_RESET', 'Reset');?></a>
				<?php echo $this->getBusyButton(KText::_('RECOMMENDATIONS_FILTER_APPLY', 'Show'), array('type' => 'submit', 'class' => 'btn btn-primary cbr-button'), '', KText::_('RECOMMENDATIONS_LOADING', 'Loading…'));?>
			</div>
		</form>
	</div>
</div>
