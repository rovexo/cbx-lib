<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The phases on top: one card each, with its icon, name, "x of y done" and a bar per step (done, set up later, the
 * current one). The phase holding the end ("Ready to sell", endStep) counts it, done only while the store can sell.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$currentPhase = ($this->mode === 'step') ? $this->step['phase'] : '';
?>
<nav class="cb-sa-phases" aria-label="<?php echo hsc(KText::_('SETUP_PHASES_LABEL', 'Phases of the setup'));?>">
	<ol class="cb-sa-phases-list">
		<?php foreach ($this->phases as $phaseKey => $phase) {
			$firstUrl = $this->steps[$phase['steps'][0]]['url'];
			?>
			<li class="cb-sa-phase<?php echo ($phaseKey === $currentPhase) ? ' is-current' : '';?><?php echo ($phase['done'] === $phase['total']) ? ' is-done' : '';?>" data-phase="<?php echo hsc($phaseKey);?>">
				<a class="cb-sa-phase-link" href="<?php echo hsc($firstUrl);?>"<?php echo ($phaseKey === $currentPhase) ? ' aria-current="step"' : '';?>>
					<span class="cb-sa-phase-head">
						<span class="fa <?php echo hsc($phase['icon']);?> cb-sa-phase-icon" aria-hidden="true"></span>
						<span class="cb-sa-phase-title"><?php echo hsc($phase['title']);?></span>
					</span>
					<span class="cb-sa-phase-count"><?php echo hsc(sprintf(KText::_('SETUP_PHASE_DONE', '%1$d of %2$d done'), $phase['done'], $phase['total']));?></span>
					<span class="cb-sa-phase-bars" aria-hidden="true">
						<?php foreach ($phase['steps'] as $stepKey) {
							$barState = $this->steps[$stepKey]['state']['state'];
							$isHere = ($this->mode === 'step' && $stepKey === $this->currentKey);
							?>
							<span class="cb-sa-phase-bar cb-sa-phase-bar--<?php echo hsc($isHere ? 'current' : $barState);?>"></span>
						<?php } ?>
						<?php if ($phase['endStep'] !== '') {
							// The end: done while the store can sell
							$isHere = ($this->mode === 'step' && $phase['endStep'] === $this->currentKey);
							$barState = !empty($this->progress['readyToSell']) ? ConfigboxSetupAssistant::STEP_DONE : ConfigboxSetupAssistant::STEP_REVIEW;
							?>
							<span class="cb-sa-phase-bar cb-sa-phase-bar--<?php echo hsc($isHere ? 'current' : $barState);?>"></span>
						<?php } ?>
					</span>
				</a>
			</li>
		<?php } ?>
	</ol>
</nav>
