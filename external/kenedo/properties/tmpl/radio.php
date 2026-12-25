<?php 
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyRadio
 */
$choices = $this->getPropertyDefinition('choices', array());
// Legacy - old name was items
if (count($choices) == 0) {
	$choices = $this->getPropertyDefinition('radios', array());
}

$options = array();
foreach ($choices as $key=>$item) {
	$options[$key] = $item;
}

if ($this->data->{$this->propertyName} or $this->data->{$this->propertyName} === '0' or $this->data->{$this->propertyName} === 0) {
	$value = $this->data->{$this->propertyName};
}
elseif($this->getPropertyDefinition('default')) {
	$value = $this->getPropertyDefinition('default');
}
else {
	$value = NULL;
}
// 'stacked' => true puts the choices one under the other as Bootstrap radios; 'choiceHints' (value => text) adds a
// quiet line under a choice ("Asked at the next checkout"). Without them, the classic row of radios.
if ($this->getPropertyDefinition('stacked', false)) {
	$hints = (array) $this->getPropertyDefinition('choiceHints', array());
	?>
	<div class="cb-radio-stacked" role="radiogroup" aria-label="<?php echo hsc((string) $this->getPropertyDefinition('label', ''));?>">
		<?php foreach ($options as $choiceValue => $choiceLabel) { ?>
			<?php $choiceId = $this->propertyName.'-choice-'.preg_replace('/[^a-z0-9_-]/i', '', ((string) $choiceValue !== '') ? (string) $choiceValue : 'none'); ?>
			<div class="form-check">
				<input class="form-check-input" type="radio" name="<?php echo hsc($this->propertyName);?>" id="<?php echo hsc($choiceId);?>" value="<?php echo hsc((string) $choiceValue);?>"<?php echo ((string) $value === (string) $choiceValue) ? ' checked' : '';?><?php echo !empty($hints[$choiceValue]) ? ' aria-describedby="'.hsc($choiceId).'-hint"' : '';?>>
				<label class="form-check-label" for="<?php echo hsc($choiceId);?>"><?php echo hsc($choiceLabel);?></label>
				<?php if (!empty($hints[$choiceValue])) { ?>
					<div class="form-text mt-0 cb-radio-stacked-hint" id="<?php echo hsc($choiceId);?>-hint"><?php echo hsc($hints[$choiceValue]);?></div>
				<?php } ?>
			</div>
		<?php } ?>
	</div>
	<?php
	return;
}

echo KenedoHtml::getRadioButtons($this->propertyName, $options, $value);
