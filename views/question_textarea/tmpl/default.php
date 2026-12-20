<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuestion_Textarea */
$inputId = 'input-'.$this->questionCssId;
$this->labelFor = $inputId;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<textarea class="cb-field" id="<?php echo hsc($inputId);?>" rows="<?php echo intval($this->rows);?>"
		<?php echo $this->getFieldLabelAttributes();?>
		aria-describedby="question-error-<?php echo intval($this->question->id);?>"
		<?php echo ($this->disableControl) ? 'disabled' : '';?>><?php echo hsc($this->selection);?></textarea>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
