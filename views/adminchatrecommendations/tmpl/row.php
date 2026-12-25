<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * One recommendation of the list ($this->rowItem): what it is, for whom, what stands out and a visitor's words;
 * how much it helps for how much work; and who has it - or, for the software vendor's, the way to its review.
 * The whole row opens its page.
 */
$item = $this->rowItem;
$id = (int) $item->id;
$isVendor = ($item->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR);
$overdue = ConfigboxRecommendationWorkflow::isOverdue($item);
$name = ($item->assigned_to_id !== null) ? (string) $item->assigned_to_name : '';
$selectable = $this->selectionActions && isset($this->selectableIds[$id]);

$facts = array();
if (!$isVendor) {
	$facts[] = isset($this->audienceLabels[$item->stakeholder]) ? $this->audienceLabels[$item->stakeholder] : $item->stakeholder;
}
if ($item->created_by_id !== null) {
	$facts[] = sprintf(KText::_('RECOMMENDATION_WRITTEN_BY', 'Written by %s'), $item->created_by_name);
}
if ($item->evidenceCount > 0) {
	$facts[] = ((int) $item->evidenceCount === 1) ? KText::_('RECOMMENDATION_CONVERSATION_ONE', '1 conversation') : sprintf(KText::_('RECOMMENDATION_CONVERSATIONS', '%s conversations'), (int) $item->evidenceCount);
}
if ($item->noteCount > 0) {
	$facts[] = ((int) $item->noteCount === 1) ? KText::_('RECOMMENDATION_NOTE_ONE', '1 note') : sprintf(KText::_('RECOMMENDATION_NOTES', '%s notes'), (int) $item->noteCount);
}
?>
<li class="cbr-row<?php echo $isVendor ? ' cbr-row--vendor' : '';?><?php echo ($isVendor && $this->selectionActions) ? ' cbr-row--selectable' : '';?><?php echo $overdue ? ' cbr-row--overdue' : '';?>"
	id="cbr-rec-<?php echo $id;?>"
	data-cbr-rec="<?php echo $id;?>"
	data-cbr-status="<?php echo hsc($item->status);?>"
	data-cbr-audience="<?php echo hsc($item->stakeholder);?>"
	data-cbr-source="<?php echo ($item->created_by_id !== null) ? 'person' : 'ai';?>"
	data-cbr-assignee="<?php echo ($item->assigned_to_id !== null) ? (int) $item->assigned_to_id : 0;?>"
	data-cbr-ratio="<?php echo hsc(number_format((float) $item->ratio, 2, '.', ''));?>">

	<span class="cbr-row-select">
		<?php if ($selectable) { ?>
			<label><input type="checkbox" class="form-check-input" value="<?php echo $id;?>" data-cbr-select aria-label="<?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_SELECT', 'Select: %s'), $item->title));?>" /></label>
		<?php } ?>
	</span>

	<div class="cbr-row-body">
		<a class="cbr-row-title" data-cbr-open="<?php echo $id;?>" href="<?php echo hsc($this->getRecommendationUrl($id));?>"><?php echo hsc($item->title);?></a>
		<div class="cbr-row-facts">
			<span><?php echo hsc(implode(' · ', $facts));?></span>
			<?php foreach ($this->getFlags($item) as $flag) { ?>
				<span class="cbr-flag cbr-flag--<?php echo hsc($flag['kind']);?>" data-cbr-flag="<?php echo hsc($flag['key']);?>"><span class="fa <?php echo hsc($flag['icon']);?>" aria-hidden="true"></span> <?php echo hsc($flag['label']);?></span>
			<?php } ?>
			<?php if (isset($item->source) && $item->created_by_id === null) { ?>
				<?php echo ConfigboxAgentJournalHelper::renderSourceBadge($item->source);?>
			<?php } ?>
		</div>
		<?php if (!empty($item->quote)) { ?>
			<p class="cbr-row-quote"><?php echo hsc(sprintf(KText::_('CHAT_JOURNAL_QUOTED', '“%s”'), mb_strimwidth((string) $item->quote, 0, 200, '…')));?></p>
		<?php } ?>
	</div>

	<div class="cbr-row-meters"><?php $this->renderMeters($item);?></div>

	<?php if ($isVendor) { ?>
		<div class="cbr-row-who">
			<?php if (ConfigboxRecommendationWorkflow::getVendorState($item) === ConfigboxRecommendationWorkflow::VENDOR_PENDING && !$this->relayOn) { ?>
				<span class="btn btn-outline-secondary cbr-button" aria-hidden="true"><?php echo KText::_('RECOMMENDATIONS_REVIEW', 'Review');?></span>
			<?php } elseif ($item->vendor_reviewed_at !== null) { ?>
				<span class="cbr-muted"><?php echo hsc($this->formatDate($item->vendor_reviewed_at));?></span>
			<?php } ?>
		</div>
	<?php } else { ?>
		<div class="cbr-row-who cbr-who">
			<span class="cbr-avatar<?php echo ($name === '') ? ' cbr-avatar--empty' : '';?>" aria-hidden="true"><?php echo hsc($this->getInitials($name));?></span>
			<span>
				<span class="cbr-who-name"><?php echo ($name !== '') ? hsc($name) : KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet');?></span>
				<?php if (!empty($item->deadline)) { ?>
					<span class="cbr-deadline<?php echo $overdue ? ' cbr-deadline--overdue' : '';?>"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_BY_DATE', 'by %s'), $this->formatDate($item->deadline)));?></span>
				<?php } ?>
			</span>
		</div>
		<span class="fa fa-chevron-right cbr-row-chevron" aria-hidden="true"></span>
	<?php } ?>
</li>
