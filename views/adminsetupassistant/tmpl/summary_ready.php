<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The end screen, ready to sell: the big state with the counts, then what selling needs and what can wait side by
 * side, then the first product (summary_product). See body_summary.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$progress = $this->progress;
$canWait = count($this->laterSteps);
$neededDone = count(array_filter($this->neededSteps, function ($step) { return $step['state']['state'] === ConfigboxSetupAssistant::STEP_DONE; }));

if ($canWait === 0) {
	$lead = sprintf(KText::_('SETUP_READY_LEAD_ALL', 'Everything selling needs is set. All %d steps are done.'), $progress['total']);
}
else {
	$lead = sprintf(KText::_('SETUP_READY_LEAD', 'Everything selling needs is set. %1$d of %2$d steps done, %3$d can wait – the dashboard keeps them.'), $progress['done'], $progress['total'], $canWait);
}
?>
<div class="cb-sa-completion-head">
	<span class="cb-sa-completion-mark is-ready" aria-hidden="true"><span class="fa fa-check"></span></span>
	<div class="cb-sa-completion-text">
		<p class="cb-sa-completion-title"><?php echo hsc(str_replace('{store}', $this->storeName, KText::_('SETUP_READY_TITLE', '{store} is ready to sell')));?></p>
		<p class="cb-sa-completion-lead"><?php echo hsc($lead);?></p>
	</div>
</div>

<div class="cb-sa-completion-lists">
	<section class="cb-sa-completion-list" data-list="needed" aria-labelledby="cb-sa-list-needed">
		<h3 class="cb-sa-completion-list-title" id="cb-sa-list-needed"><?php echo KText::_('SETUP_NEEDED_TITLE', 'Needed for selling');?> <span class="badge text-bg-success"><?php echo hsc(sprintf(KText::_('SETUP_COUNT_OF', '%1$d of %2$d'), $neededDone, count($this->neededSteps)));?></span></h3>
		<ul class="cb-sa-summary">
			<?php foreach ($this->neededSteps as $listStep) { $this->listStep = $listStep; $this->renderView('summary_row'); } ?>
		</ul>
	</section>
	<?php if ($this->laterSteps) { ?>
		<section class="cb-sa-completion-list" data-list="later" aria-labelledby="cb-sa-list-later">
			<h3 class="cb-sa-completion-list-title" id="cb-sa-list-later"><?php echo KText::_('SETUP_CAN_WAIT_TITLE', 'Can wait');?> <span class="badge text-bg-secondary"><?php echo (int) $canWait;?></span></h3>
			<ul class="cb-sa-summary">
				<?php foreach ($this->laterSteps as $listStep) { $this->listStep = $listStep; $this->renderView('summary_row'); } ?>
			</ul>
		</section>
	<?php } ?>
</div>

<?php $this->renderView('summary_product');?>
