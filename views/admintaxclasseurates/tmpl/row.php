<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One member state ($this->row, ConfigboxEuVatRates::getClassTable() row). The input holds the class's own rate (empty:
 * the shipped one applies); "shipped N" stands beside it while it differs. The last cell says "Override" for the
 * class's own rate and "Changes <date>" for a scheduled change of the shipped rate.
 *
 * Hooks: [data-cb-eurates-row][data-country][data-shipped], input [data-cb-eurates-override], [data-cb-eurates-shipped],
 * [data-cb-eurates-badge]; the column the class's rate is entered in carries .cb-taxclass-eurates-used (inputs start at
 * its left edge, so "shipped N" beside one doesn't push it out of line). The script draws the row again after a save from the JSON the task answers.
 *
 * @var $this ConfigboxViewAdmintaxclasseurates
 */
$row = $this->row;
$table = $this->table;
$editable = ($table->category !== '');
$inStandard = $this->usedColumnIsStandard();
$reducedText = $row->reduced ? implode(' / ', array_map(array($this, 'rate'), $row->reduced)) : '–';
$inputId = 'cb-eurates-'.strtolower($row->code);

ob_start();
if ($editable) { ?>
	<span class="cb-taxclass-eurates-edit">
		<label class="visually-hidden" for="<?php echo hsc($inputId);?>"><?php echo hsc(sprintf(KText::_('TAX_CLASS_EU_RATES_OVERRIDE_LABEL', 'Rate of this class for %s'), $row->name));?></label>
		<input type="text" inputmode="decimal" class="form-control form-control-sm cb-taxclass-eurates-input" id="<?php echo hsc($inputId);?>"
			value="<?php echo hsc(($row->override !== null) ? $this->rate($row->override) : '');?>" placeholder="<?php echo hsc($this->rate($row->categoryRate));?>"
			data-cb-eurates-override data-saved="<?php echo hsc(($row->override !== null) ? $this->rate($row->override) : '');?>">
		<span class="cb-taxclass-eurates-shipped text-body-secondary" data-cb-eurates-shipped<?php echo ($row->override === null) ? ' hidden' : '';?>><?php echo hsc(sprintf(KText::_('TAX_CLASS_EU_RATES_SHIPPED', 'shipped %s'), $this->rate($row->categoryRate)));?></span>
	</span>
<?php }
else {
	echo hsc($this->rate($row->categoryRate));
}
$usedCell = ob_get_clean();

$badge = '';
$badgeClass = '';
if ($row->override !== null) {
	$badge = KText::_('TAX_CLASS_EU_RATES_BADGE_OVERRIDE', 'Override');
	$badgeClass = 'text-bg-primary';
}
elseif ($row->change) {
	$badge = sprintf(KText::_('TAX_CLASS_EU_RATES_BADGE_CHANGES', 'Changes %s'), KenedoTimeHelper::getFormattedOnly($row->change->validFrom, 'date'));
	$badgeClass = 'text-bg-secondary';
}
?>
<tr data-cb-eurates-row data-country="<?php echo hsc($row->code);?>" data-name="<?php echo hsc(mb_strtolower($row->name));?>" data-shipped="<?php echo hsc($this->rate($row->categoryRate));?>">
	<td><?php echo hsc($row->name);?></td>
	<td><?php echo hsc($row->code);?></td>
	<td class="cb-taxclass-eurates-num<?php echo ($inStandard && $editable) ? ' cb-taxclass-eurates-used' : '';?>"><?php echo $inStandard ? $usedCell : hsc($this->rate($row->standard));?></td>
	<td class="cb-taxclass-eurates-num<?php echo (!$inStandard && $editable) ? ' cb-taxclass-eurates-used' : '';?>"><?php echo $inStandard ? hsc($reducedText) : $usedCell;?></td>
	<td><?php echo hsc($row->validFrom ? KenedoTimeHelper::getFormattedOnly($row->validFrom, 'date') : '–');?></td>
	<td data-cb-eurates-badge>
		<?php if ($badge !== '') { ?>
			<span class="badge <?php echo hsc($badgeClass);?>"<?php echo ($row->change && $row->override === null) ? ' title="'.hsc(sprintf(KText::_('TAX_CLASS_EU_RATES_CHANGE_TITLE', 'From %1$s the shipped rate is %2$s %%.'), KenedoTimeHelper::getFormattedOnly($row->change->validFrom, 'date'), $this->rate($row->change->rate))).'"' : '';?>><?php echo hsc($badge);?></span>
		<?php } ?>
	</td>
</tr>
