<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Settings fields of a step ($this->fieldProperties), each with its label, the field, the line of help under it and
 * the place for its error message. Parts named by the step for a field (partsBefore, partsAfter) are drawn next to
 * it, once; a part in partsUnder is drawn inside the field, under its help. A choice field the step names in fieldChoices
 * is drawn as radio buttons (part field_choices), a Yes/No it names in fieldSwitches as a switch (part field_switch).
 * Fields the step names in fieldsInPart are drawn by that part, which takes the place of the first of them.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$step = $this->step;
?>
<div class="cb-sa-fields<?php echo ($this->fieldColumns > 1) ? ' cb-sa-fields--columns cb-sa-fields--'.(int) $this->fieldColumns : '';?>">
	<?php foreach ($this->fieldProperties as $property) {
		// A Yes/No never stored (NULL) counts as No wherever the store reads it, so it is drawn as off - not as the
		// property's default, and not as a switch or Yes/No pair with nothing chosen.
		if ($property->getType() === 'boolean' && property_exists($this->record, $property->propertyName) && $this->record->{$property->propertyName} === null) {
			$this->record->{$property->propertyName} = 0;
		}
		$property->setData($this->record);
		// Hidden on the Settings screen too (oss_mode or its Yes/No oss_registered, whichever the store is on). A field the
		// step shows and hides with another one (shownFor) is drawn all the same - hidden, so that it can come back.
		if ($property->isVisible() == false || ($property->applies($this->record) == false && !isset($this->shownFor[$property->propertyName]))) {
			continue;
		}
		// A field the step draws inside a part of its own (step fieldsInPart: the agents' table), the part in its place, once
		if (isset($step['fieldsInPart'][$property->propertyName])) {
			$partInPlace = $step['fieldsInPart'][$property->propertyName];
			if (!isset($this->partsDrawn[$partInPlace])) {
				$this->partsDrawn[$partInPlace] = true;
				$this->renderView($partInPlace);
			}
			continue;
		}
		// A part of the step drawn above this field (step partsBefore), once
		$partBefore = isset($step['partsBefore'][$property->propertyName]) ? $step['partsBefore'][$property->propertyName] : '';
		if ($partBefore !== '' && !isset($this->partsDrawn[$partBefore])) {
			$this->partsDrawn[$partBefore] = true;
			$this->renderView($partBefore);
		}
		$tooltip = (string) $property->getPropertyDefinition('tooltip', '');
		// A link of the Settings screen's help (the territories' "Open the map") would be left
		// as dead text by strip_tags() below: here it goes with its label.
		$tooltip = trim((string) preg_replace('#\s*<a\b[^>]*>.*?</a>#is', '', $tooltip));
		// The step says it in its own words (fieldHelps)
		if (in_array($property->propertyName, $this->replacedTooltips, true)) {
			$tooltip = '';
		}
		// The account pickers print their own hint under the list.
		if (in_array($property->getType(), array('approvalrecipients', 'quotepricers'), true)) {
			$tooltip = '';
		}
		// Shown only while another field of the step has one of some values (setupAssistant.js follows it).
		$shownFor = isset($this->shownFor[$property->propertyName]) ? $this->shownFor[$property->propertyName] : null;
		$isHidden = $shownFor && !in_array((string) $this->record->{$shownFor[0]}, $shownFor[1], true);
		$fieldHelp = isset($this->fieldHelps[$property->propertyName]) ? $this->fieldHelps[$property->propertyName] : '';
		$isNeeded = in_array($property->propertyName, $step['neededFields'], true);
		$errorId = 'cb-sa-error-'.$property->propertyName;
		// The step's own label (fieldLabels), else the Settings screen's
		$label = isset($this->fieldLabels[$property->propertyName]) ? (string) $this->fieldLabels[$property->propertyName] : (string) $property->getPropertyDefinition('label');
		$width = isset($this->fieldWidths[$property->propertyName]) ? ' cb-sa-field--'.$this->fieldWidths[$property->propertyName] : '';
		// A Yes/No drawn as a switch with its label beside it (step fieldSwitches)
		if (isset($this->fieldSwitches[$property->propertyName])) {
			$value = (string) (int) ($this->record->{$property->propertyName} ?? 0);
			$this->switchField = array('name' => $property->propertyName, 'value' => $value, 'label' => $label, 'errorId' => $errorId,
				'shownFor' => $shownFor, 'hidden' => $isHidden,
				'hint' => (string) ($this->fieldSwitches[$property->propertyName]['hint'] ?? ''), 'badge' => (string) ($this->fieldSwitches[$property->propertyName]['badge'] ?? ''),
				'offWarning' => (string) ($this->fieldSwitches[$property->propertyName]['offWarning'] ?? ''));
			$this->renderView('field_switch');
			continue;
		}
		?>
		<?php
		// Drawn as radio buttons: the property type's own look (a Yes/No's segmented buttons) is not wanted
		$cssClasses = isset($this->fieldChoices[$property->propertyName]) ? (string) preg_replace('/\bproperty-type-\S+/', 'property-type-choices', $property->renderCssClasses()) : $property->renderCssClasses();
		?>
		<div class="<?php echo hsc($cssClasses);?><?php echo ($isNeeded && strpos(' '.$cssClasses.' ', ' required ') === false) ? ' required' : '';?> cb-sa-field<?php echo hsc($width);?><?php echo ($fieldHelp !== '') ? ' cb-sa-field--own-help' : '';?>" data-property="<?php echo hsc($property->propertyName);?>" data-label="<?php echo hsc($label);?>"<?php if ($shownFor) { ?> data-shown-for="<?php echo hsc($shownFor[0]);?>" data-shown-for-values="<?php echo hsc(json_encode($shownFor[1]));?>"<?php } ?><?php echo $isHidden ? ' hidden' : '';?>>
			<div class="property-label"><?php echo hsc($label);?><?php if ($isNeeded) { ?><span class="visually-hidden cb-sa-needed"> <?php echo KText::_('SETUP_FIELD_NEEDED', 'needed');?></span><?php } ?></div>
			<?php if (isset($this->fieldChoices[$property->propertyName])) {
				// Radio buttons with a hint each instead of the dropdown (step fieldChoices)
				$value = isset($this->record->{$property->propertyName}) ? (string) $this->record->{$property->propertyName} : (string) $property->getPropertyDefinition('default', '');
				$this->choiceField = array('name' => $property->propertyName, 'value' => $value, 'label' => $label, 'choices' => $this->fieldChoices[$property->propertyName]);
				?>
				<div class="property-body"><?php $this->renderView('field_choices'); ?></div>
			<?php } elseif (isset($this->keyFields[$property->propertyName]) && $property instanceof KenedoPropertySecret) {
				// A provider's key as drawn: stored with Replace, checked in place (part field_key)
				$this->keyField = $this->keyFields[$property->propertyName] + array('name' => $property->propertyName, 'label' => $label, 'state' => $property->getFormState(), 'errorId' => $errorId);
				?>
				<div class="property-body"><?php $this->renderView('field_key'); ?></div>
			<?php } else { ?>
				<div class="property-body"><?php echo $property->getBodyAdmin();?></div>
			<?php } ?>
			<?php if ($fieldHelp !== '') { ?><div class="form-text cb-sa-field-help"><?php echo hsc($fieldHelp);?></div><?php } ?>
			<?php if ($tooltip !== '') { ?><div class="form-text cb-sa-field-help"><?php echo strip_tags($tooltip, '<br><strong><em>');?></div><?php } ?>
			<div class="cb-sa-field-error text-danger" id="<?php echo hsc($errorId);?>" role="alert"></div>
			<?php
			// A part of the step drawn inside the field, under its help (step partsUnder: "Found on your site")
			if (isset($step['partsUnder'][$property->propertyName])) {
				$this->renderView($step['partsUnder'][$property->propertyName]);
			}
			?>
		</div>
		<?php
		// A part of the step drawn under this field (step partsAfter), once
		$partAfter = isset($step['partsAfter'][$property->propertyName]) ? $step['partsAfter'][$property->propertyName] : '';
		if ($partAfter !== '' && !isset($this->partsDrawn[$partAfter])) {
			$this->partsDrawn[$partAfter] = true;
			$this->renderView($partAfter);
		}
		?>
	<?php } ?>
</div>
