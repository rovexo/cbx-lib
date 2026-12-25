<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyCheckboxes
 *
 * One checkbox per choice, with its note under the label. The hidden marker makes "nothing ticked" an empty set.
 * A store overrides this template in its customization folder as properties/tmpl/checkboxes.php.
 */

$value  = isset($this->data->{$this->propertyName}) ? $this->data->{$this->propertyName} : $this->getPropertyDefinition('default', '');
$chosen = KenedoPropertyCheckboxes::splitValue($value);
$notes  = $this->getChoiceNotes();
?>
<input type="hidden" name="<?php echo hsc($this->propertyName);?>_submitted" value="1" />

<div class="kenedo-checkboxes" role="group" aria-label="<?php echo hsc($this->getPropertyDefinition('label', ''));?>">
	<?php foreach ($this->getChoices() as $key => $label) {
		$fieldId = $this->propertyName.'_'.preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $key); ?>
		<div class="form-check kenedo-checkboxes-choice" data-choice="<?php echo hsc($key);?>">
			<input class="form-check-input" type="checkbox" name="<?php echo hsc($this->propertyName);?>[]" value="<?php echo hsc($key);?>" id="<?php echo hsc($fieldId);?>" <?php echo in_array((string) $key, $chosen, true) ? 'checked="checked"' : '';?> />
			<label class="form-check-label" for="<?php echo hsc($fieldId);?>">
				<?php echo hsc($label);?>
				<?php if (!empty($notes[$key])) { ?>
					<span class="form-text d-block mt-0"><?php echo hsc($notes[$key]);?></span>
				<?php } ?>
			</label>
		</div>
	<?php } ?>
</div>
