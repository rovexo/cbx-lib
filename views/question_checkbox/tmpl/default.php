<?php
defined('CB_VALID_ENTRY') or die();
/**
 * One answer, on or off: a tile with a check box, bound to the question's first answer.
 *
 * @var $this ConfigboxViewQuestion_Checkbox
 */
$answerPresentation = reset($this->answers);

// Its answer is not made yet, or not published: there is nothing to tick
if (!$answerPresentation) {
	return;
}

$answer = $answerPresentation->answer;
$this->currentAnswer = $answerPresentation;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?> role="group" <?php echo $this->getGroupLabelAttributes();?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div id="<?php echo hsc($answerPresentation->cssId);?>" class="<?php echo hsc($answerPresentation->getCssClasses());?>">

		<label class="cb-tile" for="answer-input-<?php echo intval($answer->id);?>">

			<input class="cb-tile-box"
				name="question-<?php echo intval($this->question->id);?>"
				id="answer-input-<?php echo intval($answer->id);?>"
				value="<?php echo intval($answer->id);?>"
				type="checkbox"
				<?php echo $this->getAnswerInputDescription('question-error-'.intval($this->question->id));?>
				<?php echo ($answerPresentation->isSelected) ? 'checked' : '';?>
				<?php echo ($answerPresentation->disableControl) ? 'disabled' : '';?>
			/>

			<span class="cb-tile-text">
				<span class="answer-title"><?php echo hsc($answer->title);?></span>
				<?php echo $this->getViewOutput('answer_pricing');?>
				<?php echo $this->getViewOutput('answer_note');?>
			</span>

		</label>

		<?php echo $this->getViewOutput('answer_extras');?>

	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
