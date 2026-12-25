<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Peppol BIS Billing 3.0, UBL syntax: ready to hand to a Peppol access point. CBX makes the file; sending it through
 * the Peppol network is the store's access point's job (its software or service), not CBX's. The seller's endpoint is
 * the setting "Your Peppol participant ID" (scheme:identifier), else its e-mail address; the buyer's is their e-mail
 * address (scheme EM) - a store that knows its buyers' Peppol IDs sets them with the event onConfigboxEInvoiceData.
 */
class ConfigboxEInvoiceFormatPeppol extends ConfigboxEInvoiceUbl {

	public $key = 'peppol';

	public function getLabel() {
		return KText::_('EINVOICE_FORMAT_PEPPOL_NAME', 'Peppol');
	}

	public function getDescription() {
		return KText::_('EINVOICE_FORMAT_PEPPOL_DESCRIPTION', 'Peppol BIS Billing 3.0, for buyers on the Peppol network – required between businesses in Belgium.');
	}

	public function getShortLabel() {
		return 'Peppol';
	}

	public function getCustomizationId() {
		return 'urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0';
	}

	public function getProfileId() {
		return 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';
	}

	public function getFileName(array $data) {
		return 'Peppol_'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $data['number']).'.xml';
	}

}
