<?php
defined('CB_VALID_ENTRY') or die();
/**
 * What the visitor is asked before the assistant in their browser changes other answers or fills the cart (WebMCP,
 * experimental: configbox/webmcp). Rendered only while the store has it switched on. The text comes from the server.
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<template id="cb-dialog-assistant">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade" tabindex="-1" aria-labelledby="cb-dialog-assistant-title" aria-describedby="cb-dialog-assistant-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-assistant-title"><?php echo hsc(KText::_('DIALOG_ASSISTANT_TITLE', 'Is that all right with you?'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-assistant-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo hsc(KText::_('DIALOG_ASSISTANT_DECLINE', 'No, leave it'));?></button>
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('DIALOG_ASSISTANT_AGREE', 'Yes, go ahead'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>
