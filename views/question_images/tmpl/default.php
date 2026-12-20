<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Answers as picture tiles - the picker image on top, title and price below. With one answer only,
 * the question is an on/off choice: one wide tile with a check box.
 *
 * @var $this ConfigboxViewQuestion_Images
 */
$isSingle = (count($this->answers) == 1);
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?> <?php echo $isSingle ? 'role="group"' : 'role="radiogroup"';?> <?php echo $this->getGroupLabelAttributes();?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<?php // The tiles' columns follow this frame's width - the questions' column - not the screen's (configurator.css, a container query). A frame of its own: a container holds position: fixed inside it, and the question's dialogs must not be. ?>
	<div class="cb-answers-frame">
		<div class="cb-answers<?php echo $isSingle ? '' : ' cb-answers-pictures';?>">

			<?php foreach ($this->answers as $answerPresentation) {
				$this->currentAnswer = $answerPresentation;
				$answer = $answerPresentation->answer; ?>

				<div id="<?php echo hsc($answerPresentation->cssId);?>" class="<?php echo hsc($answerPresentation->getCssClasses());?>">

					<label class="cb-tile <?php echo $isSingle ? 'cb-tile-single' : 'cb-tile-stacked';?>" for="answer-input-<?php echo intval($answer->id);?>">

						<?php if (!$isSingle) { ?>
							<input class="cb-tile-input"
								name="question-<?php echo intval($this->question->id);?>"
								id="answer-input-<?php echo intval($answer->id);?>"
								value="<?php echo intval($answer->id);?>"
								type="radio"
								<?php echo ($answerPresentation->isSelected) ? 'checked' : '';?>
								<?php echo ($answerPresentation->disableControl) ? 'disabled' : '';?>
								<?php echo $this->getAnswerInputDescription();?>
							/>
						<?php } ?>

						<span class="cb-tile-picture">
							<?php if ($answer->option_picker_image) { ?>
								<img class="<?php echo $answerPresentation->pickerPreloadCssClasses;?>" src="<?php echo $answerPresentation->pickerImageSrc;?>" alt=""<?php echo $answerPresentation->pickerPreloadAttributes;?> />
							<?php } elseif ($answerPresentation->optionImageSrc) { ?>
								<img src="<?php echo $answerPresentation->optionImageSrc;?>" alt="" />
							<?php } ?>
						</span>

						<span class="cb-tile-text">
							<span class="answer-title"><?php echo hsc($answer->title);?></span>
							<?php echo $this->getViewOutput('answer_pricing');?>
							<?php echo $this->getViewOutput('answer_note');?>
						</span>

						<?php if ($isSingle) { ?>
							<input class="cb-tile-box"
								name="question-<?php echo intval($this->question->id);?>"
								id="answer-input-<?php echo intval($answer->id);?>"
								value="<?php echo intval($answer->id);?>"
								type="checkbox"
								<?php echo ($answerPresentation->isSelected) ? 'checked' : '';?>
								<?php echo ($answerPresentation->disableControl) ? 'disabled' : '';?>
								<?php echo $this->getAnswerInputDescription();?>
							/>
						<?php } else { ?>
							<?php echo ConfigboxStorefrontIconHelper::getTileCheck();?>
						<?php } ?>

					</label>

					<?php echo $this->getViewOutput('answer_extras');?>

				</div>

			<?php } ?>

		</div>
	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
