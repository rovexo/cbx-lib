<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyCurrencyselect
 */
$value = !empty($this->data->{$this->propertyName}) ? (int) $this->data->{$this->propertyName} : null;

$options = array();
$emptyLabel = $this->getPropertyDefinition('emptyLabel');
if ($emptyLabel !== null) {
	$options[''] = $emptyLabel;
}
$options += $this->getFormChoices($value);

$lockedReason = $this->getLockedReason($this->data);

if ($lockedReason !== '') {
	// Shown as it is, not offered: the value goes back unchanged, the reason says why.
	?>
	<input type="hidden" name="<?php echo hsc($this->propertyName);?>" value="<?php echo hsc((string) $value);?>">
	<?php echo KenedoHtml::getSelectField($this->propertyName.'_locked', $options, ($value !== null ? $value : ''), NULL, false, 'form-select cb-currency-locked', $this->propertyName.'_locked', array('disabled' => 'disabled', 'aria-describedby' => $this->propertyName.'-locked-reason'));?>
	<div class="form-text cb-currency-locked-reason" id="<?php echo hsc($this->propertyName);?>-locked-reason"><?php echo hsc($lockedReason);?></div>
	<?php
	return;
}

echo KenedoHtml::getSelectField($this->propertyName, $options, ($value !== null ? $value : ''), NULL, false, 'form-select cb-currency-select', $this->propertyName);
