<?php
defined('CB_VALID_ENTRY') or die();
/**
 * Leaving a step with changes not saved: Stay, Leave without saving, Save and leave. Opened by
 * configbox/setupAssistant when a link to another step, Back or Close is used while the form has changes.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="modal fade cb-sa-leave-dialog" tabindex="-1" aria-labelledby="cb-sa-leave-title" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-leave-title"><?php echo KText::_('SETUP_LEAVE_TITLE', 'Leave this step?');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<p><?php echo KText::_('SETUP_LEAVE_TEXT', 'You changed something on this step and did not save it.');?></p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary cb-sa-leave-stay" data-bs-dismiss="modal"><?php echo KText::_('SETUP_LEAVE_STAY', 'Stay');?></button>
				<button type="button" class="btn btn-outline-danger cb-sa-leave-discard"><?php echo KText::_('SETUP_LEAVE_DISCARD', 'Leave without saving');?></button>
				<button type="button" class="btn btn-primary cb-sa-leave-save"><?php echo KText::_('SETUP_LEAVE_SAVE', 'Save and leave');?></button>
			</div>
		</div>
	</div>
</div>
