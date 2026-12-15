<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyJoin
 */

// `formChoices`: the model names the options itself (its own scope, order, groups and unpickable
// entries) - nothing is loaded from the joined model. @see KenedoPropertyJoin::getFormChoices
$formChoices = $this->getFormChoices();

if ($formChoices !== null) {

	$selected = !empty($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : 0;

	// The select must render what was loaded (see the note further down): a stored value the choices
	// do not name - a question that has since moved to another product - gets an option of its own.
	$storedOnly = array();
	if (!empty($selected) && !$this->formChoicesContain($formChoices, $selected)) {
		$storedRecords = $this->getSelectedRecordOnly($selected);
		$storedOnly[$selected] = ($storedRecords) ? $this->getOptionLabel($storedRecords[0]) : KText::sprintf('JOIN_STORED_VALUE_NOT_IN_CHOICES', $selected);
	}
	?>
	<select name="<?php echo $this->propertyName;?>" id="<?php echo $this->propertyName;?>" class="join-select form-select">
		<?php if ($this->getPropertyDefinition('defaultlabel')) { ?>
			<option value="0"><?php echo hsc($this->getPropertyDefinition('defaultlabel'));?></option>
		<?php } ?>
		<?php echo KenedoHtml::getSelectOptionTags($storedOnly, array($selected => true));?>
		<?php echo KenedoHtml::getSelectOptionTags($formChoices, array($selected => true));?>
	</select>
	<?php
	return;
}

$groupField = $this->getPropertyDefinition('groupby');

// A remote picker renders the stored selection only and searches the rest on the server.
$remotePicker = $this->usesRemotePicker();

// Get the joined items
$ungroupedItems = $remotePicker
	? $this->getSelectedRecordOnly(!empty($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : 0)
	: $this->getParentModelRecords();

if (!is_array($ungroupedItems)) {
	$ungroupedItems = array();
}

// Group if necessary
if ($groupField) {
	$joinedRecords = $this->groupItems($ungroupedItems, $groupField);
}
else {
	$joinedRecords = $ungroupedItems;
}

// Get the selected value
$value = !empty($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : 0;
if (!empty($value) || $value === 0) {
	$selected = $value;
}
elseif ($this->getPropertyDefinition('default')) {
	$selected = $this->getPropertyDefinition('default');
}
else {
	$selected = 0;
}

$outputValue = '';
$selectedExists = false;
foreach ($ungroupedItems as $item) {
	if ($item->{$this->getPropertyDefinition('propNameKey')} == $selected) {
		$outputValue = $this->getOptionLabel($item);
		$selectedExists = true;
	}
}

// A select ALWAYS displays and posts something - so when the stored value matches no option, the
// browser silently shows the first one and the next save writes it. That is how a no-op Apply on
// the config form wrote language_tag over a NULL it never read (diary 2026-08-10). On an EDIT
// form the select must render what was loaded: an explicit none-option for an empty value ('0'
// posts back as NULL via getDataFromRequest), or the raw stored value when it is not among the
// current choices (an inactive language, a deleted record) - never a silent first-option lie.
// Create forms keep the old behavior: no stored value exists, preselecting the first option (or
// the declared default) is the wanted convenience there.
$isEditForm = !empty($this->data->id);
$renderNoneOption = ($isEditForm && !$selectedExists && !$this->getPropertyDefinition('defaultlabel'));
?>

<?php if ($this->getPropertyDefinition('lockedAfterStore') && !empty($this->data->{$this->propertyName})) { ?>

	<input type="hidden" name="<?php echo $this->propertyName;?>" id="<?php echo $this->propertyName;?>" value="<?php echo hsc($this->data->{$this->propertyName});?>">
	<div class="output-value"><?php echo hsc($outputValue);?></div>

<?php } else { ?>

	<select name="<?php echo $this->propertyName;?>" id="<?php echo $this->propertyName;?>" class="join-select form-select"<?php if ($remotePicker) { $pickerSearch = $this->getPickerSearch(); ?> data-picker-search-url="<?php echo hsc($this->getPickerSearchUrl());?>" data-picker-min-chars="<?php echo (int) $pickerSearch['minChars'];?>"<?php } ?>>
		<?php if ($this->getPropertyDefinition('defaultlabel')) { ?>
			<option value="0"><?php echo hsc($this->getPropertyDefinition('defaultlabel'));?></option>
		<?php } ?>
		<?php if ($renderNoneOption) { ?>
			<?php if (empty($selected)) { ?>
				<option value="0" selected="selected"><?php echo hsc(KText::_('JOIN_NONE_SELECTED'));?></option>
			<?php } else { ?>
				<option value="<?php echo hsc($selected);?>" selected="selected"><?php echo hsc(KText::sprintf('JOIN_STORED_VALUE_NOT_IN_CHOICES', $selected));?></option>
			<?php } ?>
		<?php } ?>

		<?php
		foreach ($joinedRecords as $key=>$joinedRecord) {

			if (is_array($joinedRecord)) {
				?>
				<optgroup label="<?php echo hsc($key);?>">
					<?php foreach ($joinedRecord as $record) { ?>
						<option <?php echo ($selected == $record->{$this->getPropertyDefinition('propNameKey')}) ? 'selected="selected"':''; ?> value="<?php echo hsc($record->{$this->getPropertyDefinition('propNameKey')});?>">
							<?php echo hsc($this->getOptionLabel($record));?>
						</option>
					<?php } ?>
				</optgroup>
				<?php
			}
			else {
				?>
				<option <?php echo ($selected == $joinedRecord->{$this->getPropertyDefinition('propNameKey')}) ? 'selected="selected"':''; ?> value="<?php echo hsc($joinedRecord->{$this->getPropertyDefinition('propNameKey')});?>">
					<?php echo hsc($this->getOptionLabel($joinedRecord));?>
				</option>
				<?php
			}

		}
		?>
	</select>

<?php } ?>