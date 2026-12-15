<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatrecommendations $this */

/*
 * The recommendations as work (3.8.290): who it goes through, what waits for you, the filters, the
 * list (row.php), and the dialog the detail opens in (detail.php, loaded on click). For who reads the
 * journal also the band of figures, folding in, and the sections under the list.
 */

$statusFilters = array(
	'active' => KText::_('RECOMMENDATIONS_FILTER_ACTIVE', 'Needs action'),
	ConfigboxRecommendationWorkflow::STATUS_REVIEW => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_REVIEW],
	ConfigboxRecommendationWorkflow::STATUS_OPEN => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_OPEN],
	ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_IN_PROGRESS],
	ConfigboxRecommendationWorkflow::STATUS_COMPLETED => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_COMPLETED],
	ConfigboxRecommendationWorkflow::STATUS_DISMISSED => $this->statusLabels[ConfigboxRecommendationWorkflow::STATUS_DISMISSED],
	'all' => KText::_('RECOMMENDATIONS_FILTER_ALL', 'All'),
);
$summary = $this->summary;
$settingsUrl = $this->getSettingsUrl();
$filtersInUse = ($this->filters['audience'] !== '' || $this->filters['assignee'] !== '' || $this->filters['overdue'] || $this->filters['source'] !== '' || $this->filters['vendor'] !== '');
?>
<?php // The generated attributes carry the init calls that load configbox/adminChatRecommendations. ?>
<div <?php echo $this->getViewAttributes();?>
	data-cadv-open-rec="<?php echo (int) $this->openRecId;?>"
	data-text-loading="<?php echo hsc(KText::_('RECOMMENDATIONS_LOADING', 'Loading…'));?>">

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->pageTitle);?></h1>
		<?php if ($this->mayCreate) { ?>
			<div class="cb-toolbar-buttons">
				<button type="button" class="btn btn-primary btn-sm cbr-create-open" data-cbr-create-open>
					<span class="fa fa-plus" aria-hidden="true"></span> <?php echo KText::_('RECOMMENDATIONS_CREATE', 'Add a recommendation');?>
				</button>
			</div>
		<?php } ?>
	</div>

	<div class="cb-after-title">
		<p class="text-body-secondary cadv-page-intro"><?php echo KText::_('RECOMMENDATIONS_INTRO', 'What the conversations with the AI assistant say your store should do, and who is doing it. Each entry shows the visitors\' own words behind it, its payoff (how much it helps for the work it takes), who has it, its deadline and the notes of the people working on it.');?></p>
	</div>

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

	<?php // What waits for YOU - the shortcuts into the list. Zero is no news and is not shown. ?>
	<?php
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
	<?php if ($callouts) { ?>
		<div class="cbr-callouts" role="group" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CALLOUTS_LABEL', 'Waiting for you'));?>">
			<?php foreach ($callouts as $callout) { ?>
				<a class="cbr-callout <?php echo hsc($callout[1]);?>" data-cbr-callout="<?php echo hsc($callout[0]);?>" href="<?php echo hsc($this->getScreenUrl($callout[3]));?>">
					<span><?php echo hsc($callout[2]);?></span>
					<span class="fa fa-arrow-right" aria-hidden="true"></span>
				</a>
			<?php } ?>
		</div>
	<?php } ?>

	<?php if ($this->isJournalUser) { ?>

		<?php echo $this->sourceSwitchHtml;?>

		<?php echo $this->scheduleStatusHtml;?>

		<?php // THE BAND: how much is waiting, and how the list moved lately. ?>
		<div class="cadv-band" data-cadv-band>
			<div class="cadv-band-waiting">
				<span class="cadv-band-number"><?php echo (int) $this->waitingCount;?></span>
				<span class="cadv-band-label"><?php echo KText::_('CHAT_RECOMMENDATIONS_BAND_WAITING', 'waiting for someone to act');?></span>
			</div>
			<?php
			$movement = array(
				array('new',       KText::_('CHAT_RECOMMENDATIONS_BAND_NEW', 'New'),                (int) $this->digest['newCount'],       'cadv-hue-wish'),
				array('resolved',  KText::_('CHAT_RECOMMENDATIONS_BAND_COMPLETED', 'Completed'),    (int) $this->digest['doneCount'],      'cadv-hue-selection'),
				array('regressed', KText::_('CHAT_RECOMMENDATIONS_BAND_REGRESSED', 'Came back'),    (int) $this->digest['regressedCount'], 'cadv-hue-error'),
			);
			?>
			<div class="cadv-band-movement" role="group" aria-label="<?php echo hsc(KText::_('Last 30 days'));?>">
				<span class="cadv-band-caption"><?php echo KText::_('Last 30 days');?></span>
				<?php foreach ($movement as $figure) { ?>
					<div class="cadv-stat-card <?php echo ($figure[2] === 0) ? 'cadv-stat-zero' : hsc($figure[3]);?>" data-cadv-band-figure="<?php echo hsc($figure[0]);?>">
						<span class="cadv-stat-number"><?php echo $figure[2];?></span>
						<span class="cadv-stat-label"><?php echo hsc($figure[1]);?></span>
					</div>
				<?php } ?>
			</div>
			<span class="cadv-band-more">
				<a href="#cadv-section-assistant" data-cadv-open-section="assistant"><?php echo KText::_('How the assistant is doing');?></a>
				<a href="#cadv-section-demand" data-cadv-open-section="demand"><?php echo KText::_('What visitors asked for and did not get');?></a>
			</span>
		</div>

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

	<?php // THE FILTERS - a plain GET form: every filter is in the address, so a filtered list can be
	      // bookmarked and the e-mails' links land on what they mean. ?>
	<?php // The script goes to the screen's own routed address plus the fields (a GET form would drop the
	      // query an address carries on WordPress and Magento); the form itself is the no-script way. ?>
	<form class="cbr-filters" method="get" action="<?php echo hsc(KLink::getRoute('index.php', false));?>" data-cbr-filters data-cbr-base-url="<?php echo hsc($this->getScreenUrl());?>">
		<input type="hidden" name="option" value="com_configbox" />
		<input type="hidden" name="controller" value="adminchatrecommendations" />
		<?php if ($this->source !== ConfigboxAgentJournalHelper::SOURCE_BOTH) { ?>
			<input type="hidden" name="filter_source" value="<?php echo hsc($this->source);?>" />
		<?php } ?>

		<div class="cbr-status-tabs" role="radiogroup" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_FILTER_STATUS', 'Status'));?>">
			<?php foreach ($statusFilters as $value => $label) { ?>
				<label class="cbr-status-tab<?php echo ($this->filters['status'] === $value) ? ' cbr-status-tab--active' : '';?>">
					<input type="radio" name="f_status" value="<?php echo hsc($value);?>" <?php echo ($this->filters['status'] === $value) ? 'checked' : '';?> data-cbr-autosubmit />
					<span><?php echo hsc($label);?></span>
				</label>
			<?php } ?>
		</div>

		<div class="cbr-filter-row">
			<label class="cbr-filter">
				<span class="cbr-filter-label"><?php echo KText::_('RECOMMENDATIONS_FILTER_AUDIENCE', 'For');?></span>
				<select name="f_audience" class="form-select form-select-sm" data-cbr-autosubmit>
					<option value=""><?php echo KText::_('RECOMMENDATIONS_FILTER_AUDIENCE_ANY', 'Every group');?></option>
					<?php foreach ($this->audienceLabels as $key => $label) { ?>
						<option value="<?php echo hsc($key);?>" <?php echo ($this->filters['audience'] === $key) ? 'selected' : '';?>><?php echo hsc($label);?></option>
					<?php } ?>
				</select>
			</label>
			<label class="cbr-filter">
				<span class="cbr-filter-label"><?php echo KText::_('RECOMMENDATIONS_FILTER_ASSIGNEE', 'Who has it');?></span>
				<?php // More than ten people: searchable (Tom Select through admin.js's cb-list-filter class). ?>
				<select name="f_assignee" class="form-select form-select-sm<?php echo (count($this->assigneeChoices) > 10) ? ' cb-list-filter' : '';?>" data-cbr-autosubmit>
					<?php foreach ($this->assigneeChoices as $value => $label) { ?>
						<option value="<?php echo hsc($value);?>" <?php echo ((string) $this->filters['assignee'] === (string) $value) ? 'selected' : '';?>><?php echo hsc($label);?></option>
					<?php } ?>
				</select>
			</label>
			<label class="cbr-filter">
				<span class="cbr-filter-label"><?php echo KText::_('RECOMMENDATIONS_FILTER_SOURCE', 'Written by');?></span>
				<select name="f_source" class="form-select form-select-sm" data-cbr-autosubmit>
					<option value=""><?php echo KText::_('RECOMMENDATIONS_FILTER_SOURCE_ANY', 'Anybody');?></option>
					<option value="ai" <?php echo ($this->filters['source'] === 'ai') ? 'selected' : '';?>><?php echo KText::_('RECOMMENDATIONS_FILTER_SOURCE_AI', 'The conversation analysis');?></option>
					<option value="person" <?php echo ($this->filters['source'] === 'person') ? 'selected' : '';?>><?php echo KText::_('RECOMMENDATIONS_FILTER_SOURCE_PERSON', 'A person');?></option>
				</select>
			</label>
			<div class="form-check cbr-filter cbr-filter-check">
				<input class="form-check-input" type="checkbox" name="f_overdue" value="1" id="cbr-f-overdue" <?php echo $this->filters['overdue'] ? 'checked' : '';?> data-cbr-autosubmit />
				<label class="form-check-label" for="cbr-f-overdue"><?php echo KText::_('RECOMMENDATIONS_FILTER_OVERDUE', 'Past the deadline only');?></label>
			</div>
			<?php if ($this->filters['vendor'] !== '') { ?>
				<input type="hidden" name="f_vendor" value="<?php echo hsc($this->filters['vendor']);?>" />
				<span class="cadv-chip cadv-hue-unfulfilled"><?php echo KText::_('RECOMMENDATIONS_FILTER_VENDOR_PENDING', 'Waiting for review for the software vendor');?></span>
			<?php } ?>
			<?php if ($filtersInUse || $this->filters['status'] !== 'active') { ?>
				<a class="cbr-filter-reset" href="<?php echo hsc($this->getScreenUrl());?>"><?php echo KText::_('RECOMMENDATIONS_FILTER_RESET', 'Show what needs action');?></a>
			<?php } ?>
			<noscript><button type="submit" class="btn btn-sm btn-secondary"><?php echo KText::_('RECOMMENDATIONS_FILTER_APPLY', 'Show');?></button></noscript>
			<span class="cbr-filter-busy" aria-hidden="true"><span class="spinner-border spinner-border-sm" role="status"></span></span>
		</div>
	</form>

	<p class="cbr-count text-body-secondary" data-cbr-count="<?php echo count($this->items);?>"><?php echo hsc(sprintf(KText::_('RECOMMENDATIONS_COUNT', '%s recommendations'), count($this->items)));?></p>

	<?php // THE LIST - highest payoff first within each status; ready for review on top. ?>
	<?php if (!count($this->items)) { ?>
		<div class="cbr-empty">
			<span class="fa fa-check-circle cbr-empty-icon" aria-hidden="true"></span>
			<p><?php echo ($this->filters['status'] === 'active' && !$filtersInUse)
				? KText::_('RECOMMENDATIONS_EMPTY_ACTIVE', 'Nothing needs action right now.')
				: KText::_('RECOMMENDATIONS_EMPTY_FILTERED', 'No recommendation matches these filters.');?></p>
		</div>
	<?php } else { ?>
		<ol class="cbr-list" data-cbr-list>
			<?php foreach ($this->items as $item) {
				$this->rowItem = $item;
				$this->renderView('row');
			} ?>
		</ol>
	<?php } ?>

	<?php // THE DETAIL - one dialog, its body loaded per recommendation (detailAjax). ?>
	<div class="modal fade cbr-modal" id="cbr-detail" tabindex="-1" aria-labelledby="cbr-detail-title" aria-hidden="true" data-cbr-detail>
		<div class="modal-dialog modal-xl modal-dialog-scrollable">
			<div class="modal-content">
				<div class="modal-header">
					<h2 class="modal-title fs-5" id="cbr-detail-title"><?php echo KText::_('RECOMMENDATION_DETAIL_TITLE', 'Recommendation');?></h2>
					<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('RECOMMENDATIONS_CLOSE', 'Close'));?>"></button>
				</div>
				<div class="modal-body" data-cbr-detail-body>
					<div class="cbr-detail-loading"><span class="spinner-border spinner-border-sm" role="status"></span> <?php echo KText::_('RECOMMENDATIONS_LOADING', 'Loading…');?></div>
				</div>
			</div>
		</div>
	</div>

	<?php if ($this->mayCreate) { ?>
		<?php $this->renderView('create'); ?>
	<?php } ?>

	<?php if ($this->isJournalUser) { ?>
		<?php // UNDER THE LIST: the journal's own sections. ?>
		<details class="cadv-more" id="cadv-section-relay" data-cadv-section="relay" <?php echo ($this->openSection === 'relay') ? 'open' : '';?>>
			<summary><?php echo KText::_('Sharing with the software vendor');?></summary>
			<?php $this->renderView('relay');?>
		</details>

		<details class="cadv-more" id="cadv-section-assistant" data-cadv-section="assistant" <?php echo ($this->openSection === 'assistant') ? 'open' : '';?>>
			<summary><?php echo KText::_('How the assistant is doing');?></summary>
			<?php $this->renderView('assistant');?>
		</details>

		<details class="cadv-more" id="cadv-section-demand" data-cadv-section="demand" <?php echo ($this->openSection === 'demand') ? 'open' : '';?>>
			<summary><?php echo KText::_('What visitors asked for and did not get');?> <span class="cadv-muted">(<?php echo (int) $this->demand['total'];?>)</span></summary>
			<?php $this->renderView('demand');?>
		</details>
	<?php } ?>

</div>
