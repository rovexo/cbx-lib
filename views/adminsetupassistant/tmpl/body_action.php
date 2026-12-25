<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A step whose work is one task of the dashboard (the menu items): the button while its checklist item is open.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
$state = $step['state'];
$taskItem = null;
foreach ($state['items'] as $item) {
	if ($item['fixTask'] === $step['task']) {
		$taskItem = $item;
	}
}
?>
<?php if ($taskItem) { ?>
	<?php if ($this->mayAct) { ?>
		<button type="button" class="btn btn-primary cb-sa-run-task" data-task="<?php echo hsc($step['task']);?>">
			<span class="cb-sa-idle"><?php echo hsc($taskItem['fixLabel'] !== '' ? $taskItem['fixLabel'] : $step['taskLabel']);?></span>
			<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_CHECK_WORKING', 'Working…');?></span>
		</button>
	<?php } ?>
<?php } elseif (!$state['items']) { ?>
	<p class="cb-sa-allclear"><span class="fa fa-check-circle" aria-hidden="true"></span> <?php echo KText::_('SETUP_ASSISTANT_NOTHING_MISSING', 'Nothing is missing here.');?></p>
<?php } ?>
