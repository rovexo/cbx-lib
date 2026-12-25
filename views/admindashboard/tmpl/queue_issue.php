<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The detail of a health row ($this->queueDetail: severity critical|warning|tip, issue): the problem (for a tip: the
 * prospect), its items, the solution, who can fix it, and the "Is fixed" button of a file structure warning.
 *
 * Hooks: .cb-dash-issue-details, .cb-dash-issue-problem, .cb-dash-issue-solution, .cb-dash-issue-access,
 * .trigger-remove-file-structure-warning.
 *
 * @var $this ConfigboxViewAdmindashboard
 */
$severity = $this->queueDetail->severity;
$issue = $this->queueDetail->issue;
?>
<div class="cb-dash-issue-details">
	<?php if ($severity === 'tip') { ?>
		<h5><?php echo KText::_('Prospect');?></h5>
		<div class="cb-dash-tip-prospect"><?php echo hsc($issue->prospect);?></div>
	<?php } else { ?>
		<h5><?php echo KText::_('Problem');?></h5>
		<?php // A critical issue's problem and solution are the model's own HTML ?>
		<div class="cb-dash-issue-problem"><?php echo ($severity === 'critical') ? $issue->problem : hsc($issue->problem);?></div>
	<?php } ?>
	<?php if (!empty($issue->problemItems)) { ?>
		<ul class="cb-dash-issue-items">
			<?php foreach ($issue->problemItems as $itemKey => $problemItem) { ?>
				<li data-issue-item="<?php echo hsc($itemKey);?>"><strong><?php echo hsc($problemItem['label']);?></strong> - <?php echo hsc($problemItem['text']);?></li>
			<?php } ?>
		</ul>
	<?php } ?>
	<h5><?php echo KText::_('Solution');?></h5>
	<div class="<?php echo ($severity === 'tip') ? 'cb-dash-tip-solution' : 'cb-dash-issue-solution';?>"><?php echo ($severity === 'critical') ? $issue->solution : hsc($issue->solution);?></div>
	<h5><?php echo ($severity === 'tip') ? KText::_('Who can set it up') : KText::_('Who can fix it');?></h5>
	<div class="cb-dash-issue-access"><?php echo hsc($issue->access);?></div>
	<?php if (!empty($issue->isStructureFail)) { ?>
		<button type="button" class="btn btn-sm btn-primary trigger-remove-file-structure-warning"><?php echo KText::_('Is fixed');?></button>
	<?php } ?>
</div>
