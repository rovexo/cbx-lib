<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The configurator's own dialogs, in place of the browser's confirm() and alert(): configbox/dialog
 * copies one into the page when it is needed and fills in the text the server sent. The titles and
 * button labels are rendered here so that nothing needs translating in JavaScript.
 *
 * @var $this ConfigboxViewConfiguratorpage
 */
?>
<template id="cb-dialog-rule-change">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade" tabindex="-1" aria-labelledby="cb-dialog-rule-change-title" aria-describedby="cb-dialog-rule-change-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-rule-change-title"><?php echo hsc(KText::_('DIALOG_RULE_CHANGE_TITLE', 'Change your selection?'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-rule-change-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo hsc(KText::_('DIALOG_RULE_CHANGE_KEEP', 'Keep my selection'));?></button>
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('DIALOG_RULE_CHANGE_CONFIRM', 'Change it'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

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

<?php // Somebody signed in from "Add to a quote" and may not ask for one: what they can do instead ?>
<template id="cb-dialog-no-quote">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade" tabindex="-1" role="alertdialog" aria-labelledby="cb-dialog-no-quote-title" aria-describedby="cb-dialog-no-quote-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-no-quote-title"><?php echo hsc(KText::_('DIALOG_NO_QUOTE_TITLE', 'No quotes for your account'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-no-quote-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('DIALOG_OK', 'OK'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>

<?php // The same, for somebody who may put it in the cart: the dialog's button does (configbox/commerce2quotedialog) ?>
<template id="cb-dialog-no-quote-cart">
	<div class="cb-content cb-dialog-host">
		<div class="modal fade" tabindex="-1" role="alertdialog" aria-labelledby="cb-dialog-no-quote-title" aria-describedby="cb-dialog-no-quote-text" aria-hidden="true">
			<div class="modal-dialog modal-dialog-centered">
				<div class="modal-content">
					<div class="modal-header">
						<h2 class="modal-title" id="cb-dialog-no-quote-title"><?php echo hsc(KText::_('DIALOG_NO_QUOTE_TITLE', 'No quotes for your account'));?></h2>
					</div>
					<div class="modal-body">
						<p class="cb-dialog-text" id="cb-dialog-no-quote-text"></p>
					</div>
					<div class="modal-footer">
						<button type="button" class="cb-btn cb-btn-outline" data-bs-dismiss="modal"><?php echo hsc(KText::_('Close'));?></button>
						<button type="button" class="cb-btn cb-btn-primary cb-dialog-confirm"><?php echo hsc(KText::_('Add to cart'));?></button>
					</div>
				</div>
			</div>
		</div>
	</div>
</template>
