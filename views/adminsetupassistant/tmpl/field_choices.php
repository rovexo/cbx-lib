<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A choice field of a step as radio buttons, one per line with a hint under it ($this->choiceField: name, value,
 * label, choices value => array(label, hint)) - the step's fieldChoices instead of the Settings screen's dropdown.
 * The value posted is the same as the dropdown's.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$field = $this->choiceField;
?>
<div class="cb-sa-options cb-radio-stacked" role="radiogroup" aria-label="<?php echo hsc($field['label']);?>">
	<?php foreach ($field['choices'] as $choiceValue => $choice) {
		$id = 'cb-sa-option-'.$field['name'].'-'.preg_replace('/[^a-z0-9_-]/i', '', (string) $choiceValue);
		$choiceLabel = is_array($choice) ? (string) ($choice['label'] ?? $choice[0] ?? '') : (string) $choice;
		$hint = is_array($choice) ? (string) ($choice['hint'] ?? $choice[1] ?? '') : '';
		?>
		<div class="form-check cb-sa-option">
			<input class="form-check-input" type="radio" name="<?php echo hsc($field['name']);?>" id="<?php echo hsc($id);?>" value="<?php echo hsc((string) $choiceValue);?>"<?php echo ((string) $choiceValue === $field['value']) ? ' checked' : '';?><?php echo ($hint !== '') ? ' aria-describedby="'.hsc($id).'-hint"' : '';?>>
			<label class="form-check-label" for="<?php echo hsc($id);?>"><?php echo hsc($choiceLabel);?></label>
			<?php if ($hint !== '') { ?><div class="form-text cb-sa-option-hint" id="<?php echo hsc($id);?>-hint"><?php echo hsc($hint);?></div><?php } ?>
		</div>
	<?php } ?>
</div>
