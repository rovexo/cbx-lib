<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One row of the Settings section "Legal and tax" (ConfigboxModelConfig::addComplianceSection()): a legal or tax
 * feature with its switch, the badge of what the country rules say (Required by law, Recommended ...), a line on
 * what it does, and - for a dependent whose parent is off - why it cannot be switched on. A built-in row (a 'note'
 * property) has a tick instead of a switch.
 *
 * The property stays what it is (a boolean); `formTemplate` draws it with this file. Override it in the
 * customization folder (properties/tmpl/complianceswitch.php). The script configbox/adminComplianceSwitches keys on
 * the data- attributes and classes below.
 *
 * The switch posts through the hidden input (name = the setting, 0 or 1); the checkbox has no name.
 *
 * @var $this KenedoProperty
 */

$row = (array) $this->getPropertyDefinition('complianceRow', array());

if (!$row) {
	return;
}

$row += array('feature' => '', 'title' => '', 'text' => '', 'builtIn' => false, 'level' => '', 'badge' => '', 'required' => false, 'groupTitle' => '',
	'parent' => '', 'parentSetting' => '', 'parentTitle' => '', 'dependents' => array(), 'requiredText' => '', 'countryName' => '', 'offDetail' => '');

$name = $this->propertyName;
$id = 'cb-compliance-'.$row['feature'];

$value = '0';
if (!$row['builtIn']) {
	if (isset($this->data->$name) && $this->data->$name !== null && $this->data->$name !== '') {
		$value = ((string) $this->data->$name === '1') ? '1' : '0';
	}
	else {
		$value = ((string) $this->getPropertyDefinition('default', '0') === '1') ? '1' : '0';
	}
}

$parentSetting = (string) $row['parentSetting'];
$parentOff = ($parentSetting !== '' && isset($this->data->$parentSetting) && (string) $this->data->$parentSetting !== '1');
// A dependent cannot be on while its parent is off (ConfigboxModelConfig::validateData()); a store whose data says
// otherwise from before the rule shows it off, and the next save stores it so.
if ($parentOff) {
	$value = '0';
}
$levelClass = ($row['level'] !== '') ? ' cb-compliance-badge--'.preg_replace('/[^a-z_]/', '', $row['level']) : '';
$reasonId = $id.'-reason';
$textId = $id.'-text';
?>
<?php if ($row['groupTitle'] !== '') { ?>
	<h3 class="cb-compliance-group-title"><?php echo hsc($row['groupTitle']);?></h3>
<?php } ?>
<div class="cb-compliance-row<?php echo ($row['parent'] !== '') ? ' cb-compliance-row--dependent' : '';?><?php echo $row['builtIn'] ? ' cb-compliance-row--builtin' : '';?><?php echo $parentOff ? ' is-blocked' : '';?>"
	data-compliance-feature="<?php echo hsc($row['feature']);?>"
	data-compliance-setting="<?php echo $row['builtIn'] ? '' : hsc($name);?>"
	data-compliance-parent-setting="<?php echo hsc($parentSetting);?>"
	data-compliance-parent-title="<?php echo hsc($row['parentTitle']);?>"
	data-compliance-title="<?php echo hsc($row['title']);?>"
	data-compliance-required="<?php echo $row['required'] ? '1' : '0';?>"
	data-compliance-required-text="<?php echo hsc($row['requiredText']);?>"
	data-compliance-country="<?php echo hsc($row['countryName']);?>"
	data-compliance-off-detail="<?php echo hsc($row['offDetail']);?>"
	data-compliance-dependents="<?php echo hsc(json_encode((object) $row['dependents']));?>">

	<div class="cb-compliance-row-control">
		<?php if ($row['builtIn']) { ?>
			<span class="fa fa-check cb-compliance-builtin-icon" aria-hidden="true"></span>
		<?php } else { ?>
			<input type="hidden" class="cb-compliance-value" name="<?php echo hsc($name);?>" value="<?php echo hsc($value);?>" />
			<div class="form-check form-switch">
				<input class="form-check-input cb-compliance-switch" type="checkbox" role="switch" id="<?php echo hsc($id);?>" value="<?php echo hsc($value);?>"
					aria-describedby="<?php echo hsc($textId);?><?php echo $parentOff ? ' '.hsc($reasonId) : '';?>"<?php echo ($value === '1') ? ' checked' : '';?><?php echo $parentOff ? ' aria-disabled="true"' : '';?> />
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
			<?php if ($row['badge'] !== '') { ?>
				<span class="badge cb-compliance-badge<?php echo hsc($levelClass);?>"><?php echo hsc($row['badge']);?></span>
			<?php } ?>
		</div>
		<p class="cb-compliance-row-text" id="<?php echo hsc($textId);?>"><?php echo hsc($row['text']);?></p>
		<?php if ($parentSetting !== '') { ?>
			<p class="cb-compliance-row-reason" id="<?php echo hsc($reasonId);?>"<?php echo $parentOff ? '' : ' hidden';?>>
				<span class="fa fa-info-circle" aria-hidden="true"></span>
				<?php echo hsc(sprintf(KText::_('COMPLIANCE_NEEDS_PARENT', 'Needs “%s”. Switch that on first.'), $row['parentTitle']));?>
			</p>
		<?php } ?>
	</div>

</div>
