<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuestion_Radiobuttons */
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?> role="radiogroup" <?php echo $this->getGroupLabelAttributes();?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<?php // The tiles' columns follow this frame's width - the questions' column - not the screen's (configurator.css, a container query). A frame of its own: a container holds position: fixed inside it, and the question's dialogs must not be. ?>
	<div class="cb-answers-frame">
		<div class="cb-answers<?php echo $this->hasAnswerPictures ? ' cb-answers-pictures' : '';?>">

			<?php foreach ($this->answers as $answerPresentation) {
				$this->currentAnswer = $answerPresentation;
				$answer = $answerPresentation->answer; ?>

				<div id="<?php echo hsc($answerPresentation->cssId);?>" class="<?php echo hsc($answerPresentation->getCssClasses());?>">

					<label class="cb-tile<?php echo $this->hasAnswerPictures ? ' cb-tile-stacked' : '';?>" for="answer-input-<?php echo intval($answer->id);?>">

						<input class="cb-tile-input"
							name="question-<?php echo intval($this->question->id);?>"
							id="answer-input-<?php echo intval($answer->id);?>"
							value="<?php echo intval($answer->id);?>"
							type="radio"
							<?php echo ($answerPresentation->isSelected) ? 'checked' : '';?>
							<?php echo ($answerPresentation->disableControl) ? 'disabled' : '';?>
							<?php echo $this->getAnswerInputDescription();?>
						/>

						<?php if ($this->hasAnswerPictures) { ?>
							<span class="cb-tile-picture"><?php if ($answerPresentation->optionImageSrc) { ?><img src="<?php echo $answerPresentation->optionImageSrc;?>" alt="" /><?php } ?></span>
						<?php } ?>

						<span class="cb-tile-text">
							<span class="answer-title"><?php echo hsc($answer->title);?></span>
							<?php echo $this->getViewOutput('answer_pricing');?>
							<?php echo $this->getViewOutput('answer_note');?>
						</span>

						<?php echo ConfigboxStorefrontIconHelper::getTileCheck();?>

					</label>

					<?php echo $this->getViewOutput('answer_extras');?>

				</div>

			<?php } ?>

		</div>
	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
