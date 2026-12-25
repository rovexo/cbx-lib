<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The chosen date in a read-only field, a button that opens the calendar under it (jQuery UI's
 * datepicker in #input-<id>, questions.js), and the earliest and latest date there are. Both hints are
 * always there, hidden while there is no such limit: a calculated one can appear with any answer.
 *
 * @var $this ConfigboxViewQuestion_Calendar
 */
$questionId = intval($this->question->id);
$this->labelFor = 'input-display-'.$questionId;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div class="cb-panel-field">

	<div class="cb-field-row">
		<input type="text" readonly class="cb-field trigger-show-calendar" id="input-display-<?php echo $questionId;?>"
			value="<?php echo ($this->selection) ? hsc($this->outputValue) : '';?>"
			placeholder="<?php echo hsc(KText::_('No date selected'));?>"
			<?php echo $this->getFieldLabelAttributes();?>
			aria-describedby="question-error-<?php echo $questionId;?>"
			<?php echo ($this->disableControl) ? 'disabled' : '';?> />
		<button type="button" class="cb-field-btn trigger-show-calendar" aria-label="<?php echo hsc(KText::_('Change date'));?>" aria-expanded="false" aria-controls="input-<?php echo $questionId;?>" <?php echo ($this->disableControl) ? 'disabled' : '';?>><?php echo ConfigboxStorefrontIconHelper::get('calendar');?></button>
	</div>

	<div class="cb-calendar cb-panel" id="input-<?php echo $questionId;?>" data-selection="<?php echo hsc($this->selection);?>"></div>

	</div>

	<p class="cb-hint cb-earliest-date"<?php echo ($this->earliestDate === '') ? ' hidden' : '';?>><?php echo sprintf(hsc(KText::_('CALENDAR_EARLIEST_DATE', 'Earliest date: %s')), '<span class="cb-limit-date">'.hsc($this->earliestDate).'</span>');?></p>
	<p class="cb-hint cb-latest-date"<?php echo ($this->latestDate === '') ? ' hidden' : '';?>><?php echo sprintf(hsc(KText::_('CALENDAR_LATEST_DATE', 'Latest date: %s')), '<span class="cb-limit-date">'.hsc($this->latestDate).'</span>');?></p>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
