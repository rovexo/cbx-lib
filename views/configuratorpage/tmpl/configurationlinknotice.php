<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What a visitor should know about the link they opened: the inside of the note above the questions. The script
 * configbox/configurationlinks puts it into .cb-configuration-link-notice, brings the visitor to a question
 * (.trigger-show-link-question with data-question-id and data-page-id) and closes the note
 * (.trigger-close-configuration-link-notice).
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<?php echo ConfigboxStorefrontIconHelper::get('info');?>
<div class="cb-configuration-link-notice-body">
	<strong><?php echo hsc($this->linkNotice['title']);?></strong>
	<p><?php echo hsc($this->linkNotice['text']);?></p>
	<?php if ($this->linkNotice['questions']) { ?>
		<ul>
			<?php foreach ($this->linkNotice['questions'] as $question) { ?>
				<?php $label = $question['title'].($question['selection'] === '' ? '' : ': '.$question['selection']);?>
				<li>
					<?php if ($question['applies']) { ?>
						<button type="button" class="cb-link cb-link-inline trigger-show-link-question" data-question-id="<?php echo (int) $question['questionId'];?>" data-page-id="<?php echo (int) $question['pageId'];?>"><?php echo hsc($label);?></button>
					<?php } else { ?>
						<?php echo hsc($label);?>
					<?php } ?>
				</li>
			<?php } ?>
		</ul>
	<?php } ?>
</div>
<button type="button" class="cb-icon-btn trigger-close-configuration-link-notice" aria-label="<?php echo hsc(KText::_('CONFIGURATION_LINK_NOTICE_CLOSE', 'Close this note'));?>"><?php echo ConfigboxStorefrontIconHelper::get('close');?></button>
