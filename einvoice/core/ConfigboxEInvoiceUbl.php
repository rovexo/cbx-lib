<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEInvoiceUbl - writes an OASIS UBL 2.1 Invoice to EN 16931: the syntax of Peppol BIS Billing 3.0 (and of
 * XRechnung's UBL variant). A format sets the specification (getCustomizationId()) and the business process
 * (getProfileId()).
 *
 * Element order follows the UBL schema; empty elements are left out (Peppol refuses them).
 */
abstract class ConfigboxEInvoiceUbl extends ConfigboxEInvoiceFormat {

	/** @return string BT-24 */
	abstract public function getCustomizationId();

	/** @return string BT-23 */
	abstract public function getProfileId();

	public function build(array $data) {

		$c = $data['currency'];
		$cur = array('currencyID' => $c);

		$xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
		$xml .= '<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"'
			.' xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"'
			.' xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">';
		$xml .= $this->el('cbc:CustomizationID', $this->getCustomizationId());
		$xml .= $this->el('cbc:ProfileID', $this->getProfileId());
		$xml .= $this->el('cbc:ID', $data['number']);
		$xml .= $this->el('cbc:IssueDate', $data['issueDate']);
		$xml .= $this->el('cbc:DueDate', $data['dueDate']);
		$xml .= $this->el('cbc:InvoiceTypeCode', $data['typeCode']);
		foreach ($data['notes'] as $note) {
			$xml .= $this->el('cbc:Note', $note);
		}
		$xml .= $this->el('cbc:DocumentCurrencyCode', $c);
		$xml .= $this->el('cbc:BuyerReference', $data['buyerReference']);
		if ($data['orderReference'] !== '') {
			$xml .= '<cac:OrderReference>'.$this->el('cbc:ID', $data['orderReference']).'</cac:OrderReference>';
		}

		$xml .= '<cac:AccountingSupplierParty>'.$this->party($data['seller'], true).'</cac:AccountingSupplierParty>';
		$xml .= '<cac:AccountingCustomerParty>'.$this->party($data['buyer'], false).'</cac:AccountingCustomerParty>';

		$delivery = $data['delivery'] ?: array('name' => '', 'organization' => '', 'street' => $data['buyer']['street'], 'street2' => $data['buyer']['street2'],
			'postcode' => $data['buyer']['postcode'], 'city' => $data['buyer']['city'], 'country' => $data['buyer']['country']);
		$deliveryName = ($delivery['organization'] !== '') ? $delivery['organization'] : (($delivery['name'] !== '') ? $delivery['name'] : $data['buyer']['name']);
		$xml .= '<cac:Delivery>'.$this->el('cbc:ActualDeliveryDate', $data['supplyDate'])
			.'<cac:DeliveryLocation>'.$this->postal($delivery, 'cac:Address').'</cac:DeliveryLocation>'
			.'<cac:DeliveryParty><cac:PartyName>'.$this->el('cbc:Name', $deliveryName).'</cac:PartyName></cac:DeliveryParty>'
			.'</cac:Delivery>';

		$xml .= '<cac:PaymentMeans>'.$this->el('cbc:PaymentMeansCode', $data['payment']['code']).$this->el('cbc:PaymentID', $data['payment']['reference']);
		if ($data['payment']['iban'] !== '') {
			$xml .= '<cac:PayeeFinancialAccount>'.$this->el('cbc:ID', $data['payment']['iban']).$this->el('cbc:Name', $data['payment']['accountName']);
			if ($data['payment']['bic'] !== '') {
				$xml .= '<cac:FinancialInstitutionBranch>'.$this->el('cbc:ID', $data['payment']['bic']).'</cac:FinancialInstitutionBranch>';
			}
			$xml .= '</cac:PayeeFinancialAccount>';
		}
		$xml .= '</cac:PaymentMeans>';

		if ($data['paymentTerms'] !== '') {
			$xml .= '<cac:PaymentTerms>'.$this->el('cbc:Note', $data['paymentTerms']).'</cac:PaymentTerms>';
		}

		foreach ($data['allowances'] as $allowance) {
			$xml .= '<cac:AllowanceCharge><cbc:ChargeIndicator>false</cbc:ChargeIndicator>'
				.$this->el('cbc:AllowanceChargeReason', $allowance['reason'])
				.$this->el('cbc:Amount', $this->amount($allowance['amount']), $cur)
				.$this->category('cac:TaxCategory', $allowance['category'], $allowance['rate'])
				.'</cac:AllowanceCharge>';
		}

		$xml .= '<cac:TaxTotal>'.$this->el('cbc:TaxAmount', $this->amount($data['totals']['tax']), $cur);
		foreach ($data['taxes'] as $tax) {
			$xml .= '<cac:TaxSubtotal>'
				.$this->el('cbc:TaxableAmount', $this->amount($tax['basis']), $cur)
				.$this->el('cbc:TaxAmount', $this->amount($tax['amount']), $cur)
				.$this->category('cac:TaxCategory', $tax['category'], $tax['rate'], $tax['exemptionCode'], $tax['exemptionReason'])
				.'</cac:TaxSubtotal>';
		}
		$xml .= '</cac:TaxTotal>';

		$t = $data['totals'];
		$xml .= '<cac:LegalMonetaryTotal>'
			.$this->el('cbc:LineExtensionAmount', $this->amount($t['lines']), $cur)
			.$this->el('cbc:TaxExclusiveAmount', $this->amount($t['taxBasis']), $cur)
			.$this->el('cbc:TaxInclusiveAmount', $this->amount($t['gross']), $cur)
			.$this->el('cbc:AllowanceTotalAmount', $this->amount($t['allowances']), $cur)
			.$this->el('cbc:PrepaidAmount', $this->amount($t['prepaid']), $cur)
			.(($t['rounding'] != 0.0) ? $this->el('cbc:PayableRoundingAmount', $this->amount($t['rounding']), $cur) : '')
			.$this->el('cbc:PayableAmount', $this->amount($t['payable']), $cur)
			.'</cac:LegalMonetaryTotal>';

		foreach ($data['lines'] as $line) {
			$xml .= '<cac:InvoiceLine>'
				.$this->el('cbc:ID', $line['id'])
				.$this->el('cbc:InvoicedQuantity', $this->amount($line['quantity'], 0), array('unitCode' => $line['unitCode']))
				.$this->el('cbc:LineExtensionAmount', $this->amount($line['net']), $cur)
				.'<cac:Item>'.$this->el('cbc:Description', $line['description']).$this->el('cbc:Name', $line['name'])
				.(($line['sellerId'] !== '') ? '<cac:SellersItemIdentification>'.$this->el('cbc:ID', $line['sellerId']).'</cac:SellersItemIdentification>' : '')
				.$this->category('cac:ClassifiedTaxCategory', $line['category'], $line['rate'])
				.'</cac:Item>'
				.'<cac:Price>'.$this->el('cbc:PriceAmount', $this->amount($line['price'], 4), $cur).'</cac:Price>'
				.'</cac:InvoiceLine>';
		}

		$xml .= '</Invoice>'."\n";

		return $xml;
	}

	protected function category($element, $code, $rate, $exemptionCode = '', $exemptionReason = '') {
		return '<'.$element.'>'
			.$this->el('cbc:ID', $code)
			.(($code !== 'O') ? $this->el('cbc:Percent', $this->percent($rate)) : '')
			.$this->el('cbc:TaxExemptionReasonCode', $exemptionCode)
			.$this->el('cbc:TaxExemptionReason', $exemptionReason)
			.'<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme>'
			.'</'.$element.'>';
	}

	protected function party(array $party, $isSeller) {
		$xml = '<cac:Party>';
		if (!empty($party['endpoint']['id'])) {
			$xml .= $this->el('cbc:EndpointID', $party['endpoint']['id'], array('schemeID' => $party['endpoint']['scheme']));
		}
		$xml .= '<cac:PartyName>'.$this->el('cbc:Name', $party['name']).'</cac:PartyName>';
		$xml .= $this->postal($party);
		if ($party['vatId'] !== '') {
			$xml .= '<cac:PartyTaxScheme>'.$this->el('cbc:CompanyID', $party['vatId']).'<cac:TaxScheme><cbc:ID>VAT</cbc:ID></cac:TaxScheme></cac:PartyTaxScheme>';
		}
		$xml .= '<cac:PartyLegalEntity>'.$this->el('cbc:RegistrationName', $party['name']).($isSeller ? $this->el('cbc:CompanyID', $party['legalId']) : '').'</cac:PartyLegalEntity>';
		$contact = $this->el('cbc:Name', $party['contactName']).$this->el('cbc:Telephone', isset($party['phone']) ? $party['phone'] : '').$this->el('cbc:ElectronicMail', $party['email']);
		if ($contact !== '') {
			$xml .= '<cac:Contact>'.$contact.'</cac:Contact>';
		}
		$xml .= '</cac:Party>';
		return $xml;
	}

	protected function postal(array $address, $element = 'cac:PostalAddress') {
		return '<'.$element.'>'
			.$this->el('cbc:StreetName', $address['street'])
			.$this->el('cbc:AdditionalStreetName', $address['street2'])
			.$this->el('cbc:CityName', $address['city'])
			.$this->el('cbc:PostalZone', $address['postcode'])
			.'<cac:Country>'.$this->el('cbc:IdentificationCode', $address['country']).'</cac:Country>'
			.'</'.$element.'>';
	}

}
