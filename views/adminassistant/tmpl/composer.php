<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The bottom of the panel: what the next message is about (the context chip - this screen, or what was pointed at in
 * the builder; × drops it), the images for the next message, the box with the paperclip and the send button (a stop
 * button while the assistant works), and the footer: the model, and that changes are backed up first.
 *
 * Hooks: .cb-assistant-context, .cb-assistant-context-chip, .cb-assistant-composer, .cb-assistant-input,
 * .cb-assistant-send, .cb-assistant-stop-compose, .cb-assistant-attach, .cb-assistant-file, .cb-assistant-attachments.
 *
 * @var ConfigboxViewAdminassistant $this
 */
?>
<form class="cb-assistant-composer" method="post">

	<div class="cb-assistant-context"></div>

	<label class="visually-hidden" for="cb-assistant-input"><?php echo hsc(KText::_('Message to the assistant'));?></label>

	<?php // Images waiting to go with the next message. They are uploaded the moment they are
	      // added, so a file the assistant cannot use is refused while the admin is still
	      // looking at it - not minutes later inside a turn. ?>
	<ul class="cb-assistant-attachments" hidden aria-label="<?php echo hsc(KText::_('ASSISTANT_FILES_NEXT', 'Files for your next message'));?>"></ul>

	<?php // The box and the buttons are ONE field: the textarea grows to fit what is typed (fitComposer), and the
	      // buttons have their corners in it. ?>
	<div class="cb-assistant-composer-box">

		<textarea id="cb-assistant-input" class="cb-assistant-input" rows="2"
			placeholder="<?php echo hsc(KText::_('ASSISTANT_PLACEHOLDER', 'Ask, or tell me what to change…'));?>"></textarea>

		<div class="cb-assistant-composer-row">

			<button type="button" class="cb-assistant-icon-button cb-assistant-attach"
				title="<?php echo hsc(KText::_('ASSISTANT_ADD_FILE_HINT', 'Add a picture or file - or paste one, or drop it on the panel'));?>"
				aria-label="<?php echo hsc(KText::_('ASSISTANT_ADD_FILE', 'Add a picture or file'));?>">
				<?php echo ConfigboxViewAdminassistant::getIcon('clip');?>
			</button>

			<?php // No "accept": what is taken depends on the store's own fields, and the server says so at once. ?>
			<input type="file" class="cb-assistant-file" hidden multiple>

			<button type="submit" class="cb-assistant-send" title="<?php echo hsc(KText::_('Send'));?>" aria-label="<?php echo hsc(KText::_('Send'));?>">
				<?php echo ConfigboxViewAdminassistant::getIcon('send');?>
			</button>

			<button type="button" class="cb-assistant-stop-compose" hidden title="<?php echo hsc(KText::_('Stop'));?>" aria-label="<?php echo hsc(KText::_('Stop'));?>">
				<?php echo ConfigboxViewAdminassistant::getIcon('stop');?>
			</button>

		</div>

	</div>

	<p class="cb-assistant-footer">
		<span class="cb-assistant-model"><?php echo hsc($this->modelLabel);?></span>
		<span class="cb-assistant-backed-up"><?php echo hsc(KText::_('ASSISTANT_BACKED_UP', 'Changes are backed up first'));?></span>
	</p>

</form>
