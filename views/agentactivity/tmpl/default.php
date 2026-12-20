<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAgentactivity */

// $groups: a label => the choices' value prefix that go under it (the rest stand first, ungrouped).
// $details: value => a second line under the choice in the searchable list (data-detail).
$select = function($name, $label, array $choices, $current, $all, $searchable = false, array $groups = array(), array $details = array()) {
	$option = function($value, $text) use ($current, $details) { ?>
		<option value="<?php echo hsc($value);?>"<?php echo isset($details[$value]) ? ' data-detail="'.hsc($details[$value]).'"' : '';?><?php echo ((string) $current === (string) $value) ? ' selected="selected"' : '';?>><?php echo hsc($text);?></option>
	<?php };
	?>
	<label class="cb-agentlog-filter cb-agentlog-filter-<?php echo hsc($name);?>">
		<span class="cb-agentlog-filter-label"><?php echo hsc($label);?></span>
		<select name="<?php echo hsc($name);?>" class="form-select form-select-sm"<?php echo $searchable ? ' data-cb-searchable="1" data-always-search="1"' : '';?>>
			<option value=""><?php echo hsc($all);?></option>
			<?php
			foreach ($choices as $value => $text) {
				$grouped = false;
				foreach ($groups as $prefix) { $grouped = $grouped || (strpos((string) $value, $prefix) === 0); }
				if (!$grouped) { $option($value, $text); }
			}
			foreach ($groups as $groupLabel => $prefix) {
				$inGroup = array_filter($choices, function($value) use ($prefix) { return strpos((string) $value, $prefix) === 0; }, ARRAY_FILTER_USE_KEY);
				if ($inGroup) { ?>
					<optgroup label="<?php echo hsc($groupLabel);?>">
						<?php foreach ($inGroup as $value => $text) { $option($value, $text); } ?>
					</optgroup>
				<?php }
			}
			?>
		</select>
	</label>
	<?php
};
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-toolbar">
		<h1 class="cb-title"><?php echo hsc($this->getPageTitle());?></h1>
		<div class="cb-task-buttons">
			<?php if (ConfigboxBackOfficePermissions::canEditSettings()) { ?>
			<a class="btn btn-outline-secondary ajax-target-link cb-agentlog-settings-link" href="<?php echo hsc($this->urlSettings);?>"><?php echo KText::_('AGENTLOG_SETTINGS_LINK', 'Settings');?></a>
			<?php } ?>
		</div>
	</div>

	<p class="text-body-secondary cb-agentlog-intro">
		<?php echo KText::_('AGENTLOG_INTRO', 'What AI assistants did in your store - customers\' own assistants shopping for them, and assistants working in your back office. The newest day is on top, and each day reads from top to bottom.');?>
		<span class="cb-agentlog-recording">
			<?php echo sprintf(hsc(KText::_('AGENTLOG_RECORDING', 'Recorded: %s.')), '<strong>'.hsc($this->recordedLevelText).'</strong>');?>
			<?php echo ($this->retentionDays > 0)
				? sprintf(hsc(KText::_('AGENTLOG_KEPT_DAYS', 'Kept for %s days.')), (int) $this->retentionDays)
				: hsc(KText::_('AGENTLOG_KEPT_FOREVER', 'Kept for good.'));?>
		</span>
	</p>

	<div class="cb-agentlog" data-audience="admin"
		data-url-entries="<?php echo hsc($this->urlEntries);?>"
		data-link="<?php echo $this->isLink ? '1' : '0';?>"
		data-total="<?php echo (int) $this->total;?>"
		data-shown="<?php echo count($this->rows);?>"
		data-last-day="<?php echo hsc($this->lastDay);?>"
		data-text-failed="<?php echo hsc(KText::_('AGENTLOG_LOAD_FAILED', 'The entries could not be loaded. Please try again.'));?>">

		<form class="cb-agentlog-filters" method="get" action="<?php echo hsc($this->urlSelf);?>">

			<input type="hidden" name="period" value="<?php echo hsc($this->filters['period']);?>" />
			<input type="hidden" name="subject" value="<?php echo hsc($this->filters['subject']);?>" />
			<input type="hidden" name="ledto" value="<?php echo hsc($this->filters['ledto']);?>" />
			<input type="hidden" name="tool" value="<?php echo hsc($this->filters['tool']);?>" />

			<div class="cb-agentlog-filter cb-agentlog-filter-period"><?php echo $this->periodPickerHtml;?></div>

			<?php echo $this->showMenuHtml;?>

			<?php echo ConfigboxAgentLogHelper::renderNotableSwitch($this->filters['notable'], 'admin');?>

			<?php
			$select('outcome', KText::_('AGENTLOG_FILTER_OUTCOME', 'How it ended'), $this->outcomeChoices, $this->filters['outcome'], KText::_('AGENTLOG_FILTER_ANY', 'Any'));
			// The companies the assistants worked for, searchable (configbox/agentActivity makes it a Tom Select).
			$select('actor', KText::_('AGENTLOG_FILTER_COMPANY', 'Company'), $this->actorChoices, $this->filters['actor'], KText::_('AGENTLOG_FILTER_ANY_COMPANY', 'Every company'), true, array(KText::_('AGENTLOG_FILTER_NO_COMPANY', 'Customers without a company') => 'u:'), $this->actorDetails);
			?>

			<?php echo $this->agentsMenuHtml;?>

			<label class="cb-agentlog-filter cb-agentlog-filter-q">
				<span class="cb-agentlog-filter-label"><?php echo KText::_('AGENTLOG_FILTER_SEARCH', 'Search');?></span>
				<input type="search" name="q" class="form-control form-control-sm" value="<?php echo hsc($this->filters['q']);?>" placeholder="<?php echo hsc(KText::_('AGENTLOG_FILTER_SEARCH_PLACEHOLDER', 'A product, a number, a name'));?>" />
			</label>

			<div class="cb-agentlog-filter cb-agentlog-filter-actions">
				<button type="button" class="btn btn-sm btn-link cb-agentlog-clear"<?php echo !$this->isFiltered ? ' hidden="hidden"' : '';?>><?php echo KText::_('AGENTLOG_FILTER_CLEAR', 'Clear filters');?></button>
			</div>

		</form>

		<div class="cb-agentlog-chips">
			<?php if ($this->ledToText !== '') { ?>
				<span class="cb-agentlog-chip cb-agentlog-chip-ledto" data-clears="ledto">
					<?php echo hsc($this->ledToText);?>
					<button type="button" class="cb-agentlog-chip-remove" aria-label="<?php echo hsc(KText::_('AGENTLOG_CHIP_REMOVE', 'Remove this filter'));?>">&times;</button>
				</span>
			<?php } ?>
			<?php if ($this->subjectLabel !== '') { ?>
				<span class="cb-agentlog-chip cb-agentlog-chip-subject" data-clears="subject">
					<?php echo sprintf(hsc(KText::_('AGENTLOG_CHIP_SUBJECT', 'Only about: %s')), '<strong>'.hsc($this->subjectLabel).'</strong>');?>
					<button type="button" class="cb-agentlog-chip-remove" aria-label="<?php echo hsc(KText::_('AGENTLOG_CHIP_REMOVE', 'Remove this filter'));?>">&times;</button>
				</span>
			<?php } ?>
			<?php if ($this->filters['tool'] !== '') { ?>
				<span class="cb-agentlog-chip cb-agentlog-chip-tool" data-clears="tool">
					<?php echo sprintf(hsc(KText::_('AGENTLOG_CHIP_TOOL', 'Only the tool: %s')), '<code>'.hsc($this->filters['tool']).'</code>');?>
					<button type="button" class="cb-agentlog-chip-remove" aria-label="<?php echo hsc(KText::_('AGENTLOG_CHIP_REMOVE', 'Remove this filter'));?>">&times;</button>
				</span>
			<?php } ?>
		</div>

		<div class="cb-agentlog-status">
			<span class="cb-agentlog-count"><?php echo hsc($this->getCountText());?></span>
			<span class="spinner-border spinner-border-sm cb-agentlog-busy" hidden="hidden" role="status" aria-label="<?php echo hsc(KText::_('AGENTLOG_LOADING', 'Loading'));?>"></span>
		</div>

		<div class="alert alert-danger cb-agentlog-problem" hidden="hidden" role="alert"></div>

		<div class="cb-agentlog-entries" aria-live="polite"><?php echo $this->entriesHtml;?></div>

		<div class="cb-agentlog-more-row"<?php echo (count($this->rows) >= $this->total) ? ' hidden="hidden"' : '';?>>
			<button type="button" class="btn btn-outline-secondary cb-agentlog-load-more">
				<span class="spinner-border spinner-border-sm cb-agentlog-more-busy" hidden="hidden" aria-hidden="true"></span>
				<?php echo KText::_('AGENTLOG_SHOW_MORE', 'Show earlier entries');?>
			</button>
		</div>

	</div>

</div>
