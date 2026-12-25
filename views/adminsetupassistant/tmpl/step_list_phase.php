<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One phase in the list of steps ($this->listPhase): a heading that opens and closes it, and its steps.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$phase = $this->listPhase;
$isOpen = ($this->mode === 'step' && $phase['key'] === $this->step['phase']);
$listId = 'cb-sa-phase-steps-'.$phase['key'];
?>
<div class="cb-sa-list-phase<?php echo $isOpen ? ' is-open' : '';?>" data-phase="<?php echo hsc($phase['key']);?>">
	<button type="button" class="cb-disclosure cb-sa-list-phase-toggle" aria-expanded="<?php echo $isOpen ? 'true' : 'false';?>" aria-controls="<?php echo hsc($listId);?>">
		<span class="cb-sa-list-phase-title"><?php echo hsc($phase['title']);?></span>
		<span class="cb-sa-list-phase-count"><?php echo (int) $phase['done'];?>/<?php echo (int) $phase['total'];?></span>
	</button>
	<ol class="cb-sa-steps" id="<?php echo hsc($listId);?>"<?php echo $isOpen ? '' : ' hidden';?>>
		<?php foreach ($phase['steps'] as $stepKey) {
			$this->listStep = $this->steps[$stepKey];
			$this->renderView('step_list_item');
		} ?>
	</ol>
</div>
