<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * Beside the text: who has it and by when, whether it is worth it, and its details.
 */
$rec = $this->detail;
$isVendor = ($rec->stakeholder === ConfigboxRecommendationWorkflow::AUDIENCE_VENDOR);
$overdue = ConfigboxRecommendationWorkflow::isOverdue($rec);
$name = ($rec->assigned_to_id !== null) ? (string) $rec->assigned_to_name : '';
$worth = $this->getGroupTexts()[$this->getWorthKey($rec)];
$isActive = $this->isActive($rec);
?>
<?php if (!$isVendor) { ?>
	<section class="cbr-side-block" data-cbr-assign-card>
		<h2 class="cbr-side-title"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE', 'Who has it');?></h2>
		<div class="cbr-who cbr-who--large">
			<span class="cbr-avatar<?php echo ($name === '') ? ' cbr-avatar--empty' : '';?>" aria-hidden="true"><?php echo hsc($this->getInitials($name));?></span>
			<span>
				<span class="cbr-who-name"><?php echo ($name !== '') ? hsc($name) : ($isActive ? KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE_NONE', 'Nobody yet') : KText::_('RECOMMENDATION_NOBODY', 'Nobody'));?></span>
				<?php if ($rec->deadline && $isActive) { ?>
					<span class="cbr-deadline<?php echo $overdue ? ' cbr-deadline--overdue' : '';?>"><?php echo hsc(sprintf($overdue ? KText::_('RECOMMENDATION_DEADLINE_WAS', 'Deadline was %s') : KText::_('RECOMMENDATION_DEADLINE_ON', 'Deadline %s'), $this->formatDate($rec->deadline)));?></span>
				<?php } ?>
			</span>
		</div>
		<?php if ($this->mayManage && $isActive) { ?>
			<button type="button" class="btn btn-outline-secondary cbr-button" data-cbr-assign-open data-cbr-dialog="#cbr-dialog-assign"><?php echo ($name !== '' || $rec->deadline) ? KText::_('RECOMMENDATION_ASSIGN_CHANGE', 'Change person or deadline') : KText::_('RECOMMENDATION_ASSIGN_OPEN', 'Hand it to somebody');?></button>
		<?php } ?>
	</section>
<?php } ?>

<?php if ($rec->effect && $rec->effort) { ?>
	<section class="cbr-side-block">
		<h2 class="cbr-side-title"><?php echo $isActive ? KText::_('RECOMMENDATION_WORTH', 'Is it worth it?') : KText::_('RECOMMENDATION_WORTH_DONE', 'Help and work');?></h2>
		<?php if ($isActive) { ?><strong class="cbr-worth" data-cbr-worth="<?php echo hsc($this->getWorthKey($rec));?>"><?php echo hsc($worth['title']);?></strong><?php } ?>
		<div class="cbr-row-meters"><?php $this->renderMeters($rec);?></div>
		<?php if ($isActive) { ?><p class="cbr-muted"><?php echo hsc($worth['hint']);?></p><?php } ?>
	</section>
<?php } ?>

<?php if ($isVendor && ($rec->vendor_review !== null || $rec->relay) && !$this->vendorPending) { ?>
	<section class="cbr-side-block" data-cbr-vendor-state>
		<h2 class="cbr-side-title"><?php echo KText::_('RECOMMENDATION_VENDOR_STATE_TITLE', 'The software vendor');?></h2>
		<p>
			<?php if ((string) $rec->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_DISMISSED) { ?>
				<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_STATE_KEPT', 'Kept back by %1$s on %2$s.'), $rec->vendor_reviewed_by_name, $this->formatTime($rec->vendor_reviewed_at)));?>
			<?php } elseif ((string) $rec->vendor_review === ConfigboxRecommendationWorkflow::VENDOR_SENT) { ?>
				<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_STATE_SENT_BY', 'Sent by %1$s on %2$s.'), $rec->vendor_reviewed_by_name, $this->formatTime($rec->vendor_reviewed_at)));?>
			<?php } elseif ($rec->relay && $rec->relay->sent_at) { ?>
				<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_STATE_SENT_AUTO', 'Sent automatically on %s.'), $this->formatTime($rec->relay->sent_at)));?>
			<?php } elseif ($rec->relay && $rec->relay->status === 'rejected') { ?>
				<?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_REJECTED', 'The software vendor did not take it: %s'), (string) $rec->relay->last_error));?>
			<?php } elseif ($this->relayOn) { ?>
				<?php echo KText::_('RECOMMENDATION_VENDOR_STATE_NEXT_RUN', 'Goes out automatically with the next analysis run.');?>
			<?php } ?>
		</p>
		<?php if ($rec->relay && $rec->relay->hub_id) { ?>
			<p class="cbr-muted"><?php echo hsc(sprintf(KText::_('RECOMMENDATION_VENDOR_HUB_NUMBER', 'Their number: %s'), (int) $rec->relay->hub_id));?></p>
		<?php } ?>
	</section>
<?php } ?>

<section class="cbr-side-block">
	<h2 class="cbr-side-title"><?php echo KText::_('RECOMMENDATION_DETAILS', 'Details');?></h2>
	<dl class="cbr-facts">
		<?php foreach ($this->getFacts($rec) as $label => $html) { ?>
			<dt><?php echo hsc($label);?></dt><dd><?php echo $html;?></dd>
		<?php } ?>
	</dl>
</section>

<?php if ($this->vendorPending) { ?>
	<section class="cbr-side-block">
		<h2 class="cbr-side-title"><?php echo KText::_('RECOMMENDATION_VENDOR_ALSO', 'What else goes with it');?></h2>
		<p class="cbr-muted"><?php echo KText::_('RECOMMENDATION_VENDOR_ALSO_TEXT', 'How often it came up, usage figures of your assistant, and a code that stands for your store. Never your licence key.');?></p>
	</section>
<?php } ?>
