<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One step in the list ($this->listStep): a state circle, the title and a line under it (Done, You are here, Open,
 * Set up later), "New" beside the title while a step that came with an update is not done, and the Required pill
 * while a required step is not done.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$listStep = $this->listStep;
$state = $listStep['state'];
$isCurrent = ($this->mode === 'step' && $listStep['key'] === $this->currentKey);
$line = $isCurrent ? KText::_('SETUP_LIST_HERE', 'You are here') : $state['badge'];
?>
<li class="cb-sa-steps-item<?php echo $isCurrent ? ' is-current' : '';?>" data-step-key="<?php echo hsc($listStep['key']);?>" data-step-state="<?php echo hsc($state['state']);?>" data-badge="<?php echo hsc($state['badgeType']);?>">
	<a class="cb-sa-steps-link" href="<?php echo hsc($listStep['url']);?>"<?php echo $isCurrent ? ' aria-current="step"' : '';?>>
		<span class="cb-sa-steps-mark cb-sa-steps-mark--<?php echo hsc($state['badgeType']);?>" aria-hidden="true">
			<?php if ($state['state'] === ConfigboxSetupAssistant::STEP_DONE) { ?><span class="fa fa-check"></span><?php } ?>
		</span>
		<span class="cb-sa-steps-text">
			<span class="cb-sa-steps-title"><?php echo hsc($listStep['title']);?><?php if (!empty($state['isNew'])) { ?> <span class="badge cb-sa-badge cb-sa-badge--new"><?php echo KText::_('SETUP_STATE_NEW', 'New');?></span><?php } ?></span>
			<span class="cb-sa-steps-state"><?php echo hsc($line);?></span>
		</span>
		<?php if ($listStep['required'] && $state['state'] !== ConfigboxSetupAssistant::STEP_DONE) { ?>
			<span class="badge rounded-pill cb-sa-pill-required"><?php echo KText::_('SETUP_STATE_REQUIRED', 'Required');?></span>
		<?php } ?>
	</a>
</li>
