<?php
defined('CB_VALID_ENTRY') or die();

/**
 * XRechnung 3.0 (the German CIUS of EN 16931), CII syntax: the XML file German public-sector buyers ask for. Needs the
 * buyer reference (BT-10, the Leitweg-ID of the authority - field "Buyer reference" of the company or the order) and
 * the seller's contact (name, phone, e-mail of Store information).
 */
class ConfigboxEInvoiceFormatXrechnung extends ConfigboxEInvoiceCii {

	public $key = 'xrechnung';

	public function getLabel() {
		return KText::_('EINVOICE_FORMAT_XRECHNUNG', 'XRechnung 3.0 (XML)');
	}

	public function getDescription() {
		return KText::_('EINVOICE_FORMAT_XRECHNUNG_DESCRIPTION', 'For German public-sector buyers.');
	}

	public function getShortLabel() {
		return 'XRechnung';
	}

	public function getGuidelineId() {
		return 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0';
	}

	public function getBusinessProcessId() {
		return 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';
	}

	public function getFileName(array $data) {
		return 'XRechnung_'.preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $data['number']).'.xml';
	}

}
