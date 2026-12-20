<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The head of the Recommendations screen, in one card:
 *
 *   - Waiting for you: the shortcuts into the list (what is ready for review, handed to you, new, past the
 *     deadline, for the software vendor) - for who reads the journal with the number of all that waits;
 *   - Last 30 days (journal readers): new, completed, came back, and the two sections under the list;
 *   - the footer: who the recommendations go through, and folding analysed conversations in.
 *
 * The scheduled analysis' notice comes first, above the card. Hooks: [data-cadv-band] (the figures),
 * [data-cbr-callout], .cbr-mode, .cadv-reconcile-bar.
 *
 * @var ConfigboxViewAdminchatrecommendations $this
 */
$summary = $this->summary;
$settingsUrl = $this->getSettingsUrl();

// What waits for YOU - the shortcuts into the list. Zero is no news and is not shown.
	$callouts = array();
	if ($summary['review'] > 0) {
		$callouts[] = array('review', 'cadv-hue-wish', sprintf(KText::_('RECOMMENDATIONS_CALLOUT_REVIEW', '%s ready for your review'), $summary['review']), $this->getFilterQuery(array('f_status' => ConfigboxRecommendationWorkflow::STATUS_REVIEW, 'f_assignee' => '', 'f_overdue' => '', 'f_vendor' => '')));
	}
	$mine = array_sum($summary['mine']);
	if ($mine > 0) {
		$callouts[] = array('mine', 'cadv-hue-explain', sprintf(KText::_('RECOMMENDATIONS_CALLOUT_MINE', '%s handed to you'), $mine), $this->getFilterQuery(array('f_status' => '', 'f_assignee' => 'me', 'f_overdue' => '', 'f_vendor' => '')));
	}
	if ($summary['newForSupervisor'] > 0 || $summary['audience'] > 0) {
		$callouts[] = array('new', 'cadv-hue-analyzed', sprintf(KText::_('RECOMMENDATIONS_CALLOUT_NEW', '%s new, nobody has them yet'), $summary['newForSupervisor'] + $summary['audience']), $this->getFilterQuery(array('f_status' => ConfigboxRecommendationWorkflow::STATUS_OPEN, 'f_assignee' => 'none', 'f_overdue' => '', 'f_vendor' => '')));
	}
	$overdue = max($summary['overdueAll'], $summary['overdueMine']);
	if ($overdue > 0) {
		$callouts[] = array('overdue', 'cadv-hue-error', sprintf(KText::_('RECOMMENDATIONS_CALLOUT_OVERDUE', '%s past the deadline'), $overdue), $this->getFilterQuery(array('f_status' => '', 'f_assignee' => '', 'f_overdue' => '1', 'f_vendor' => '')));
	}
	if ($summary['vendorPending'] > 0 && !$this->relayOn) {
		$callouts[] = array('vendor', 'cadv-hue-unfulfilled', sprintf(KText::_('RECOMMENDATIONS_CALLOUT_VENDOR', '%s for the software vendor wait for your review'), $summary['vendorPending']), $this->getFilterQuery(array('f_status' => '', 'f_audience' => '', 'f_assignee' => '', 'f_overdue' => '', 'f_vendor' => ConfigboxRecommendationWorkflow::VENDOR_PENDING)));
	}
?>
<?php if ($this->isJournalUser) { ?>
	<?php echo $this->scheduleStatusHtml;?>
<?php } ?>

<section class="cbr-overview" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_OVERVIEW_LABEL', 'Overview'));?>"<?php echo $this->isJournalUser ? ' data-cadv-band' : '';?>>

	<div class="cbr-overview-grid">

		<div class="cbr-overview-block cbr-overview-waiting">
			<h2 class="cbr-overview-title"><?php echo KText::_('RECOMMENDATIONS_CALLOUTS_LABEL', 'Waiting for you');?></h2>

			<?php if ($this->isJournalUser) { ?>
				<div class="cadv-band-waiting">
					<span class="cadv-band-number"><?php echo (int) $this->waitingCount;?></span>
					<span class="cadv-band-label"><?php echo KText::_('CHAT_RECOMMENDATIONS_BAND_WAITING', 'waiting for someone to act');?></span>
				</div>
			<?php } ?>

			<?php if ($callouts) { ?>
				<div class="cbr-callouts" role="group" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CALLOUTS_LABEL', 'Waiting for you'));?>">
					<?php foreach ($callouts as $callout) { ?>
						<a class="cbr-callout <?php echo hsc($callout[1]);?>" data-cbr-callout="<?php echo hsc($callout[0]);?>" href="<?php echo hsc($this->getScreenUrl($callout[3]));?>">
							<span><?php echo hsc($callout[2]);?></span>
							<span class="fa fa-arrow-right" aria-hidden="true"></span>
						</a>
					<?php } ?>
				</div>
			<?php } else { ?>
				<p class="cbr-overview-none text-body-secondary"><?php echo KText::_('RECOMMENDATIONS_CALLOUTS_NONE', 'Nothing waits for you right now.');?></p>
			<?php } ?>
		</div>

		<?php if ($this->isJournalUser) {
			$movement = array(
				array('new',       KText::_('CHAT_RECOMMENDATIONS_BAND_NEW', 'New'),                (int) $this->digest['newCount'],       'cadv-hue-wish'),
				array('resolved',  KText::_('CHAT_RECOMMENDATIONS_BAND_COMPLETED', 'Completed'),    (int) $this->digest['doneCount'],      'cadv-hue-selection'),
				array('regressed', KText::_('CHAT_RECOMMENDATIONS_BAND_REGRESSED', 'Came back'),    (int) $this->digest['regressedCount'], 'cadv-hue-error'),
			);
			?>
			<div class="cbr-overview-block cbr-overview-recent">
				<h2 class="cbr-overview-title"><?php echo KText::_('Last 30 days');?></h2>
				<div class="cadv-band-movement" role="group" aria-label="<?php echo hsc(KText::_('Last 30 days'));?>">
					<?php foreach ($movement as $figure) { ?>
						<div class="cadv-stat-card <?php echo ($figure[2] === 0) ? 'cadv-stat-zero' : hsc($figure[3]);?>" data-cadv-band-figure="<?php echo hsc($figure[0]);?>">
							<span class="cadv-stat-number"><?php echo $figure[2];?></span>
							<span class="cadv-stat-label"><?php echo hsc($figure[1]);?></span>
						</div>
					<?php } ?>
				</div>
				<div class="cadv-band-more">
					<a href="#cadv-section-assistant" data-cadv-open-section="assistant"><?php echo KText::_('How the assistant is doing');?></a>
					<a href="#cadv-section-demand" data-cadv-open-section="demand"><?php echo KText::_('What visitors asked for and did not get');?></a>
				</div>
			</div>
		<?php } ?>

	</div>

	<div class="cbr-overview-footer">

		<?php // Who it goes through - in a sentence, with the way to change it. ?>
		<div class="cbr-mode" data-cbr-mode="<?php echo $this->supervised ? 'supervised' : 'direct';?>">
			<span class="fa <?php echo $this->supervised ? 'fa-user-tie' : 'fa-users';?> cbr-mode-icon" aria-hidden="true"></span>
			<span class="cbr-mode-text">
				<?php if ($this->supervised) { ?>
					<?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_MODE_SUPERVISED', 'Every new recommendation goes to %s, who hands it out and completes it.'), $this->supervisorName));?>
				<?php } else { ?>
					<?php echo KText::_('RECOMMENDATIONS_MODE_DIRECT', 'Each group\'s people get their recommendations directly - they take them, work on them and complete them.');?>
				<?php } ?>
			</span>
			<?php if ($this->canEditSettings) { ?>
				<a class="cbr-mode-link" href="<?php echo hsc($settingsUrl);?>"><?php echo KText::_('RECOMMENDATIONS_MODE_CHANGE', 'Who gets what');?></a>
			<?php } ?>
		</div>

		<?php if ($this->isJournalUser) { ?>
			<div class="cadv-reconcile-bar">
				<span class="cadv-reconcile-note cadv-muted" data-cadv-pending="<?php echo (int) $this->pendingCount;?>">
					<?php echo ($this->pendingCount > 0) ? hsc(KText::sprintf('%s analysed conversation(s) not folded in yet.', $this->pendingCount)) : KText::_('Everything analysed is folded in.');?>
				</span>
				<?php if ($this->canCompose) { ?>
					<button type="button" class="cadv-button-quiet cadv-reconcile-button" data-cadv-reconcile <?php echo ($this->pendingCount === 0) ? 'disabled' : '';?>>
						<span class="cadv-reconcile-idle"><?php echo KText::_('Fold them in now');?></span>
						<span class="cadv-reconcile-busy"><?php echo KText::_('Working…');?></span>
					</button>
				<?php } ?>
				<span class="cadv-reconcile-error cadv-draft-error" role="status"></span>
			</div>
		<?php } ?>

	</div>

</section>
