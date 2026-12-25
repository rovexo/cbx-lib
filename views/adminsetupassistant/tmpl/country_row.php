<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One feature in the country step's list ($this->complianceRow, ConfigboxViewAdminsetupassistant::prepareCompliance()).
 * Same classes and data- attributes as the Settings rows (properties/tmpl/complianceswitch.php), so the script
 * configbox/adminComplianceSwitches drives both. The switch posts compliance_switches[<setting>] (0 or 1).
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$row = $this->complianceRow;
$id = 'cb-sa-compliance-'.$row['feature'];
$textId = $id.'-text';
$reasonId = $id.'-reason';
$levelClass = ' cb-compliance-badge--'.preg_replace('/[^a-z_]/', '', $row['level']);
$parentOff = false;
if ($row['parentSetting'] !== '') {
	foreach ($this->compliance['levels'] as $group) {
		foreach ($group['rows'] as $other) {
			if ($other['setting'] === $row['parentSetting'] && (int) $other['value'] !== 1) {
				$parentOff = true;
			}
		}
	}
}
$value = ($parentOff || !$row['switchable']) ? 0 : (int) $row['value'];
if ($row['builtIn']) {
	$value = 1;
}
$disabled = !$row['switchable'];
?>
<div class="cb-compliance-row<?php echo !empty($this->complianceRowIndented) ? ' cb-compliance-row--dependent' : '';?><?php echo $row['builtIn'] ? ' cb-compliance-row--builtin' : '';?><?php echo $parentOff ? ' is-blocked' : '';?>"
	data-compliance-feature="<?php echo hsc($row['feature']);?>"
	data-compliance-setting="<?php echo $row['switchable'] ? hsc($row['setting']) : '';?>"
	data-compliance-parent-setting="<?php echo hsc($row['parentSetting']);?>"
	data-compliance-parent-title="<?php echo hsc($row['parentTitle']);?>"
	data-compliance-title="<?php echo hsc($row['title']);?>"
	data-compliance-required="<?php echo $row['required'] ? '1' : '0';?>"
	data-compliance-required-text="<?php echo hsc($row['requiredText']);?>"
	data-compliance-country="<?php echo hsc($row['countryName']);?>"
	data-compliance-off-detail=""
	data-compliance-dependents="<?php echo hsc(json_encode((object) $row['dependents']));?>">

	<div class="cb-compliance-row-control">
		<?php if ($row['builtIn']) { ?>
			<span class="fa fa-check cb-compliance-builtin-icon" aria-hidden="true"></span>
		<?php } else { ?>
			<?php if ($row['switchable']) { ?>
				<input type="hidden" class="cb-compliance-value" name="compliance_switches[<?php echo hsc($row['setting']);?>]" value="<?php echo $value;?>" />
			<?php } elseif (!empty($row['switchOff'])) { ?>
				<?php // On, but not for this country: saving switches it off (the notice above the list says so) ?>
				<input type="hidden" name="compliance_switches[<?php echo hsc($row['setting']);?>]" value="0" />
			<?php } ?>
			<div class="form-check form-switch">
				<input class="form-check-input cb-compliance-switch" type="checkbox" role="switch" id="<?php echo hsc($id);?>" value="<?php echo $value;?>"
					aria-describedby="<?php echo hsc($textId);?><?php echo $parentOff ? ' '.hsc($reasonId) : '';?>"<?php echo ($value === 1) ? ' checked' : '';?><?php echo $disabled ? ' disabled' : '';?><?php echo $parentOff ? ' aria-disabled="true"' : '';?> />
			</div>
		<?php } ?>
	</div>

	<div class="cb-compliance-row-body">
		<div class="cb-compliance-row-head">
			<?php if ($row['builtIn']) { ?>
				<span class="cb-compliance-row-title"><?php echo hsc($row['title']);?></span>
			<?php } else { ?>
				<label class="cb-compliance-row-title" for="<?php echo hsc($id);?>"><?php echo hsc($row['title']);?></label>
			<?php } ?>
			<span class="badge cb-compliance-badge<?php echo hsc($levelClass);?>"><?php echo hsc($row['badge']);?></span>
		</div>
		<p class="cb-compliance-row-text" id="<?php echo hsc($textId);?>"><?php echo hsc($row['text']);?></p>
		<?php if ($row['required'] && $row['switchable']) { ?>
			<p class="cb-sa-result-warning" data-cb-sa-required-off<?php echo ($value === 1) ? ' hidden' : '';?>><span class="fa fa-exclamation-triangle" aria-hidden="true"></span> <?php echo hsc(sprintf(KText::_('SETUP_ASSISTANT_REQUIRED_OFF', 'Off, although the law in %s requires it. Leave it off only if your adviser agrees.'), $row['countryName']));?></p>
		<?php } elseif ($row['differs']) { ?>
			<p class="cb-sa-result-differs"><?php echo $row['preset'] ? KText::_('SETUP_ASSISTANT_RECOMMENDED_ON', 'Recommended: on') : KText::_('SETUP_ASSISTANT_RECOMMENDED_OFF', 'Recommended: off');?></p>
		<?php } ?>
		<?php if ($row['parentSetting'] !== '') { ?>
			<p class="cb-compliance-row-reason" id="<?php echo hsc($reasonId);?>"<?php echo $parentOff ? '' : ' hidden';?>>
				<span class="fa fa-info-circle" aria-hidden="true"></span>
				<?php echo hsc(sprintf(KText::_('COMPLIANCE_NEEDS_PARENT', 'Needs “%s”. Switch that on first.'), $row['parentTitle']));?>
			</p>
		<?php } ?>
	</div>

</div>
