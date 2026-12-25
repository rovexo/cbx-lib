<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One row per member state (part row). The class's own rate is entered in the column of the rate the class uses -
 * Standard %, or the category's own column; a class that uses no EU rate shows the table for information only.
 *
 * Hooks: [data-cb-eurates-table], rows [data-cb-eurates-row][data-country].
 *
 * @var $this ConfigboxViewAdmintaxclasseurates
 */
$table = $this->table;
if (!$table) {
	return;
}
$categoryLabel = isset($this->categoryChoices[$table->category]) ? $this->categoryChoices[$table->category] : '';
?>
<?php if ($table->category === '') { ?>
	<div class="alert alert-info cb-taxclass-eurates-unused" data-cb-eurates-unused>
		<?php echo hsc(KText::_('TAX_CLASS_EU_RATES_UNUSED', 'This class doesn\'t use the EU rates: its own rates apply everywhere. Choose the rate it uses above to charge each country\'s rate.'));?>
	</div>
<?php } ?>
<table class="table cb-taxclass-eurates-table" data-cb-eurates-table>
	<thead>
		<tr>
			<th scope="col"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_COL_COUNTRY', 'Country'));?></th>
			<th scope="col"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_COL_CODE', 'Code'));?></th>
			<?php $usedClass = ($table->category !== '') ? ' cb-taxclass-eurates-used' : ''; ?>
			<th scope="col" class="cb-taxclass-eurates-num<?php echo $this->usedColumnIsStandard() ? $usedClass : '';?>"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_COL_STANDARD', 'Standard %'));?></th>
			<th scope="col" class="cb-taxclass-eurates-num<?php echo $this->usedColumnIsStandard() ? '' : $usedClass;?>">
				<?php echo hsc($this->usedColumnIsStandard() ? KText::_('TAX_CLASS_EU_RATES_COL_REDUCED', 'Reduced %') : sprintf(KText::_('TAX_CLASS_EU_RATES_COL_CATEGORY', '%s %%'), $categoryLabel));?>
			</th>
			<th scope="col"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_COL_VALID_FROM', 'Valid from'));?></th>
			<th scope="col"><span class="visually-hidden"><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_COL_STATUS', 'Status'));?></span></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ($table->rows as $row) { ?>
			<?php $this->row = $row; $this->renderView('row'); ?>
		<?php } ?>
	</tbody>
</table>
<p class="cb-taxclass-eurates-nomatch text-body-secondary" data-cb-eurates-nomatch hidden><?php echo hsc(KText::_('TAX_CLASS_EU_RATES_NO_MATCH', 'No country matches.'));?></p>
