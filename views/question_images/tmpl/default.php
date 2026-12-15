<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewQuestion_Images */
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<div class="answers">

		<?php echo $this->getViewOutput('question_decoration');?>

		<div class="help-block validation-message-target">
			<?php echo ($this->hasValidationMessage) ? hsc($this->validationMessage) : '';?>
		</div>

		<div class="form-group row">

			<?php foreach ($this->answers as $answerPresentation) {
				$answer = $answerPresentation->answer; ?>

				<div id="<?php echo hsc($answerPresentation->cssId);?>" class="col-6 col-md-4 col-sm-3 <?php echo hsc($answerPresentation->getCssClasses());?>">

					<label>

						<?php if ($answer->option_picker_image) { ?>
							<span class="configbox-image-button-wrapper">
								<img class="<?php echo $answerPresentation->pickerPreloadCssClasses;?>" src="<?php echo $answerPresentation->pickerImageSrc;?>" alt="<?php echo hsc($answer->title);?>"<?php echo $answerPresentation->pickerPreloadAttributes;?> />
							</span>
						<?php } ?>

						<?php
						// The info icon sits INSIDE the title, glued to its last word (no whitespace in
						// between), so it stays on the title's line instead of wrapping under it. Being
						// inside the label, it would add "Details" to the input's name - aria-labelledby
						// names the input by the title text (and price) only. configurator.js stops a
						// click on the icon from selecting the answer.
						$hasInlineInfo = ($answerPresentation->description && in_array($answer->desc_display_method, array('tooltip', 'modal')));
						$labelledBy = 'answer-title-text-'.intval($answer->id).($this->showPricing ? ' answer-price-display-'.intval($answer->id) : '');
						?>
						<input
								name="question-<?php echo intval($this->question->id);?>"
								id="answer-input-<?php echo intval($answer->id);?>"
								value="<?php echo intval($answer->id);?>"
								type="<?php echo (count($this->question->answers) == 1) ? 'checkbox':'radio'; ?>"
							<?php echo ($hasInlineInfo) ? 'aria-labelledby="'.hsc($labelledBy).'"' : '';?>
							<?php echo ($answerPresentation->isSelected) ? 'checked="checked"' : '';?>
							<?php echo ($answerPresentation->disableControl) ? 'disabled="disabled"' : '';?>
						/>

						<span class="answer-title"><span class="answer-title-text" id="answer-title-text-<?php echo intval($answer->id);?>"><?php echo hsc($answer->title);?></span><?php if ($hasInlineInfo && $answer->desc_display_method == 'tooltip') {
							?><a class="fa fa-info-circle cb-popover answer-info-icon"
							   aria-label="<?php echo KText::_('Details');?>"
							   role="button"
							   tabindex="0"
							   data-toggle="popover"
							   data-trigger="focus"
							   data-placement="top"
							   data-html="true"
							   data-content="<?php echo hsc($answerPresentation->description);?>"></a><?php
						} elseif ($hasInlineInfo && $answer->desc_display_method == 'modal') {
							?><a class="fa fa-info-circle answer-info-icon"
							   aria-label="<?php echo KText::_('Details');?>"
							   role="button"
							   tabindex="0"
							   data-bs-toggle="modal"
							   data-bs-target="#answer-description-<?php echo intval($answer->id);?>"></a><?php
						} ?></span>

						<?php if ($this->showPricing) { ?>
							<span class="answer-price-display" id="answer-price-display-<?php echo intval($answer->id);?>">
								<span class="answer-price-wrapper" <?php echo ($answerPresentation->price == 0) ? 'style="display:none"':'';?>>
									<?php if ($answerPresentation->wasPrice != 0) { ?>
										<span class="answer-was-price answer-was-price-<?php echo intval($answer->id);?>"> <?php echo cbprice($answerPresentation->wasPrice);?></span>
									<?php } ?>
									<span class="answer-price answer-price-<?php echo intval($answer->id);?>"> <?php echo cbprice($answerPresentation->price);?></span>
									<span class="answer-price-label answer-price-label-<?php echo intval($answer->id);?>"><?php echo hsc($this->priceLabel);?></span>
								</span>

								<span class="answer-price-recurring-wrapper" <?php echo ($answerPresentation->priceRecurring == 0) ? 'style="display:none"':'';?>>
									<?php if ($answerPresentation->wasPriceRecurring != 0) { ?>
										<span class="answer-was-price-recurring answer-was-price-recurring-<?php echo intval($answer->id);?>"> <?php echo cbprice($answerPresentation->wasPriceRecurring);?></span>
									<?php } ?>
									<span class="answer-price-recurring answer-price-recurring-<?php echo intval($answer->id);?>"><?php echo cbprice($answerPresentation->priceRecurring);?></span>
									<span class="answer-price-recurring-label answer-price-recurring-label-<?php echo intval($answer->id);?>"><?php echo hsc($this->priceLabelRecurring);?></span>
								</span>
							</span>
						<?php } ?>

					</label>

					<?php if ($this->canQuickEdit) echo ConfigboxQuickeditHelper::getAnswerEditButtons($answer);?>

					<?php if ($answerPresentation->description) { ?>

						<?php // The icons that open these are in the title, inside the label above. ?>
						<?php if ($answer->desc_display_method == 'modal') { ?>

							<div id="answer-description-<?php echo intval($answer->id);?>" class="modal answer-description-modal" tabindex="-1" aria-hidden="true">
								<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
									<div class="modal-content">
										<button type="button" class="close" data-bs-dismiss="modal" aria-label="<?php echo KText::_('Close');?>"><span aria-hidden="true">&times;</span></button>
										<div class="modal-body"><?php echo $answerPresentation->description;?></div>
									</div>
								</div>
							</div>

						<?php } ?>

					<?php } ?>

					<?php if ($answerPresentation->showAvailabilityInfo) { ?>
						<span class="xref-available"><?php echo hsc($answerPresentation->availabilityText);?></span>
					<?php } ?>

				</div>

			<?php } ?>

		</div>
	</div>
</div>