<?php
defined('CB_VALID_ENTRY') or die();
/**
 * How far a language is. The script exchanges this part while texts come in.
 *
 * @var $this ConfigboxViewAdminlanguages
 */
$plan = $this->plan;
$byAgent = ($plan->translator === 'agent');
$look = $this->getLookCount($this->counts);
$name = KenedoLanguageHelper::getLabel($plan->to);
?>
<div class="cb-languages-status" data-languages-status data-state="<?php echo hsc($this->state);?>" data-translator="<?php echo hsc($plan->translator);?>">

	<?php if ($this->state === 'finished') { ?>
		<div class="alert alert-success" role="status">
			<p><strong><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_IS_READY', '%s is ready.'), $name));?></strong>
			<?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_TEXTS_DONE', '%s texts are translated.'), $this->formatNumber($this->getTranslatedCount($this->counts))));?>
			<?php if ($look > 0) { echo hsc(sprintf(KText::_('CBX_TRANSLATE_LOOK_FIRST', '%s are worth a look before customers see them.'), $this->formatNumber($look))); } ?></p>
			<div class="d-flex flex-wrap gap-2">
				<a class="btn btn-primary" href="<?php echo hsc($this->getUrl('review', $plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_CHECK_TEXTS', 'Check the texts'));?></a>
				<a class="btn btn-outline-secondary" href="<?php echo hsc($this->getUrl('switchon', $plan->to));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SWITCH_ON', 'Switch the language on'));?></a>
			</div>
		</div>
	<?php } else { ?>
		<?php if ($this->state === 'paused') { ?>
			<div class="alert alert-warning" role="status">
				<p><strong><?php echo hsc(KText::_('CBX_TRANSLATE_PAUSED', 'Paused'));?>.</strong> <?php echo hsc($plan->message);?> <?php echo hsc(KText::_('CBX_TRANSLATE_KEPT', 'What is translated is kept.'));?></p>
				<div class="d-flex flex-wrap gap-2">
					<button type="button" class="btn btn-primary" data-languages-task="resume"><?php echo hsc(KText::_('CBX_TRANSLATE_CONTINUE', 'Continue'));?></button>
					<?php if (!$byAgent) { ?><a class="btn btn-outline-secondary" href="<?php echo hsc($this->urlModel);?>"><?php echo hsc(KText::_('CBX_TRANSLATE_OPEN_AI_SETTINGS', 'Open the AI settings'));?></a><?php } ?>
				</div>
			</div>
		<?php } elseif ($this->state === 'working' && $plan->message !== '') { ?>
			<div class="alert alert-warning" role="status"><p class="mb-0"><?php echo hsc($plan->message);?></p></div>
		<?php } elseif ($this->state === 'waiting') { ?>
			<p role="status"><span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span> <strong><?php echo hsc(KText::_('CBX_TRANSLATE_WAITING_FOR_AGENT', 'Waiting for your agent.'));?></strong> <?php echo hsc(KText::_('CBX_TRANSLATE_WAITING_HINT', 'Send it the message. The first texts show up here within a minute or two.'));?></p>
		<?php } elseif ($byAgent && $this->agentIsQuiet) { ?>
			<div class="alert alert-warning" role="status">
				<p class="mb-0"><strong><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_AGENT_QUIET', 'The last texts came %s.'), $this->lastWorked));?></strong> <?php echo hsc(KText::_('CBX_TRANSLATE_AGENT_QUIET_HINT', 'Send the message again, and your agent goes on where it stopped. A limit of your subscription is a common reason.'));?></p>
			</div>
		<?php } ?>

		<div class="cb-languages-numbers">
			<strong><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_N_OF_N_TEXTS', '%1$s of %2$s texts'), $this->formatNumber($this->counts['total'] - $this->counts['open']), $this->formatNumber($this->counts['total'])));?></strong>
			<?php if ($this->lastWorked !== '' && !$this->agentIsQuiet) { ?><span class="text-muted"><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_LAST_TEXTS', 'Last texts %s'), $this->lastWorked));?></span><?php } ?>
		</div>
		<progress class="cb-languages-bar is-wide" max="100" value="<?php echo $this->percent;?>" aria-label="<?php echo hsc(KText::_('CBX_TRANSLATE_TEXTS_TRANSLATED', 'Texts translated'));?>"></progress>
		<?php if ($this->state === 'working') { ?>
			<p>
				<?php if ($byAgent) {
					echo hsc(KText::_('CBX_TRANSLATE_CLOSE_AGENT', 'You can close this page, but keep your agent open.'));
				} elseif ($this->runsByItself) {
					echo hsc(KText::_('CBX_TRANSLATE_CLOSE', 'You can close this page. The work goes on.'));
				} else { ?>
					<strong><?php echo hsc(KText::_('CBX_TRANSLATE_KEEP_OPEN', 'Keep this page open.'));?></strong>
					<?php echo hsc(KText::_('CBX_TRANSLATE_KEEP_OPEN_HINT', 'If you close it, the work pauses and continues when you come back.'));?>
					<a href="<?php echo hsc($this->urlJobs);?>"><?php echo hsc(KText::_('CBX_TRANSLATE_WITHOUT_PAGE', 'Let it run without the page'));?></a>
				<?php } ?>
				<?php if (!$this->isLive) { echo hsc(KText::_('CBX_TRANSLATE_HIDDEN', 'Your customers do not see the language yet.')); } ?>
			</p>
		<?php } ?>

		<table class="table align-middle cb-languages-rows">
			<thead><tr>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_WHAT', 'What'));?></th>
				<th scope="col"><?php echo hsc(KText::_('CBX_TRANSLATE_TRANSLATED', 'Translated'));?></th>
				<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('CBX_TRANSLATE_STATE', 'State'));?></span></th>
			</tr></thead>
			<tbody>
				<?php
				$labels = array('done' => KText::_('CBX_TRANSLATE_DONE', 'Done'), 'working' => KText::_('CBX_TRANSLATE_WORKING', 'Working'), 'waiting' => KText::_('CBX_TRANSLATE_WAITING', 'Waiting'));
				$colors = array('done' => 'is-ok', 'working' => 'is-run', 'waiting' => 'is-off');
				foreach ($this->rows as $row) { ?>
					<tr>
						<th scope="row"><?php echo hsc($row['title']);?></th>
						<td><?php echo hsc($this->formatShare($row['done'], $row['total']));?></td>
						<td class="text-end"><span class="cb-languages-badge <?php echo $colors[$row['state']];?>"><?php echo hsc($labels[$row['state']]);?></span></td>
					</tr>
				<?php } ?>
			</tbody>
		</table>
	<?php } ?>

	<?php if ($this->counts['failed'] > 0) { ?>
		<div class="alert alert-warning">
			<p><?php echo hsc(sprintf(KText::_('CBX_TRANSLATE_N_FAILED', '%s texts came back damaged several times, so they were left out. Your shop shows them in its main language.'), $this->formatNumber($this->counts['failed'])));?></p>
			<div class="d-flex flex-wrap gap-2">
				<button type="button" class="btn btn-outline-secondary" data-languages-task="retryFailed"><?php echo hsc(KText::_('CBX_TRANSLATE_TRY_AGAIN', 'Try them again'));?></button>
				<a class="btn btn-link" href="<?php echo hsc($this->getUrl('review', $plan->to, '&show=look'));?>"><?php echo hsc(KText::_('CBX_TRANSLATE_SHOW_THEM', 'Show them'));?></a>
			</div>
		</div>
	<?php } ?>
</div>
