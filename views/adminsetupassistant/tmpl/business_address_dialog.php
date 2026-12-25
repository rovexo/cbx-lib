<?php
defined('CB_VALID_ENTRY') or die();
/**
 * "Your address and VAT ID": the dialog over a step that needs the store's address (the invoices step's "Add them").
 * The same fields as in "Your business" and saved there (task storeBusinessAddress - the VAT ID is checked with VIES
 * like there). Refusals show under their field.
 *
 * Hooks: .cb-sa-address-dialog, .cb-sa-address-save, .cb-sa-address-field[data-property].
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$store = ConfigboxStoreHelper::getStoreRecord();
$fields = array(
	'shopaddress1' => KText::_('SETUP_BUSINESS_LABEL_STREET', 'Street and number'),
	'shopzipcode' => KText::_('SETUP_BUSINESS_LABEL_POSTCODE', 'Postcode'),
	'shopcity' => KText::_('SETUP_BUSINESS_LABEL_CITY', 'City'),
	'shopuid' => KText::_('SETUP_BUSINESS_LABEL_VATID', 'VAT ID'),
);
?>
<div class="modal fade cb-sa-address-dialog" tabindex="-1" aria-labelledby="cb-sa-address-title" aria-hidden="true">
	<div class="modal-dialog modal-dialog-centered">
		<div class="modal-content">
			<div class="modal-header">
				<h2 class="modal-title fs-5" id="cb-sa-address-title"><?php echo KText::_('SETUP_ADDRESS_DIALOG_TITLE', 'Your address and VAT ID');?></h2>
				<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?php echo hsc(KText::_('SETUP_ASSISTANT_CLOSE', 'Close'));?>"></button>
			</div>
			<div class="modal-body">
				<p class="cb-sa-address-intro"><?php echo KText::_('SETUP_ADDRESS_DIALOG_INTRO', 'The same fields as in “Your business” – saved there.');?></p>
				<div class="cb-sa-address-grid">
					<?php foreach ($fields as $name => $label) { $id = 'cb-sa-address-'.$name; ?>
						<div class="cb-sa-address-field cb-sa-address-field--<?php echo hsc($name);?>" data-property="<?php echo hsc($name);?>" data-label="<?php echo hsc($label);?>">
							<label class="form-label property-label" for="<?php echo hsc($id);?>"><?php echo hsc($label);?></label>
							<input type="text" class="form-control" id="<?php echo hsc($id);?>" name="<?php echo hsc($name);?>" value="<?php echo hsc((string) ($store->$name ?? ''));?>" aria-describedby="<?php echo hsc($id);?>-error">
							<?php if ($name === 'shopuid') { ?><div class="form-text"><?php echo KText::_('SETUP_ADDRESS_VATID_HELP', 'Checked with the EU’s VIES service when you save.');?></div><?php } ?>
							<div class="cb-sa-field-error text-danger" id="<?php echo hsc($id);?>-error" role="alert"></div>
						</div>
					<?php } ?>
				</div>
				<p class="cb-sa-address-error text-danger" role="alert" hidden></p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?php echo KText::_('SETUP_CANCEL', 'Cancel');?></button>
				<button type="button" class="btn btn-primary cb-sa-address-save" data-cb-sa-busy-text="<?php echo hsc(KText::_('SETUP_BUSINESS_VATID_CHECKING', 'Checking with VIES…'));?>">
					<span class="cb-sa-idle"><?php echo KText::_('SETUP_SAVE', 'Save');?></span>
					<span class="cb-sa-busy"><span class="spinner-border spinner-border-sm" aria-hidden="true"></span> <span class="cb-sa-busy-text"><?php echo KText::_('SETUP_SAVING', 'Saving…');?></span></span>
				</button>
			</div>
		</div>
	</div>
</div>
