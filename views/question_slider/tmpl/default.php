<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A range with a number box beside it (and the unit), the lowest and highest value under it. Rules
 * can move the limits while the customer configures (questions.js, questionSlider.onValidationChange).
 *
 * @var $this ConfigboxViewQuestion_Slider
 */
$questionId = intval($this->question->id);
$min = (empty($this->question->set_min_value) || $this->question->set_min_value == 'none') ? 0 : floatval($this->minValue);
$max = (empty($this->question->set_max_value) || $this->question->set_max_value == 'none') ? 100 : floatval($this->maxValue);
$step = (empty($this->question->slider_steps)) ? 1 : floatval($this->question->slider_steps);
$unit = ($this->question->unit) ? ' '.$this->question->unit : '';
$inputId = 'input-'.$this->questionCssId;
$this->labelFor = $inputId;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div class="cb-slider-row">

		<input type="range" class="cb-slider" id="cb-slider-<?php echo $questionId;?>"
			value="<?php echo floatval($this->selection);?>"
			min="<?php echo $min;?>"
			max="<?php echo $max;?>"
			step="<?php echo $step;?>"
			<?php echo $this->getFieldLabelAttributes(false);?>
			<?php echo ($this->disableControl) ? 'disabled' : '';?> />

		<?php // The range error's {min} and {max} are filled in by questions.js: rules move the limits ?>
		<input type="text" class="cb-field cb-field-number cb-slider-input" id="<?php echo hsc($inputId);?>" inputmode="decimal"
			value="<?php echo hsc($this->selection);?>"
			<?php echo $this->getFieldLabelAttributes();?>
			aria-label="<?php echo hsc(sprintf(KText::_('SLIDER_VALUE_LABEL', '%s, value'), $this->question->title));?>"
			data-unit="<?php echo hsc($unit);?>"
			data-range-error="<?php echo hsc(sprintf(KText::_('SLIDER_RANGE_ERROR', 'Enter a value between %s and %s.'), '{min}', '{max}'));?>"
			aria-describedby="question-error-<?php echo $questionId;?>"
			<?php echo ($this->disableControl) ? 'disabled' : '';?> />

		<?php if ($this->question->unit) { ?>
			<span class="cb-field-unit"><?php echo hsc($this->question->unit);?></span>
		<?php } ?>

	</div>

	<div class="cb-hint cb-slider-limits" aria-hidden="true">
		<span><span class="cb-slider-min"><?php echo hsc($min);?></span><?php echo hsc($unit);?></span>
		<span><span class="cb-slider-max"><?php echo hsc($max);?></span><?php echo hsc($unit);?></span>
	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
