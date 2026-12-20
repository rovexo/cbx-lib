<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The question's choices as chips. A choice written as `custom` is the chip "Other": it shows a
 * text field for the customer's own value, and that value is the selection.
 *
 * @var $this ConfigboxViewQuestion_Choices
 */
$questionId = intval($this->question->id);
$choices = array_values(array_filter(array_map('trim', explode("\n", (string) $this->question->choices)), 'strlen'));
$hasCustom = in_array('custom', $choices, true);

$choiceMade = trim((string) $this->selection);
$customValue = '';

// A selection that is none of the choices is the customer's own value
if ($choiceMade !== '' && $hasCustom && !in_array($choiceMade, $choices, true)) {
	$customValue = $choiceMade;
	$choiceMade = 'custom';
}
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div class="cb-chips" role="radiogroup" <?php echo $this->getGroupLabelAttributes();?>>
		<?php foreach ($choices as $key => $choice) { ?>
			<label class="cb-chip" for="choice-<?php echo $questionId.'-'.intval($key);?>">
				<input class="cb-tile-input configbox-choice-field"
					type="radio"
					id="choice-<?php echo $questionId.'-'.intval($key);?>"
					name="choice-<?php echo $questionId;?>"
					value="<?php echo hsc($choice);?>"
					<?php echo ($choiceMade === $choice) ? 'checked' : '';?>
					<?php echo ($this->disableControl || $this->question->isValidValue($choice) !== true && $choice !== 'custom') ? 'disabled' : '';?>
				/>
				<?php echo hsc(($choice === 'custom') ? KText::_('CHOICE_OTHER', 'Other') : $choice);?>
			</label>
		<?php } ?>
	</div>

	<?php if ($hasCustom) { ?>
		<div class="configbox-choice-custom<?php echo ($choiceMade === 'custom') ? ' is-open' : '';?>"<?php echo ($choiceMade === 'custom') ? '' : ' inert';?>>
			<div class="configbox-choice-custom-inner">
				<label class="cb-label" for="choice-custom-<?php echo $questionId;?>"><?php echo hsc(KText::_('CHOICE_OTHER_LABEL', 'Your own value'));?></label>
				<input class="cb-field configbox-choice-custom-field" type="text" id="choice-custom-<?php echo $questionId;?>" value="<?php echo hsc($customValue);?>" aria-describedby="question-error-<?php echo $questionId;?>" <?php echo ($this->disableControl) ? 'disabled' : '';?> />
			</div>
		</div>
	<?php } ?>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
