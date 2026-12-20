<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * One row of the list: the payoff on the left (what ranks it), the title with its status and the
 * marks that matter (group, overdue, came back, written by a person, the vendor), the newest visitor
 * quote, and on the right who has it, the deadline and how much evidence and notes it carries.
 * The whole row opens the detail.
 */

$item = $this->rowItem;
$pill = $this->getStatusPill($item->status);
$overdue = ConfigboxRecommendationWorkflow::isOverdue($item);
$ratioClass = $this->getRatioClass($item);
$assigneeName = ($item->assigned_to_id !== null && $item->assigned_to_name !== '') ? $item->assigned_to_name : '';
$initials = '';
if ($assigneeName !== '') {
	foreach (array_slice(preg_split('/\s+/u', trim($assigneeName)), 0, 2) as $part) {
		$initials .= mb_strtoupper(mb_substr($part, 0, 1));
	}
}
$isMine = ($item->assigned_to_id !== null && (int) $item->assigned_to_id === $this->currentUserId);
?>
<li class="cbr-row cbr-row--<?php echo hsc($item->status);?><?php echo $overdue ? ' cbr-row--overdue' : '';?>"
	id="cbr-rec-<?php echo (int) $item->id;?>"
	data-cbr-rec="<?php echo (int) $item->id;?>"
	data-cbr-status="<?php echo hsc($item->status);?>"
	data-cbr-audience="<?php echo hsc($item->stakeholder);?>"
	data-cbr-source="<?php echo ($item->created_by_id !== null) ? 'person' : 'ai';?>"
	data-cbr-assignee="<?php echo ($item->assigned_to_id !== null) ? (int) $item->assigned_to_id : 0;?>"
	data-cbr-ratio="<?php echo hsc(number_format((float) $item->ratio, 2, '.', ''));?>">
	<button type="button" class="cbr-row-open" data-cbr-open="<?php echo (int) $item->id;?>" aria-haspopup="dialog">

		<span class="cbr-payoff <?php echo hsc($ratioClass);?>" title="<?php echo hsc(KText::_('Effect: how much fixing this helps visitors (1-5). Effort: how much work it looks like (1-5). Payoff is effect divided by effort - what one unit of work buys. Higher = do first.'));?>">
			<span class="cbr-payoff-ratio"><?php echo hsc(ConfigboxCurrencyHelper::getFormattedDecimal($item->ratio, 1, false));?>&times;</span>
			<span class="cbr-payoff-label"><?php echo KText::_('payoff');?></span>
		</span>

		<span class="cbr-row-body">
			<span class="cbr-row-title"><?php echo hsc($item->title);?></span>
			<span class="cbr-row-chips">
				<span class="cadv-chip <?php echo hsc($pill['cssClass']);?> cbr-status-pill"><?php echo hsc($pill['label']);?></span>
				<?php if ($overdue) { ?>
					<span class="cadv-chip cadv-hue-error cbr-overdue-chip"><span class="fa fa-clock" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_OVERDUE', 'Overdue');?></span>
				<?php } ?>
				<span class="cadv-chip cadv-hue-neutral"><?php echo hsc(isset($this->audienceLabels[$item->stakeholder]) ? $this->audienceLabels[$item->stakeholder] : $item->stakeholder);?></span>
				<?php if ($item->created_by_id !== null) { ?>
					<span class="cadv-chip cadv-hue-explain" title="<?php echo hsc(KText::_('RECOMMENDATION_BY_PERSON_HINT', 'Written by a person, not by the conversation analysis'));?>"><span class="fa fa-user-pen" aria-hidden="true"></span> <?php echo hsc($item->created_by_name);?></span>
				<?php } elseif (isset($item->source) && $item->source === ConfigboxAgentJournalHelper::SOURCE_AGENT) { ?>
					<?php echo ConfigboxAgentJournalHelper::renderSourceBadge($item->source);?>
				<?php } ?>
				<?php if (!empty($item->reopened_at) && in_array($item->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true)) { ?>
					<span class="cadv-chip cadv-hue-error" title="<?php echo hsc(KText::_('RECOMMENDATION_CAME_BACK_HINT', 'It was completed, and visitors ran into it again.'));?>"><?php echo KText::_('RECOMMENDATION_CAME_BACK', 'Came back');?></span>
				<?php } ?>
				<?php if ($item->blocks_purchase == '1') { ?>
					<span class="cadv-chip cadv-severity-high"><?php echo KText::_('blocks purchases');?></span>
				<?php } ?>
				<?php if ($item->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR) { ?>
					<?php if (!$this->relayOn && (string) $item->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_PENDING && in_array($item->status, ConfigboxRecommendationWorkflow::ACTIVE_STATUSES, true)) { ?>
						<span class="cadv-chip cadv-hue-unfulfilled"><?php echo KText::_('RECOMMENDATION_VENDOR_WAITS', 'Waits for review before it goes to the vendor');?></span>
					<?php } elseif ((string) $item->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_SENT || ($item->relayed_at !== null && (string) $item->vendor_review !== ConfigboxRecommendationWorkflow::VENDOR_DISMISSED)) { ?>
						<span class="cadv-chip cadv-hue-analyzed"><span class="fa fa-paper-plane" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATION_VENDOR_SENT_CHIP', 'Sent to the software vendor');?></span>
					<?php } elseif ((string) $item->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_DISMISSED) { ?>
						<span class="cadv-chip cadv-hue-neutral"><?php echo KText::_('RECOMMENDATION_VENDOR_KEPT_CHIP', 'Kept from the software vendor');?></span>
					<?php } ?>
				<?php } ?>
			</span>
			<?php if (!empty($item->quote)) { ?>
				<span class="cbr-row-quote">&ldquo;<?php echo hsc(mb_strimwidth((string) $item->quote, 0, 160, '…'));?>&rdquo;</span>
			<?php } elseif (!empty($item->body)) { ?>
				<span class="cbr-row-quote cbr-row-quote--plain"><?php echo hsc(mb_strimwidth(trim(strip_tags((string) $item->body)), 0, 160, '…'));?></span>
			<?php } ?>
		</span>

		<span class="cbr-row-side">
			<span class="cbr-who<?php echo $isMine ? ' cbr-who--mine' : '';?>">
				<?php if ($assigneeName !== '') { ?>
					<span class="cbr-avatar" aria-hidden="true"><?php echo hsc($initials);?></span>
					<span class="cbr-who-name"><?php echo hsc($assigneeName);?><?php echo $isMine ? ' '.KText::_('(you)') : '';?></span>
				<?php } else { ?>
					<span class="cbr-avatar cbr-avatar--empty" aria-hidden="true"><span class="fa fa-user"></span></span>
					<span class="cbr-who-name text-body-secondary"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet');?></span>
				<?php } ?>
			</span>
			<?php if (!empty($item->deadline)) { ?>
				<span class="cbr-deadline<?php echo $overdue ? ' cbr-deadline--overdue' : '';?>">
					<span class="fa fa-calendar" aria-hidden="true"></span>
					<span class="visually-hidden"><?php echo KText::_('RECOMMENDATION_FIELD_DEADLINE', 'Deadline');?>:</span>
					<?php echo hsc($this->formatDate($item->deadline));?>
				</span>
			<?php } ?>
			<span class="cbr-counts">
				<span title="<?php echo hsc(KText::_('RECOMMENDATION_EVIDENCE_COUNT', 'Conversations behind it'));?>"><span class="fa fa-comments" aria-hidden="true"></span> <?php echo (int) $item->evidenceCount;?></span>
				<span title="<?php echo hsc(KText::_('RECOMMENDATION_NOTE_COUNT', 'Notes'));?>"><span class="fa fa-sticky-note" aria-hidden="true"></span> <?php echo (int) $item->noteCount;?></span>
			</span>
		</span>

		<span class="fa fa-chevron-right cbr-row-chevron" aria-hidden="true"></span>
	</button>
</li>
