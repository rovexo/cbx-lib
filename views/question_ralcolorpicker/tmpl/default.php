<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The chosen RAL colour in a field that opens a dialog: colour groups as chips, the colours as
 * swatches. questions.js (questionRalColorpicker) filters, picks and writes the choice back.
 *
 * @var $this ConfigboxViewQuestion_Ralcolorpicker
 */
$questionId = intval($this->question->id);
$selected = $this->ralColors[$this->selectedColorId] ?? null;
$dialogId = 'ralcolor-modal-'.$questionId;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" data-selection-group-id="<?php echo intval($this->selectedColorGroupId);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<button type="button" class="cb-tile ral-color-picker-output trigger-show-ralcolorpicker" aria-haspopup="dialog" aria-controls="<?php echo $dialogId;?>"
		<?php echo $this->getGroupLabelAttributes('ral-color-picker-text-'.$questionId);?>
		aria-describedby="question-error-<?php echo $questionId;?>"
		<?php echo ($this->disableControl) ? 'disabled' : '';?>>
		<span class="ral-color-picker-value">
			<span class="cb-swatch-preview" style="background-color: <?php echo hsc($selected ? $selected['hex'] : 'transparent');?>"></span>
			<span class="ral-color-picker-text" id="ral-color-picker-text-<?php echo $questionId;?>" data-placeholder="<?php echo hsc(KText::_('Please choose'));?>"><?php echo hsc($selected ? $this->getColorName($this->selectedColorId) : KText::_('Please choose'));?></span>
		</span>
		<span class="cb-tile-aside"><?php echo hsc(KText::_('RAL_CHANGE', 'Change'));?></span>
	</button>

	<input class="ral-color-input" type="hidden" value="<?php echo hsc($this->selection);?>" />

	<?php echo $this->getViewOutput('validation_feedback');?>

	<div id="<?php echo $dialogId;?>" data-id="<?php echo $questionId;?>" class="modal fade" tabindex="-1" aria-labelledby="<?php echo $dialogId;?>-title" aria-hidden="true">
		<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
			<div class="modal-content">
				<div class="modal-header">
					<h2 class="modal-title" id="<?php echo $dialogId;?>-title"><?php echo hsc(KText::_('Change RAL color'));?></h2>
					<button type="button" class="cb-icon-btn" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('Close'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
				</div>
				<div class="modal-body">
					<div class="cb-chips ral-color-groups" role="group" aria-label="<?php echo hsc(KText::_('Color Group'));?>">
						<?php foreach ($this->ralColorGroups as $groupId => $groupName) { ?>
							<button type="button" class="cb-chip trigger-filter-ral-colors" data-group-id="<?php echo intval($groupId);?>" aria-pressed="<?php echo ($groupId == $this->selectedColorGroupId) ? 'true' : 'false';?>"><?php echo hsc($groupName);?></button>
						<?php } ?>
					</div>
					<div class="ral-color-group-colors">
						<?php foreach ($this->ralColors as $color) { ?>
							<button type="button" class="cb-swatch ral-color trigger-pick-ral-color"
								data-group-id="<?php echo hsc(substr($color['code'], 0, 1));?>"
								data-color-id="<?php echo hsc($color['code']);?>"
								data-hex="<?php echo hsc($color['hex']);?>"
								style="background-color: <?php echo hsc($color['hex']);?>"
								aria-pressed="<?php echo ($color['code'] == $this->selectedColorId) ? 'true' : 'false';?>"
								aria-label="<?php echo hsc($this->getColorName($color['code']));?>"
								title="<?php echo hsc($this->getColorName($color['code']));?>"
								<?php echo ($this->selectedColorGroupId && substr($color['code'], 0, 1) != $this->selectedColorGroupId) ? 'hidden' : '';?>></button>
						<?php } ?>
					</div>
					<p class="cb-hint ral-color-name" aria-live="polite" data-placeholder="<?php echo hsc(KText::_('Please choose'));?>"><?php echo hsc($selected ? $this->getColorName($this->selectedColorId) : KText::_('Please choose'));?></p>
				</div>
			</div>
		</div>
	</div>

</div>
