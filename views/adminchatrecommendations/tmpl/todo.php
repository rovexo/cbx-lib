<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The tab "To do": having them worked on by the assistant, the shortcuts and the groups, and how the list
 * comes about.
 */
?>
<?php if ($this->isJournalUser && $this->scheduleWarning) { ?>
	<?php echo $this->scheduleStatusHtml;?>
<?php } ?>

<?php if ($this->isJournalUser && $this->pendingCount > 0) { ?>
	<?php $this->renderView('foldin');?>
<?php } ?>

<?php if ($this->assistantAvailable || $this->mcpUrl !== '' || $this->selectionActions) { ?>
	<div class="cbr-strip" data-cbr-strip>
		<?php $this->renderView(($this->assistantAvailable || $this->mcpUrl !== '') ? 'agent' : 'selectionhint');?>
		<?php $this->renderView('selection');?>
	</div>
<?php } ?>

<?php $this->renderView('pills');?>

<?php $this->renderView('list');?>

<footer class="cbr-foot">
	<p class="cbr-mode" data-cbr-mode="<?php echo $this->supervised ? 'supervised' : 'direct';?>">
		<?php if ($this->supervised) { ?>
			<?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_FOOT_SUPERVISED', 'New recommendations go to %s first.'), $this->supervisorName));?>
		<?php } else { ?>
			<?php echo KText::_('RECOMMENDATIONS_FOOT_DIRECT', 'New recommendations go straight to the people of each group.');?>
		<?php } ?>
		<?php if ($this->canEditSettings) { ?>
			<a href="<?php echo hsc($this->getSettingsUrl());?>"><?php echo KText::_('RECOMMENDATIONS_FOOT_CHANGE', 'Change who gets what');?></a>
		<?php } ?>
	</p>
	<?php if ($this->isJournalUser && !$this->scheduleWarning) { ?>
		<?php echo $this->scheduleStatusHtml;?>
	<?php } ?>
</footer>
