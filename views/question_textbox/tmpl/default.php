<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A text or number field with its unit. A question that is the cart quantity gets − and + buttons.
 *
 * @var $this ConfigboxViewQuestion_Textbox
 */
$questionId = intval($this->question->id);
$inputId = 'input-'.$this->questionCssId;
$this->labelFor = $inputId;
$isQuantity = !empty($this->question->drives_cart_quantity);
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div class="cb-field-row<?php echo $isQuantity ? ' cb-stepper' : '';?>">

		<?php if ($isQuantity) { ?>
			<button type="button" class="cb-field-btn trigger-step-down" aria-label="<?php echo hsc(KText::_('QUANTITY_FEWER', 'One fewer'));?>" aria-controls="<?php echo hsc($inputId);?>" <?php echo ($this->disableControl) ? 'disabled' : '';?>>−</button>
		<?php } ?>

		<input class="cb-field" type="text" id="<?php echo hsc($inputId);?>" value="<?php echo hsc($this->selection);?>"
			<?php echo $this->getFieldLabelAttributes();?>
			aria-describedby="question-error-<?php echo $questionId;?>"
			<?php echo ($isQuantity) ? 'inputmode="numeric"' : '';?>
			<?php echo ($this->disableControl) ? 'disabled' : '';?> />

		<?php if ($isQuantity) { ?>
			<button type="button" class="cb-field-btn trigger-step-up" aria-label="<?php echo hsc(KText::_('QUANTITY_MORE', 'One more'));?>" aria-controls="<?php echo hsc($inputId);?>" <?php echo ($this->disableControl) ? 'disabled' : '';?>>+</button>
		<?php } ?>

		<?php if ($this->question->unit) { ?>
			<span class="cb-field-unit"><?php echo hsc($this->question->unit);?></span>
		<?php } ?>

	</div>

	<?php if ($isQuantity) { ?>
		<p class="cb-hint"><?php echo hsc(KText::_('QUANTITY_QUESTION_HINT', 'Sets the number of items in the cart'));?></p>
	<?php } ?>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
