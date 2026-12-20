<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAccountagentactivity */

// A visitor has no assistants and no list.
if (!$this->customerId) {
	return;
}

$select = function($name, $label, array $choices, $current, $all) {
	?>
	<label class="cb-agentlog-filter cb-agentlog-filter-<?php echo hsc($name);?>">
		<span class="cb-agentlog-filter-label"><?php echo hsc($label);?></span>
		<select name="<?php echo hsc($name);?>" class="form-select form-select-sm">
			<option value=""><?php echo hsc($all);?></option>
			<?php foreach ($choices as $value => $text) { ?>
				<option value="<?php echo hsc($value);?>"<?php echo ((string) $current === (string) $value) ? ' selected="selected"' : '';?>><?php echo hsc($text);?></option>
			<?php } ?>
		</select>
	</label>
	<?php
};
?>
<div <?php echo $this->getViewAttributes();?>>

	<div class="cb-agentlog cb-agentlog-account" data-audience="customer"
		data-url-entries="<?php echo hsc($this->urlEntries);?>"
		data-link="<?php echo $this->isLink ? '1' : '0';?>"
		data-total="<?php echo (int) $this->total;?>"
		data-shown="<?php echo count($this->rows);?>"
		data-last-day="<?php echo hsc($this->lastDay);?>"
		data-text-failed="<?php echo hsc(KText::_('AGENTLOG_LOAD_FAILED', 'The entries could not be loaded. Please try again.'));?>">

		<?php if ($this->showHeading) { ?>
			<h2 class="cb-agentlog-heading"><?php echo hsc($this->getPageTitle());?></h2>
		<?php } ?>

		<p class="cb-agentlog-account-intro"><?php echo KText::_('AGENTLOG_ACCOUNT_INTRO', 'What your AI assistants did in this store as you, the latest day on top. Only you see this list.');?></p>

		<form class="cb-agentlog-filters" method="get" action="#">

			<input type="hidden" name="period" value="<?php echo hsc($this->filters['period']);?>" />
			<input type="hidden" name="ledto" value="<?php echo hsc($this->filters['ledto']);?>" />

			<div class="cb-agentlog-filter cb-agentlog-filter-days">
				<span class="cb-agentlog-filter-label" id="cb-agentlog-days-label"><?php echo KText::_('AGENTLOG_FILTER_DAYS', 'From - to');?></span>
				<div class="cb-agentlog-days" role="group" aria-labelledby="cb-agentlog-days-label">
					<input type="date" class="form-control form-control-sm cb-agentlog-day-from" value="<?php echo hsc($this->dayFrom);?>" aria-label="<?php echo hsc(KText::_('AGENTLOG_FILTER_FROM', 'First day'));?>" />
					<span aria-hidden="true">&ndash;</span>
					<input type="date" class="form-control form-control-sm cb-agentlog-day-to" value="<?php echo hsc($this->dayTo);?>" aria-label="<?php echo hsc(KText::_('AGENTLOG_FILTER_TO', 'Last day'));?>" />
				</div>
			</div>

			<?php echo $this->showMenuHtml;?>

			<?php echo ConfigboxAgentLogHelper::renderNotableSwitch($this->filters['notable'], 'customer');?>

			<?php $select('outcome', KText::_('AGENTLOG_FILTER_OUTCOME', 'How it ended'), $this->outcomeChoices, $this->filters['outcome'], KText::_('AGENTLOG_FILTER_ANY', 'Any')); ?>

			<?php echo $this->agentsMenuHtml;?>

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
