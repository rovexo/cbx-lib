<?php
defined('CB_VALID_ENTRY') or die();
/**
 * @var $this KenedoPropertyQuestiontype
 *
 * A new question picks its type from the whole list. A saved question shows the type it has and
 * offers only the types its class declares compatible (see KenedoPropertyQuestiontype); when there
 * are none, the type is plain text with a hidden field carrying it, so the form still posts the
 * value the rest of the form's appliesWhen conditions read.
 */
$choices = $this->getChoices();
$isEditForm = !empty($this->data->id);
$storedType = $isEditForm ? $this->getStoredType($this->data) : '';

$posted = $this->data->{$this->propertyName};
$posted = ($posted === null) ? '' : (string) $posted;

if ($storedType !== '') {

	$options = $this->getChoicesForStoredType($storedType);

	// A compatible type picked before another field refused the save stays picked on the redisplay;
	// anything else shows what is stored.
	$value = (array_key_exists($posted, $options)) ? $posted : $storedType;

	if (count($options) > 1) {

		$alternatives = $options;
		unset($alternatives[$storedType]);

		echo KenedoHtml::getSelectField($this->propertyName, $options, $value, NULL, false, 'form-select');
		echo '<div class="form-text cb-questiontype-note">'.hsc(KText::sprintf('QUESTION_TYPE_LOCKED_NOTE_COMPATIBLE', implode(', ', $alternatives))).'</div>';

	}
	else {

		echo '<input type="hidden" name="'.hsc($this->propertyName).'" value="'.hsc($storedType).'" />';
		echo '<div class="form-control-plaintext cb-questiontype-fixed"><strong>'.hsc($options[$storedType]).'</strong></div>';
		echo '<div class="form-text cb-questiontype-note">'.hsc(KText::_('QUESTION_TYPE_LOCKED_NOTE')).'</div>';

	}

}
else {

	// A new question: the dropdown as it always was - the declared default when nothing is posted yet.
	if ($posted !== '') {
		$value = $posted;
	}
	elseif ($this->getPropertyDefinition('default')) {
		$value = $this->getPropertyDefinition('default');
	}
	else {
		$value = NULL;
	}

	echo KenedoHtml::getSelectField($this->propertyName, $choices, $value, NULL, false, 'form-select');

}
