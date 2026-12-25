<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The dialog "Connect a purchasing system" (step procurement): a name, how it connects (cXML or OCI), the sign-in name
 * the buyer's system sends, the buyer's account (searched as you type) and the shared secret - made for you, shown
 * once. Task connectPurchasingSystem (ConfigboxPunchoutHelper::createAccount()); submitted like part groups_dialog.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$punchout = $this->punchout;
?>
<div class="modal fade cb-sa-dialog cb-sa-punchout-dialog" id="cb-sa-punchout-dialog" tabindex="-1" aria-labelledby="cb-sa-punchout-dialog-title" aria-hidden="true">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-punchout-dialog-title"><?php echo KText::_('SETUP_PUNCHOUT_CONNECT', 'Connect a purchasing system');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<div class="cb-sa-dialog-field" data-property="title">
					<label class="form-label" for="cb-sa-punchout-title"><?php echo KText::_('SETUP_PUNCHOUT_NAME', 'Name');?></label>
					<input type="text" class="form-control" id="cb-sa-punchout-title" name="title" maxlength="190" aria-describedby="cb-sa-punchout-title-hint">
					<div class="form-text" id="cb-sa-punchout-title-hint"><?php echo KText::_('SETUP_PUNCHOUT_NAME_HINT', 'The customer and their system, for example “Alpenbau AG – Ariba”.');?></div>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</div>
				<fieldset class="cb-sa-dialog-field" data-property="protocol">
					<legend class="form-label"><?php echo KText::_('SETUP_PUNCHOUT_HOW', 'How it connects');?></legend>
					<div class="form-check cb-sa-option">
						<input class="form-check-input" type="radio" name="protocol" id="cb-sa-punchout-cxml" value="cxml" checked>
						<label class="form-check-label" for="cb-sa-punchout-cxml">cXML</label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PUNCHOUT_CXML_HINT', 'SAP Ariba, Coupa, Jaggaer');?></div>
					</div>
					<div class="form-check cb-sa-option">
						<input class="form-check-input" type="radio" name="protocol" id="cb-sa-punchout-oci" value="oci">
						<label class="form-check-label" for="cb-sa-punchout-oci">OCI</label>
						<div class="form-text cb-sa-option-hint"><?php echo KText::_('SETUP_PUNCHOUT_OCI_HINT', 'SAP SRM and older SAP systems');?></div>
					</div>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</fieldset>
				<div class="cb-sa-dialog-field" data-property="identity">
					<label class="form-label" for="cb-sa-punchout-identity"><?php echo KText::_('SETUP_PUNCHOUT_IDENTITY', 'The name their system signs in with');?></label>
					<input type="text" class="form-control" id="cb-sa-punchout-identity" name="identity" maxlength="190" autocomplete="off" spellcheck="false">
					<div class="form-text"><?php echo KText::_('SETUP_PUNCHOUT_IDENTITY_HINT', 'The buyer’s IT gives it to you – their sender identity or user name.');?></div>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</div>
				<div class="cb-sa-dialog-field" data-property="cb_user_id">
					<label class="form-label" for="cb-sa-punchout-customer"><?php echo KText::_('SETUP_PUNCHOUT_CUSTOMER', 'The buyer’s company account');?></label>
					<select class="form-select cb-sa-punchout-customer" id="cb-sa-punchout-customer" name="cb_user_id" data-picker-search-url="<?php echo hsc($punchout['searchUrl']);?>" data-picker-min-chars="1" placeholder="<?php echo hsc(KText::_('SETUP_PUNCHOUT_CUSTOMER_SEARCH', 'Type a company, name or e-mail address'));?>">
						<option value=""><?php echo KText::_('SETUP_PUNCHOUT_CUSTOMER_SEARCH', 'Type a company, name or e-mail address');?></option>
					</select>
					<div class="cb-sa-field-error text-danger" role="alert"></div>
				</div>
				<div class="cb-sa-dialog-field" data-property="secret">
					<label class="form-label" for="cb-sa-punchout-secret"><?php echo KText::_('SETUP_PUNCHOUT_SECRET_PLAIN', 'Password for their purchasing system');?></label>
					<div class="cb-sa-copy-row">
						<input type="text" class="form-control cb-sa-mono" id="cb-sa-punchout-secret" name="secret" value="<?php echo hsc($punchout['secret']);?>" readonly>
						<button type="button" class="btn btn-outline-secondary cb-sa-copy" data-copy-target="cb-sa-punchout-secret">
							<span class="fa fa-copy" aria-hidden="true"></span> <span class="cb-sa-copy-text"><?php echo KText::_('SETUP_ASSISTANT_COPY', 'Copy');?></span>
						</button>
					</div>
					<div class="form-text"><?php echo KText::_('SETUP_PUNCHOUT_SECRET_HINT_PLAIN', 'Their system sends it with every visit, so your store knows it is them (in their system: “shared secret”). Made for you – give it to the buyer’s IT once; it is not shown again.');?></div>
				</div>
				<div class="alert alert-danger cb-sa-dialog-error" role="alert" hidden></div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-dialog-submit" data-task="connectPurchasingSystem" data-confirm-step="1">
					<span class="cb-sa-idle"><?php echo KText::_('SETUP_PUNCHOUT_CONNECT_BUTTON', 'Connect');?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <?php echo KText::_('SETUP_PUNCHOUT_CONNECTING', 'Connecting…');?></span>
				</button>
			</div>
		</div>
	</div>
</div>
