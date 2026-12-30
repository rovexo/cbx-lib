<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The colour as a swatch (it opens the colour picker under it), its hex code in a field to type
 * into, and - where the browser has one - an eyedropper that picks a colour from the screen. The
 * field's data-hex-error is what questions.js shows when it is left with no colour in it.
 *
 * The picker is drawn by the script module configbox/colorpicker into the panel the swatch names in
 * aria-controls; the panel's data-color is the colour it starts from, its data-label-* what a screen
 * reader says for the picker's two parts.
 *
 * @var $this ConfigboxViewQuestion_Colorpicker
 */
$questionId = intval($this->question->id);
$inputId = 'input-'.$this->questionCssId;
$this->labelFor = $inputId;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div class="cb-panel-field">

	<div class="cb-field-row">
		<button type="button" class="cb-swatch-preview color-picker-output trigger-show-colorpicker" style="background-color: <?php echo hsc($this->selection);?>"
			aria-label="<?php echo hsc(KText::_('Change colour'));?>" aria-expanded="false" aria-controls="color-picker-<?php echo $questionId;?>"
			<?php echo ($this->disableControl) ? 'disabled' : '';?>></button>
		<input type="text" class="cb-field cb-field-mono color-picker-hex" id="<?php echo hsc($inputId);?>" value="<?php echo hsc($this->selection);?>" maxlength="7" spellcheck="false" autocomplete="off"
			<?php echo $this->getFieldLabelAttributes();?>
			aria-describedby="question-error-<?php echo $questionId;?>"
			data-hex-error="<?php echo hsc(KText::_('COLORPICKER_HEX_ERROR', 'Enter a colour like #0E5A5E.'));?>"
			<?php echo ($this->disableControl) ? 'disabled' : '';?> />
		<button type="button" class="cb-field-btn trigger-pick-screen-color" aria-label="<?php echo hsc(KText::_('COLORPICKER_EYEDROPPER', 'Pick a colour from the screen'));?>" hidden <?php echo ($this->disableControl) ? 'disabled' : '';?>><?php echo ConfigboxStorefrontIconHelper::get('eyedropper');?></button>
	</div>

	<div class="cb-colorpicker-panel cb-panel" id="color-picker-<?php echo $questionId;?>" hidden
		data-color="<?php echo hsc($this->selection);?>"
		data-label-area="<?php echo hsc(KText::_('COLORPICKER_AREA', 'Saturation and brightness'));?>"
		data-label-hue="<?php echo hsc(KText::_('COLORPICKER_HUE', 'Hue'));?>"></div>

	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
