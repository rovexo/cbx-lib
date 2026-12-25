<?php
defined('CB_VALID_ENTRY') or die();
/**
 * The invoices step, under its fields ($this->invoiceNotes): a line on the chosen e-invoice format, the Leitweg-ID note
 * while XRechnung is chosen, and - while any format is chosen - what an e-invoice needs from Store information. Each
 * shows for the values of einvoice_format named in data-shown-for-values (setupAssistant.js follows the field). "Add them"
 * opens the dialog business_address_dialog, which saves the address and VAT ID where "Your business" keeps them.
 *
 * @var $this ConfigboxViewAdminsetupassistant
 */
$notes = $this->invoiceNotes;
$chosen = (string) $this->record->einvoice_format;
$withFormat = array_keys($notes['formats']);
?>
<div class="cb-sa-invoice-notes">
	<?php // Drawn as radio buttons, each format says it in its own line already
	foreach ($notes['formats'] as $key => $description) { if ($description === '' || isset($this->fieldChoices['einvoice_format'])) { continue; } ?>
		<p class="form-text cb-sa-shown-for cb-sa-format-description" data-shown-for="einvoice_format" data-shown-for-values="<?php echo hsc(json_encode(array((string) $key)));?>"<?php echo ($chosen !== (string) $key) ? ' hidden' : '';?>><?php echo hsc($description);?></p>
	<?php } ?>

	<div class="cb-sa-note cb-sa-shown-for cb-sa-leitweg" data-shown-for="einvoice_format" data-shown-for-values="<?php echo hsc(json_encode(array('xrechnung')));?>"<?php echo ($chosen !== 'xrechnung') ? ' hidden' : '';?>>
		<span class="fa fa-info-circle" aria-hidden="true"></span>
		<?php echo hsc(KText::_('SETUP_ASSISTANT_LEITWEG_NOTE', 'Public-sector buyers give you a Leitweg-ID. Enter it on their customer record – or they add it themselves in their account.'));?>
	</div>

	<?php if ($notes['missing']) { ?>
		<div class="alert alert-warning cb-sa-shown-for cb-sa-einvoice-missing" role="note" data-shown-for="einvoice_format" data-shown-for-values="<?php echo hsc(json_encode($withFormat));?>"<?php echo in_array($chosen, $withFormat, true) ? '' : ' hidden';?>>
			<?php echo hsc(KText::_('SETUP_EINVOICE_NEEDS_ADDRESS', 'E-invoices need your street address and VAT ID.'));?>
			<?php if ($this->mayAct) { ?>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-sa-address-open"><span class="fa fa-plus" aria-hidden="true"></span> <?php echo hsc(KText::_('SETTINGS_EINVOICE_STORE_MISSING_LINK', 'Add them'));?></button>
			<?php } ?>
		</div>
		<?php $this->renderView('business_address_dialog'); ?>
	<?php } ?>
</div>
