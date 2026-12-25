<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The steps on the left, grouped by phase. The current phase is open, the others are collapsed with "x/y". Under
 * 900 px the list folds into a button that opens it (.cb-sa-progress.is-open - CSS, and configbox/setupAssistant).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<nav class="cb-sa-progress" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_PROGRESS_LABEL', 'Setup steps'));?>">

	<button type="button" class="btn btn-outline-secondary cb-sa-progress-toggle" aria-expanded="false" aria-controls="cb-sa-progress-phases">
		<span class="fa fa-list" aria-hidden="true"></span>
		<span class="cb-sa-progress-toggle-text"><?php echo hsc(sprintf(KText::_('SETUP_LIST_TOGGLE', 'Step %1$d of %2$d · all steps'), $this->position, count($this->steps)));?></span>
		<span class="fa fa-chevron-down cb-sa-progress-toggle-icon" aria-hidden="true"></span>
	</button>

	<div class="cb-sa-progress-phases" id="cb-sa-progress-phases">
		<?php foreach ($this->phases as $phaseKey => $phase) {
			$this->listPhase = array('key' => $phaseKey) + $phase;
			$this->renderView('step_list_phase');
		} ?>
		<?php if (isset($this->steps['summary'])) {
			$this->listStep = $this->steps['summary'];
			?>
			<ol class="cb-sa-steps cb-sa-steps--end">
				<?php $this->renderView('step_list_item'); ?>
			</ol>
		<?php } ?>
	</div>

</nav>
