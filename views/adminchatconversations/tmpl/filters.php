<?php
defined('CB_VALID_ENTRY') or die();
/** @var ConfigboxViewAdminchatconversations $this */

/*
 * Search, period, product and "What happened". A plain GET form: every choice applies at once, without the script with
 * the button for it. What is ticked stays open while the list changes behind it.
 */
$isRange = ($this->periodRange[0] !== '');
$choiceName = $this->isAgents() ? 'customer_id' : 'product_id';
$choiceAll = $this->isAgents() ? KText::_('CHAT_JOURNAL_CUSTOMERS_ALL', 'All customers') : KText::_('CHAT_JOURNAL_PRODUCTS_ALL', 'All products');
$choiceLabel = $this->isAgents() ? KText::_('CHAT_JOURNAL_CUSTOMER', 'Customer') : KText::_('Product');
$searchLabel = $this->isAgents() ? KText::_('CHAT_JOURNAL_SEARCH_AGENTS', 'Search in what they did') : KText::_('CHAT_JOURNAL_SEARCH', 'Search in what was said');
?>
<form class="cbc-filters cadv-journal-filters" method="get" action="<?php echo hsc(KLink::getRoute(ConfigboxChatJournalHelper::BASE_URL, false));?>">

	<input type="hidden" name="option" value="com_configbox">
	<input type="hidden" name="controller" value="adminchatconversations">
	<input type="hidden" name="filter_period" value="<?php echo hsc($this->filters['period']);?>">
	<?php if ($this->isAgents()) { ?>
		<input type="hidden" name="filter_source" value="<?php echo hsc($this->source);?>">
	<?php } ?>
	<?php if ($this->filters['stage']) { ?>
		<input type="hidden" name="filter_stage" value="<?php echo (int) $this->filters['stage'];?>">
	<?php } ?>

	<div class="cbc-bar">

		<div class="cbc-search">
			<span class="fa fa-search cbc-search-icon" aria-hidden="true"></span>
			<input type="search" name="search" class="form-control cbc-field cadv-search" value="<?php echo hsc($this->filters['search']);?>" placeholder="<?php echo hsc($searchLabel);?>" aria-label="<?php echo hsc($searchLabel);?>">
		</div>

		<button type="button" class="btn btn-outline-secondary cbc-button cbc-more-filters" aria-expanded="false" aria-controls="cbc-narrow cbc-signals" data-cbc-toggle-filters>
			<span class="fa fa-sliders-h" aria-hidden="true"></span> <?php echo KText::_('CHAT_JOURNAL_FILTERS', 'Filters');?><?php echo $this->signalsActive ? ' · '.(int) $this->signalsActive : '';?>
		</button>

		<div class="cbc-narrow" id="cbc-narrow">

			<select class="form-select cbc-field cbc-period" data-cbc-period aria-label="<?php echo hsc(KText::_('CHAT_JOURNAL_PERIOD', 'When it was last active'));?>">
				<?php foreach ($this->periods as $key => $label) { ?>
					<option value="<?php echo hsc($key);?>"<?php echo (!$isRange && (string) $key === $this->filters['period']) ? ' selected' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
				<option value="custom"<?php echo $isRange ? ' selected' : '';?>><?php echo hsc($isRange ? ConfigboxPeriodPickerHelper::getRangeLabel($this->periodRange[0], $this->periodRange[1]) : KText::_('CHAT_JOURNAL_PERIOD_CUSTOM', 'Choose the days'));?></option>
			</select>

			<div class="cb-filter cbc-choice">
				<select name="filter_<?php echo $choiceName;?>" class="cb-list-filter form-select cbc-field" data-cadv-autosubmit aria-label="<?php echo hsc($choiceLabel);?>">
					<option value="0"><?php echo hsc($choiceAll);?></option>
					<?php foreach ($this->choices as $choice) { ?>
						<option value="<?php echo (int) $choice->id;?>"<?php echo ((int) $this->filters[$choiceName] === (int) $choice->id) ? ' selected' : '';?>><?php echo hsc($choice->title);?></option>
					<?php } ?>
				</select>
			</div>

			<button type="button" class="btn btn-outline-secondary cbc-button cbc-signals-toggle<?php echo $this->signalsActive ? ' cbc-button--on' : '';?>" aria-expanded="false" aria-controls="cbc-signals" data-cbc-toggle-signals>
				<span class="fa fa-sliders-h" aria-hidden="true"></span> <?php echo KText::_('CHAT_JOURNAL_WHAT_HAPPENED', 'What happened');?><?php echo $this->signalsActive ? ' · '.(int) $this->signalsActive : '';?>
				<span class="fa fa-chevron-down cbc-chevron" aria-hidden="true"></span>
			</button>
		</div>

		<noscript><button type="submit" class="btn btn-primary cbc-button"><?php echo KText::_('Filter');?></button></noscript>
	</div>

	<div class="cbc-range" data-cbc-range<?php echo $isRange ? '' : ' hidden';?>>
		<label class="cbc-range-day"><span><?php echo KText::_('COMMERCE2_MAP_PERIOD_FROM', 'First day');?></span> <input type="date" class="form-control cbc-field" data-cbc-from value="<?php echo hsc($this->periodRange[0]);?>"></label>
		<label class="cbc-range-day"><span><?php echo KText::_('COMMERCE2_MAP_PERIOD_TO', 'Last day');?></span> <input type="date" class="form-control cbc-field" data-cbc-to value="<?php echo hsc($this->periodRange[1]);?>"></label>
		<button type="button" class="btn btn-outline-secondary cbc-button" data-cbc-range-apply><?php echo KText::_('CHAT_JOURNAL_PERIOD_SHOW', 'Show these days');?></button>
		<p class="cbc-range-problem" role="alert" data-cbc-range-problem
			data-text-incomplete="<?php echo hsc(KText::_('COMMERCE2_MAP_RANGE_INCOMPLETE', 'Choose both days.'));?>"
			data-text-backwards="<?php echo hsc(KText::_('COMMERCE2_MAP_RANGE_BACKWARDS', 'The first day is after the last one.'));?>" hidden></p>
	</div>

	<?php $this->renderView('signals');?>

</form>
