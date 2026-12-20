<?php
defined('CB_VALID_ENTRY') or die();
/**
 * A drop zone that is also the file chooser's label, the upload's progress while it runs, and the
 * stored file with a button to remove it. questions.js (questionUpload) does the rest.
 *
 * @var $this ConfigboxViewQuestion_Upload
 */
$questionId = intval($this->question->id);
$fileInputId = 'upload-'.$questionId;
$this->labelFor = $fileInputId;
?>
<div id="<?php echo hsc($this->questionCssId);?>" class="<?php echo hsc($this->questionCssClasses);?>" <?php echo $this->questionDataAttributes;?>>

	<?php echo $this->getViewOutput('question_edit_buttons');?>

	<?php echo $this->getViewOutput('question_heading');?>

	<?php echo $this->getViewOutput('question_decoration');?>

	<?php // What questions.js (questionUpload) says before a file is sent, and when the upload gets no usable answer ?>
	<label class="cb-tile upload-drop-zone" for="<?php echo $fileInputId;?>"
		data-one-file-only="<?php echo hsc(KText::_('UPLOAD_ONE_FILE_ONLY', 'Choose one file only.'));?>"
		data-max-bytes="<?php echo intval($this->maxBytes);?>"
		data-too-large="<?php echo hsc($this->tooLargeText);?>"
		data-extensions="<?php echo hsc(implode(',', $this->extensions));?>"
		data-type-not-accepted="<?php echo hsc($this->typeNotAcceptedText);?>"
		data-upload-failed="<?php echo hsc(KText::_('UPLOAD_FAILED', 'The file could not be uploaded. Please try again.'));?>">
		<input type="file" class="cb-tile-input" id="<?php echo $fileInputId;?>"
			<?php echo $this->getFieldLabelAttributes(false);?>
			<?php echo ($this->acceptedTypes) ? 'accept="'.hsc($this->acceptedTypes).'"' : '';?>
			aria-describedby="question-error-<?php echo $questionId;?>"
			<?php echo ($this->disableControl) ? 'disabled' : '';?> />
		<span><?php echo sprintf(KText::_('UPLOAD_DROP_OR_CHOOSE', 'Drop a file here or %s'), '<span class="cb-link">'.hsc(KText::_('UPLOAD_CHOOSE_ONE', 'choose one')).'</span>');?></span>
		<?php if ($this->uploadLimitsText) { ?>
			<span class="cb-tile-aside"><?php echo hsc($this->uploadLimitsText);?></span>
		<?php } ?>
	</label>

	<div class="cb-tile upload-progress" hidden>
		<span class="cb-tile-text">
			<span class="upload-progress-name"></span>
			<span class="cb-tile-aside drop-zone-percentage"></span>
		</span>
		<span class="cb-progressbar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?php echo hsc(KText::_('UPLOAD_PROGRESS', 'Upload progress'));?>"><span class="drop-zone-progress"></span></span>
	</div>

	<div class="cb-tile upload-current-file"<?php echo ($this->selection) ? '' : ' hidden';?>>
		<?php echo ConfigboxStorefrontIconHelper::getTileCheck();?>
		<span class="file-name"><?php echo hsc($this->outputValue);?></span>
		<button type="button" class="cb-icon-btn trigger-remove-file" aria-label="<?php echo hsc(KText::_('UPLOAD_REMOVE_FILE', 'Remove the file'));?>" <?php echo ($this->disableControl) ? 'disabled' : '';?>><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
	</div>

	<?php echo $this->getViewOutput('validation_feedback');?>

</div>
