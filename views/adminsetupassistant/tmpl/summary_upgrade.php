<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The end screen of an upgrader who came for what is new: "{store} is up to date with CBX x", how many of the new
 * things are set, then two columns - the new steps, and every other step still waiting (set up later, open,
 * missing something) with its Set up. Only the steps already set stay behind "Show everything"; their number is
 * the header's done count less the new ones done, so the two agree. The counts come from
 * ConfigboxSetupAssistant::getUpgradeProgress(), like the upgrade welcome's (data-new-open, data-can-wait on the
 * lead). See body_summary.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$new = $this->upgradeSteps;
$isDone = function ($step) { return $step['state']['state'] === ConfigboxSetupAssistant::STEP_DONE; };
// The counts: getUpgradeProgress(), the same source as the upgrade welcome's
$progress = $this->upgradeProgress;
$newDone = count($progress['newSet']);
$newOpen = count($progress['newOpen']);

// Everything else that is not done yet (set up later, open, missing something) - the Can wait list, each with Set up
$waitingOthers = array();
foreach ($progress['waiting'] as $key) {
	if (isset($this->steps[$key])) {
		$waitingOthers[$key] = $this->steps[$key];
	}
}
$canWait = count($waitingOthers);

// What "Show everything" lists: the steps set before
$alreadySteps = array();
foreach ($this->steps as $key => $listStep) {
	if ($listStep['type'] !== 'summary' && !isset($new[$key]) && $isDone($listStep)) {
		$alreadySteps[$key] = $listStep;
	}
}

// The steps set before: the header's "x of y done" less the new ones done - so the two always agree
$alreadySet = count($alreadySteps);

if ($newOpen === 0 && $canWait === 0) {
	$lead = sprintf(KText::_('SETUP_UPGRADE_LEAD_ALL', 'All %d new things are set.'), count($new));
}
else {
	$lead = sprintf(KText::_('SETUP_UPGRADE_LEAD_SET', '%1$d of the %2$d new things are set.'), $newDone, count($new)).' ';
	if ($newOpen && $canWait) {
		$lead .= sprintf(KText::_('SETUP_UPGRADE_LEAD_OPEN_WAIT', '%1$d still open, %2$d more can wait – the dashboard keeps them.'), $newOpen, $canWait);
	}
	elseif ($newOpen) {
		$lead .= sprintf(KText::_('SETUP_UPGRADE_LEAD_OPEN', '%d still open – the dashboard keeps them.'), $newOpen);
	}
	else {
		$lead .= sprintf(KText::_('SETUP_UPGRADE_LEAD_WAIT', '%d more can wait – the dashboard keeps them.'), $canWait);
	}
}
// The version stays with its name: "CBX 4.0.0" never breaks before the number
$upgradeTitle = sprintf(str_replace('{store}', $this->storeName, KText::_('SETUP_UPGRADE_TITLE', '{store} is up to date with CBX %s')), $this->cbxVersion);
$upgradeTitle = str_replace('CBX '.$this->cbxVersion, "CBX\u{00A0}".$this->cbxVersion, $upgradeTitle);
?>
<div class="cb-sa-completion-head">
	<span class="cb-sa-completion-mark is-ready" aria-hidden="true"><span class="fa fa-check"></span></span>
	<div class="cb-sa-completion-text">
		<p class="cb-sa-completion-title"><?php echo hsc($upgradeTitle);?></p>
		<p class="cb-sa-completion-lead" data-new-open="<?php echo $newOpen;?>" data-can-wait="<?php echo $canWait;?>"><?php echo hsc($lead);?></p>
	</div>
</div>

<div class="cb-sa-completion-lists">
	<section class="cb-sa-completion-list" data-list="new" aria-labelledby="cb-sa-list-new">
		<h3 class="cb-sa-completion-list-title" id="cb-sa-list-new"><?php echo hsc(sprintf(KText::_('SETUP_UPGRADE_NEW_LIST', 'New in CBX %s'), $this->cbxVersion));?> <span class="badge text-bg-success"><?php echo hsc(sprintf(KText::_('SETUP_COUNT_OF', '%1$d of %2$d'), $newDone, count($new)));?></span></h3>
		<ul class="cb-sa-summary">
			<?php foreach ($new as $listStep) { $this->listStep = $listStep; $this->renderView('summary_row'); } ?>
		</ul>
	</section>
	<?php if ($waitingOthers) { ?>
		<section class="cb-sa-completion-list" data-list="later" aria-labelledby="cb-sa-list-later">
			<h3 class="cb-sa-completion-list-title" id="cb-sa-list-later"><?php echo KText::_('SETUP_CAN_WAIT_TITLE', 'Can wait');?> <span class="badge text-bg-secondary"><?php echo count($waitingOthers);?></span></h3>
			<ul class="cb-sa-summary">
				<?php foreach ($waitingOthers as $listStep) { $this->listStep = $listStep; $this->renderView('summary_row'); } ?>
			</ul>
		</section>
	<?php } ?>
</div>

<?php if ($alreadySet) { ?>
	<p class="cb-sa-completion-note"><?php echo hsc(($alreadySet === 1) ? KText::_('SETUP_UPGRADE_NOT_REPEATED_ONE', 'The step that was already set is not repeated here – “Show everything” lists it.') : sprintf(KText::_('SETUP_UPGRADE_NOT_REPEATED', 'The %d steps that were already set are not repeated here – “Show everything” lists them.'), $alreadySet));?></p>
	<button type="button" class="cb-disclosure cb-sa-show-everything" aria-expanded="false" aria-controls="cb-sa-completion-all"><?php echo KText::_('SETUP_SHOW_EVERYTHING', 'Show everything');?></button>
	<div class="cb-sa-completion-all" id="cb-sa-completion-all" hidden>
		<section class="cb-sa-completion-list" data-list="done">
			<ul class="cb-sa-summary">
				<?php foreach ($alreadySteps as $listStep) { $this->listStep = $listStep; $this->renderView('summary_row'); } ?>
			</ul>
		</section>
	</div>
<?php } ?>
