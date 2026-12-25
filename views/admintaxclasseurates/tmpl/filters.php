<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The class to show (a GET form, sent on change), the rate it uses (saved on change by configbox/adminTaxClassEuRates,
 * busy while it saves; a plain POST without the script) and the search over the countries.
 *
 * Hooks: [data-cb-eurates-class], [data-cb-eurates-category], [data-cb-eurates-search].
 *
 * @var $this ConfigboxViewAdmintaxclasseurates
 */
$category = $this->table ? $this->table->category : '';
?>
<div class="cb-taxclass-eurates-filters">
	<form method="get" action="<?php echo hsc(KLink::getRoute('index.php', false));?>" class="cb-taxclass-eurates-field">
		<input type="hidden" name="option" value="com_configbox">
		<input type="hidden" name="controller" value="admintaxclasseurates">
		<label class="form-label" for="cb-eurates-class"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_CLASS', 'Tax class'));?></label>
		<select class="form-select" name="class_id" id="cb-eurates-class" data-cb-eurates-class>
			<?php foreach ($this->classes as $id => $title) { ?>
				<option value="<?php echo (int) $id;?>"<?php echo ($id === $this->classId) ? ' selected' : '';?>><?php echo hsc($title);?></option>
			<?php } ?>
		</select>
		<noscript><button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo hsc(KText::_('OSS_REPORT_SHOW', 'Show'));?></button></noscript>
	</form>

	<form method="post" action="<?php echo hsc(KLink::getRoute('index.php?option=com_configbox&controller=admintaxclasseurates&task=setCategory', false));?>" class="cb-taxclass-eurates-field" data-cb-eurates-category-form>
		<?php echo ConfigboxFormTokenHelper::getHiddenField();?>
		<input type="hidden" name="class_id" value="<?php echo (int) $this->classId;?>">
		<label class="form-label" for="cb-eurates-category"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_CATEGORY', 'Rate used for this class'));?></label>
		<span class="cb-taxclass-eurates-busy-wrap">
			<select class="form-select" name="category" id="cb-eurates-category" data-cb-eurates-category>
				<?php foreach ($this->categoryChoices as $value => $label) { ?>
					<option value="<?php echo hsc($value);?>"<?php echo ((string) $value === $category) ? ' selected' : '';?>><?php echo hsc($label);?></option>
				<?php } ?>
			</select>
			<span class="spinner-border spinner-border-sm cb-taxclass-eurates-spinner" aria-hidden="true"></span>
		</span>
		<noscript><button type="submit" class="btn btn-sm btn-outline-secondary"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_SAVE', 'Save'));?></button></noscript>
	</form>

	<div class="cb-taxclass-eurates-field cb-taxclass-eurates-search">
		<label class="visually-hidden" for="cb-eurates-search"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_SEARCH_LABEL', 'Country'));?></label>
		<div class="input-group">
			<span class="input-group-text cb-taxclass-eurates-search-icon" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="9" cy="9" r="5.5"/><path d="M13 13l4 4"/></svg></span>
			<input type="search" class="form-control" id="cb-eurates-search" data-cb-eurates-search placeholder="<?php echo hsc(KText::_('TAX_CLASS_EU_RATES_SEARCH', 'Find a country...'));?>">
		</div>
	</div>
</div>
