<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A field that opens the list of answers, each row with its price - a listbox in the ARIA
 * pattern's sense: the arrow keys move a highlight (aria-activedescendant), Enter or Space chooses,
 * Escape closes without choosing. Each option keeps its radio input (out of the tab order and the
 * accessibility tree), which carries the answer's rule state and is what a click checks. From ten
 * answers on the list gets a search field, which keeps the focus while the arrows work the list.
 * configbox/questions.js (questionDropdown) does all of it and writes the chosen answer into the field.
 *
 * @var $this ConfigboxViewQuestion_Dropdown
 */
$questionId = intval($this->question->id);
$selected = null;
foreach ($this->answers as $answerPresentation) {
	if ($answerPresentation->isSelected) {
		$selected = $answerPresentation;
	}
}
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<div class="configbox-dropdown-field">

	<button type="button"
		class="configbox-dropdown-trigger"
		aria-haspopup="listbox"
		aria-expanded="false"
		aria-controls="configbox-dropdown-<?php echo $questionId;?>"
		aria-describedby="question-error-<?php echo $questionId;?>"
		<?php echo $this->getGroupLabelAttributes('configbox-dropdown-value-'.$questionId);?>
		<?php echo ($this->disableControl) ? 'disabled' : '';?>>
		<span class="configbox-dropdown-value" id="configbox-dropdown-value-<?php echo $questionId;?>" data-placeholder="<?php echo hsc(KText::_('Please choose'));?>"><?php echo hsc($selected ? $selected->answer->title : KText::_('Please choose'));?></span>
		<span class="cb-tile-aside configbox-dropdown-price"></span>
		<?php echo ConfigboxStorefrontIconHelper::get('chevron-down');?>
	</button>

	<div class="configbox-dropdown" id="configbox-dropdown-<?php echo $questionId;?>" role="listbox" tabindex="-1" <?php echo $this->getGroupLabelAttributes();?> hidden>

		<?php if (count($this->answers) >= 10) { ?>
			<div class="configbox-dropdown-search">
				<?php echo ConfigboxStorefrontIconHelper::get('search');?>
				<input type="search" aria-label="<?php echo hsc(KText::_('DROPDOWN_SEARCH_LABEL', 'Search the answers'));?>" placeholder="<?php echo hsc(KText::_('DROPDOWN_SEARCH_PLACEHOLDER', 'Search'));?>" autocomplete="off" />
			</div>
			<p class="cb-hint configbox-dropdown-empty" hidden><?php echo hsc(KText::_('DROPDOWN_SEARCH_NO_MATCH', 'No answer matches your search.'));?></p>
		<?php } ?>

		<?php foreach ($this->answers as $answerPresentation) {
			$this->currentAnswer = $answerPresentation;
			$answer = $answerPresentation->answer; ?>

			<div id="<?php echo hsc($answerPresentation->cssId);?>" class="<?php echo hsc($answerPresentation->getCssClasses());?>" role="option" aria-selected="<?php echo ($answerPresentation->isSelected) ? 'true' : 'false';?>"<?php echo ($answerPresentation->disableControl) ? ' aria-disabled="true"' : '';?>>

				<label class="cb-tile" for="answer-input-<?php echo intval($answer->id);?>">

					<input class="cb-tile-input" tabindex="-1" aria-hidden="true"
						name="question-<?php echo $questionId;?>"
						id="answer-input-<?php echo intval($answer->id);?>"
						value="<?php echo intval($answer->id);?>"
						type="radio"
						<?php echo ($answerPresentation->isSelected) ? 'checked' : '';?>
						<?php echo ($answerPresentation->disableControl) ? 'disabled' : '';?>
					/>

					<span class="cb-tile-text">
						<span class="answer-title"><?php echo hsc($answer->title);?></span>
						<?php echo $this->getViewOutput('answer_pricing');?>
					</span>

				</label>

				<?php echo $this->getViewOutput('answer_extras');?>

			</div>

		<?php } ?>
	</div>

	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
