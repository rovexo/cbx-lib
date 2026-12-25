<?php
defined('CB_VALID_ENTRY') or die();

/**
 * @var $this KenedoPropertyBoolean
 */

if (isset($this->data->{$this->propertyName})) {
	$value = $this->data->{$this->propertyName};
}
elseif($this->getPropertyDefinition('default', NULL) !== NULL) {
	$value = $this->getPropertyDefinition('default');
}
else {
	$value = 0;
}

// 'choiceLabels' (value => label, in the order shown) asks for two worded choices as plain radio buttons, one under the
// other, instead of the Yes/No switch - for a boolean whose two values read better as what they mean ("The net price" /
// "The net price plus the first tax"). The value stored stays 1 or 0.
$choiceLabels = $this->getPropertyDefinition('choiceLabels', NULL);
if (is_array($choiceLabels) && count($choiceLabels) === 2) {
	?>
	<div class="cb-boolean-choices" role="radiogroup" aria-label="<?php echo hsc((string) $this->getPropertyDefinition('label', ''));?>">
		<?php foreach ($choiceLabels as $choiceValue => $choiceLabel) { ?>
			<?php $choiceId = $this->propertyName.'-choice-'.(int) $choiceValue; ?>
			<div class="form-check">
				<input class="form-check-input" type="radio" name="<?php echo hsc($this->propertyName);?>" id="<?php echo hsc($choiceId);?>" value="<?php echo (int) $choiceValue;?>"<?php echo ((string) (int) $value === (string) (int) $choiceValue) ? ' checked' : '';?>>
				<label class="form-check-label" for="<?php echo hsc($choiceId);?>"><?php echo hsc($choiceLabel);?></label>
			</div>
		<?php } ?>
	</div>
	<?php
	return;
}

echo KenedoHtml::getRadioButtons($this->propertyName, array('1'=>KText::_('CBYES'), '0'=>KText::_('CBNO')), $value );
