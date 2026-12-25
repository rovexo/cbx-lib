<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "New customer group" (accounts step, part accounts): a name and the prices for the group - like
 * everybody, or with a discount in percent - then task addCustomerGroup. The new group is then chosen in the bar's
 * "Customer group (prices)" (event cbx:setup-dialog-done, detail.data.id). Submitted like part groups_dialog.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
?>
<div class="modal fade cb-sa-dialog cb-sa-customergroup-dialog" id="cb-sa-customergroup-dialog" tabindex="-1" aria-labelledby="cb-sa-customergroup-dialog-title" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-customergroup-dialog-title"><?php echo KText::_('SETUP_CUSTOMER_GROUP_DIALOG_TITLE', 'New customer group');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<div class="cb-sa-dialog-field" data-property="title">
					<label class="form-label" for="cb-sa-customergroup-title"><?php echo KText::_('SETUP_CUSTOMER_GROUP_NAME', 'Name');?></label>
					<input type="text" class="form-control" id="cb-sa-customergroup-title" name="title" value="" maxlength="100" aria-describedby="cb-sa-customergroup-title-hint">
					<div class="form-text" id="cb-sa-customergroup-title-hint"><?php echo KText::_('SETUP_CUSTOMER_GROUP_NAME_HINT', 'For example “Trade customers”.');?></div>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</div>
				<fieldset class="cb-sa-dialog-field" data-property="prices">
					<legend class="form-label"><?php echo KText::_('SETUP_CUSTOMER_GROUP_PRICES', 'Prices for this group');?></legend>
					<div class="form-check cb-sa-option">
						<input class="form-check-input" type="radio" name="prices" id="cb-sa-customergroup-everybody" value="everybody" checked>
						<label class="form-check-label" for="cb-sa-customergroup-everybody"><?php echo KText::_('SETUP_CUSTOMER_GROUP_LIKE_EVERYBODY', 'Like everybody');?></label>
					</div>
					<div class="form-check cb-sa-option">
						<input class="form-check-input" type="radio" name="prices" id="cb-sa-customergroup-discount" value="discount">
						<label class="form-check-label" for="cb-sa-customergroup-discount"><?php echo KText::_('SETUP_CUSTOMER_GROUP_WITH_DISCOUNT', 'With a discount');?></label>
					</div>
				</fieldset>
				<div class="cb-sa-dialog-field cb-sa-customergroup-discount" data-property="discount" data-shown-when="discount" hidden>
					<label class="form-label" for="cb-sa-customergroup-percent"><?php echo KText::_('SETUP_CUSTOMER_GROUP_DISCOUNT', 'Discount');?></label>
					<div class="cb-sa-unit-input">
						<input type="text" inputmode="decimal" class="form-control" id="cb-sa-customergroup-percent" name="discount" value="">
						<span class="cb-sa-unit">%</span>
					</div>
					<div class="form-text"><?php echo KText::_('SETUP_CUSTOMER_GROUP_DISCOUNT_HINT', 'Off every order of the group. More levels and amounts in the customer group itself.');?></div>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</div>
				<div class="alert alert-danger cb-sa-dialog-error" role="alert" hidden></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-dialog-submit" data-task="addCustomerGroup">
					<span class="cb-sa-idle"><?php echo KText::_('SETUP_CUSTOMER_GROUP_ADD', 'Add the group');?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_SAVING', 'Saving…');?></span>
				</button>
			</div>
		</div>
	</div>
</div>
