<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The cart's and the classic checkout's message dialog, in place of the browser's alert():
 * configbox/dialog copies it into the page and fills in the text the server sent (a quantity out of
 * bounds, a line that can no longer be changed, missing agreements). Same skin as the configurator's
 * (views/configuratorpage/tmpl/dialogs.php); rendered here so the cart page does not load the
 * configurator's view and its stylesheets for one template.
 *
 * @var $this ConfigboxViewCart
 */
?>
<template id="cb-dialog-error">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade cb-dialog-alert" tabindex="-1" role="alertdialog" aria-labelledby="cb-dialog-error-title" aria-describedby="cb-dialog-error-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-error-title"><?php echo hsc(KText::_('DIALOG_ERROR_TITLE', 'That did not work'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-error-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('DIALOG_OK', 'OK'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>
