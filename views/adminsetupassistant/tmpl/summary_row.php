<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One step on the end screen ($this->listStep): its mark, its title, one line of detail - what it has set when done
 * (ConfigboxSetupAssistant::getStepSummary()), "Set up later", "1 thing missing: …" or "Open" - and, while it is
 * not done, Set up or Finish (Set it up now for a required one; for a step missing what selling needs - the legal
 * texts, ConfigboxSetupAssistant::getSellingItems() - that thing first and its own fix label, "Write them", to the step).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$listStep = $this->listStep;
$state = $listStep['state'];
$isDone = ($state['state'] === ConfigboxSetupAssistant::STEP_DONE);
$selling = $isDone ? array() : ConfigboxSetupAssistant::getSellingItems($state['items']);

if ($isDone) {
	$detail = ConfigboxSetupAssistant::getStepSummary($listStep['key']);
	if ($detail === '') {
		$detail = KText::_('SETUP_STATE_DONE', 'Done');
	}
}
elseif ($state['state'] === ConfigboxSetupAssistant::STEP_SKIPPED && !$selling) {
	$detail = KText::_('SETUP_STATE_SKIPPED', 'Set up later');
}
elseif ($state['items']) {
	$firstItem = $selling ? reset($selling) : reset($state['items']);
	$first = ConfigboxSetupAssistant::inSentence(trim(strip_tags((string) $firstItem['title'])));
	$count = count($state['items']);
	$detail = ($count === 1) ? sprintf(KText::_('SETUP_MISSING_ONE_WHAT', '1 thing missing: %s'), $first) : sprintf(KText::_('SETUP_MISSING_MANY_WHAT', '%1$d things missing: %2$s, …'), $count, $first);
}
else {
	$detail = KText::_('SETUP_STATE_OPEN', 'Open');
}

$markClass = $isDone ? 'done' : (($state['state'] === ConfigboxSetupAssistant::STEP_SKIPPED) ? 'skipped' : ($state['items'] ? 'todo' : 'open'));
if (!$isDone && ($listStep['required'] || $selling)) {
	$markClass = 'required';
}
?>
<li data-step-key="<?php echo hsc($listStep['key']);?>" data-step-state="<?php echo hsc($state['state']);?>">
	<span class="cb-sa-steps-mark cb-sa-steps-mark--<?php echo hsc($markClass);?>" aria-hidden="true"><?php if ($isDone) { ?><span class="fa fa-check"></span><?php } elseif ($markClass === 'todo') { ?><span class="fa fa-exclamation"></span><?php } elseif ($markClass === 'skipped') { ?><span class="fa fa-forward"></span><?php } ?></span>
	<span class="cb-sa-summary-text">
		<a href="<?php echo hsc($listStep['url']);?>"><?php echo hsc($listStep['title']);?></a>
		<span class="cb-sa-summary-missing"><?php echo hsc($detail);?></span>
	</span>
	<?php if (!$isDone) { ?>
		<a class="btn btn-sm btn-outline-primary" href="<?php echo hsc($listStep['url']);?>"><?php
			if ($selling && trim((string) reset($selling)['fixLabel']) !== '') {
				echo hsc(reset($selling)['fixLabel']);
			}
			elseif ($listStep['required']) {
				echo KText::_('SETUP_SET_IT_UP_NOW', 'Set it up now');
			}
			else {
				echo ($state['state'] === ConfigboxSetupAssistant::STEP_TODO && $state['items']) ? KText::_('SETUP_FINISH', 'Finish') : KText::_('SETUP_SET_UP', 'Set up');
			}
		?><span class="visually-hidden"> – <?php echo hsc($listStep['title']);?></span></a>
	<?php } ?>
</li>
