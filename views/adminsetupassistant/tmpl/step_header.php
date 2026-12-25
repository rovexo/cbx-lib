<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The step's heading: "Phase · step n of m", the title with its state badge, and the one purpose line.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
$state = $step['state'];
$allPhases = ConfigboxSetupAssistant::getPhases();
$phase = isset($this->phases[$step['phase']]) ? $this->phases[$step['phase']] : (isset($allPhases[$step['phase']]) ? $allPhases[$step['phase']] : array('title' => '', 'icon' => 'fa-circle'));
?>
<header class="cb-sa-step-header">
	<p class="cb-sa-step-where">
		<span class="fa <?php echo hsc($phase['icon']);?>" aria-hidden="true"></span>
		<?php echo hsc($this->phaseStepNumber ? sprintf(KText::_('SETUP_STEP_WHERE', '%1$s · step %2$d of %3$d'), $phase['title'], $this->phaseStepNumber, $this->phaseStepCount) : $phase['title']);?>
	</p>
	<div class="cb-sa-step-titlebar">
		<h2 class="cb-sa-step-title" id="cb-sa-step-title" tabindex="-1"><?php echo hsc($step['title']);?></h2>
		<?php if ($step['type'] !== 'summary') { ?><span class="badge cb-sa-step-state cb-sa-badge cb-sa-badge--<?php echo hsc($state['badgeType']);?>" role="status" data-state="<?php echo hsc($state['state']);?>"><span class="cb-sa-step-state-text"><?php echo hsc($state['badge']);?></span></span><?php } ?>
	</div>
	<?php if ($step['intro'] !== '') { ?>
		<p class="cb-sa-step-intro"><?php echo hsc($step['intro']);?></p>
	<?php } ?>
</header>
