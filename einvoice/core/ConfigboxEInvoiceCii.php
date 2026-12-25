<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEInvoiceCii - writes UN/CEFACT Cross Industry Invoice (CII, D16B) to EN 16931: the syntax of ZUGFeRD 2.x /
 * Factur-X and of XRechnung's CII variant. A format sets its guideline (getGuidelineId()) and may add what its rules
 * want on top (the business process of XRechnung).
 *
 * Element order follows the CII schema; empty elements are left out.
 */
abstract class ConfigboxEInvoiceCii extends ConfigboxEInvoiceFormat {

	/**
	 * @return string The specification identifier (BT-24)
	 */
	abstract public function getGuidelineId();

	/**
	 * @return string The business process (BT-23), '' for none
	 */
	public function getBusinessProcessId() {
		return '';
	}

	public function build(array $data) {

		$xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
		$xml .= '<rsm:CrossIndustryInvoice xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100"'
			.' xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"'
			.' xmlns:qdt="urn:un:unece:uncefact:data:standard:QualifiedDataType:100"'
			.' xmlns:udt="urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100">';

		$xml .= '<rsm:ExchangedDocumentContext>';
		if ($this->getBusinessProcessId() !== '') {
			$xml .= '<ram:BusinessProcessSpecifiedDocumentContextParameter>'.$this->el('ram:ID', $this->getBusinessProcessId()).'</ram:BusinessProcessSpecifiedDocumentContextParameter>';
		}
		$xml .= '<ram:GuidelineSpecifiedDocumentContextParameter>'.$this->el('ram:ID', $this->getGuidelineId()).'</ram:GuidelineSpecifiedDocumentContextParameter>';
		$xml .= '</rsm:ExchangedDocumentContext>';

		$xml .= '<rsm:ExchangedDocument>';
		$xml .= $this->el('ram:ID', $data['number']);
		$xml .= $this->el('ram:TypeCode', $data['typeCode']);
		$xml .= '<ram:IssueDateTime>'.$this->date($data['issueDate']).'</ram:IssueDateTime>';
		foreach ($data['notes'] as $note) {
			$xml .= '<ram:IncludedNote>'.$this->el('ram:Content', $note).'</ram:IncludedNote>';
		}
		$xml .= '</rsm:ExchangedDocument>';

		$xml .= '<rsm:SupplyChainTradeTransaction>';

		foreach ($data['lines'] as $line) {
			$xml .= '<ram:IncludedSupplyChainTradeLineItem>';
			$xml .= '<ram:AssociatedDocumentLineDocument>'.$this->el('ram:LineID', $line['id']).'</ram:AssociatedDocumentLineDocument>';
			$xml .= '<ram:SpecifiedTradeProduct>'.$this->el('ram:SellerAssignedID', $line['sellerId']).$this->el('ram:Name', $line['name']).$this->el('ram:Description', $line['description']).'</ram:SpecifiedTradeProduct>';
			$xml .= '<ram:SpecifiedLineTradeAgreement><ram:NetPriceProductTradePrice>'.$this->el('ram:ChargeAmount', $this->amount($line['price'], 4)).'</ram:NetPriceProductTradePrice></ram:SpecifiedLineTradeAgreement>';
			$xml .= '<ram:SpecifiedLineTradeDelivery>'.$this->el('ram:BilledQuantity', $this->amount($line['quantity'], 0), array('unitCode' => $line['unitCode'])).'</ram:SpecifiedLineTradeDelivery>';
			$xml .= '<ram:SpecifiedLineTradeSettlement>';
			$xml .= '<ram:ApplicableTradeTax>'.$this->el('ram:TypeCode', 'VAT').$this->el('ram:CategoryCode', $line['category']).$this->el('ram:RateApplicablePercent', $this->percent($line['rate'])).'</ram:ApplicableTradeTax>';
			$xml .= '<ram:SpecifiedTradeSettlementLineMonetarySummation>'.$this->el('ram:LineTotalAmount', $this->amount($line['net'])).'</ram:SpecifiedTradeSettlementLineMonetarySummation>';
			$xml .= '</ram:SpecifiedLineTradeSettlement>';
			$xml .= '</ram:IncludedSupplyChainTradeLineItem>';
		}

		$xml .= '<ram:ApplicableHeaderTradeAgreement>';
		$xml .= $this->el('ram:BuyerReference', $data['buyerReference']);
		$xml .= $this->party('ram:SellerTradeParty', $data['seller'], true);
		$xml .= $this->party('ram:BuyerTradeParty', $data['buyer'], false);
		if ($data['orderReference'] !== '') {
			$xml .= '<ram:BuyerOrderReferencedDocument>'.$this->el('ram:IssuerAssignedID', $data['orderReference']).'</ram:BuyerOrderReferencedDocument>';
		}
		$xml .= '</ram:ApplicableHeaderTradeAgreement>';

		$xml .= '<ram:ApplicableHeaderTradeDelivery>';
		$delivery = $data['delivery'] ?: array('name' => '', 'organization' => '', 'street' => $data['buyer']['street'], 'street2' => $data['buyer']['street2'],
			'postcode' => $data['buyer']['postcode'], 'city' => $data['buyer']['city'], 'country' => $data['buyer']['country']);
		$deliveryName = ($delivery['organization'] !== '') ? $delivery['organization'] : (($delivery['name'] !== '') ? $delivery['name'] : $data['buyer']['name']);
		$xml .= '<ram:ShipToTradeParty>'.$this->el('ram:Name', $deliveryName).$this->postal($delivery).'</ram:ShipToTradeParty>';
		$xml .= '<ram:ActualDeliverySupplyChainEvent><ram:OccurrenceDateTime>'.$this->date($data['supplyDate']).'</ram:OccurrenceDateTime></ram:ActualDeliverySupplyChainEvent>';
		$xml .= '</ram:ApplicableHeaderTradeDelivery>';

		$xml .= '<ram:ApplicableHeaderTradeSettlement>';
		$xml .= $this->el('ram:PaymentReference', $data['payment']['reference']);
		$xml .= $this->el('ram:InvoiceCurrencyCode', $data['currency']);
		$xml .= '<ram:SpecifiedTradeSettlementPaymentMeans>'.$this->el('ram:TypeCode', $data['payment']['code']);
		if ($data['payment']['iban'] !== '') {
			$xml .= '<ram:PayeePartyCreditorFinancialAccount>'.$this->el('ram:IBANID', $data['payment']['iban']).$this->el('ram:AccountName', $data['payment']['accountName']).'</ram:PayeePartyCreditorFinancialAccount>';
			if ($data['payment']['bic'] !== '') {
				$xml .= '<ram:PayeeSpecifiedCreditorFinancialInstitution>'.$this->el('ram:BICID', $data['payment']['bic']).'</ram:PayeeSpecifiedCreditorFinancialInstitution>';
			}
		}
		$xml .= '</ram:SpecifiedTradeSettlementPaymentMeans>';

		foreach ($data['taxes'] as $tax) {
			$xml .= '<ram:ApplicableTradeTax>'
				.$this->el('ram:CalculatedAmount', $this->amount($tax['amount']))
				.$this->el('ram:TypeCode', 'VAT')
				.$this->el('ram:ExemptionReason', $tax['exemptionReason'])
				.$this->el('ram:BasisAmount', $this->amount($tax['basis']))
				.$this->el('ram:CategoryCode', $tax['category'])
				.$this->el('ram:ExemptionReasonCode', $tax['exemptionCode'])
				.$this->el('ram:RateApplicablePercent', $this->percent($tax['rate']))
				.'</ram:ApplicableTradeTax>';
		}

		foreach ($data['allowances'] as $allowance) {
			$xml .= '<ram:SpecifiedTradeAllowanceCharge>'
				.'<ram:ChargeIndicator><udt:Indicator>false</udt:Indicator></ram:ChargeIndicator>'
				.$this->el('ram:ActualAmount', $this->amount($allowance['amount']))
				.$this->el('ram:Reason', $allowance['reason'])
				.'<ram:CategoryTradeTax>'.$this->el('ram:TypeCode', 'VAT').$this->el('ram:CategoryCode', $allowance['category']).$this->el('ram:RateApplicablePercent', $this->percent($allowance['rate'])).'</ram:CategoryTradeTax>'
				.'</ram:SpecifiedTradeAllowanceCharge>';
		}

		$xml .= '<ram:SpecifiedTradePaymentTerms>'.$this->el('ram:Description', $data['paymentTerms']);
		if ($data['dueDate'] !== '') {
			$xml .= '<ram:DueDateDateTime>'.$this->date($data['dueDate']).'</ram:DueDateDateTime>';
		}
		$xml .= '</ram:SpecifiedTradePaymentTerms>';

		$t = $data['totals'];
		$xml .= '<ram:SpecifiedTradeSettlementHeaderMonetarySummation>'
			.$this->el('ram:LineTotalAmount', $this->amount($t['lines']))
			.$this->el('ram:ChargeTotalAmount', $this->amount($t['charges']))
			.$this->el('ram:AllowanceTotalAmount', $this->amount($t['allowances']))
			.$this->el('ram:TaxBasisTotalAmount', $this->amount($t['taxBasis']))
			.$this->el('ram:TaxTotalAmount', $this->amount($t['tax']), array('currencyID' => $data['currency']))
			.(($t['rounding'] != 0.0) ? $this->el('ram:RoundingAmount', $this->amount($t['rounding'])) : '')
			.$this->el('ram:GrandTotalAmount', $this->amount($t['gross']))
			.$this->el('ram:TotalPrepaidAmount', $this->amount($t['prepaid']))
			.$this->el('ram:DuePayableAmount', $this->amount($t['payable']))
			.'</ram:SpecifiedTradeSettlementHeaderMonetarySummation>';

		$xml .= '</ram:ApplicableHeaderTradeSettlement>';
		$xml .= '</rsm:SupplyChainTradeTransaction>';
		$xml .= '</rsm:CrossIndustryInvoice>'."\n";

		return $xml;
	}

	protected function party($element, array $party, $isSeller) {

		$xml = '<'.$element.'>';
		$xml .= $this->el('ram:Name', $party['name']);
		if ($isSeller && $party['legalId'] !== '') {
			$xml .= '<ram:SpecifiedLegalOrganization>'.$this->el('ram:ID', $party['legalId']).'</ram:SpecifiedLegalOrganization>';
		}
		$contact = $this->el('ram:PersonName', $party['contactName']);
		if (!empty($party['phone'])) {
			$contact .= '<ram:TelephoneUniversalCommunication>'.$this->el('ram:CompleteNumber', $party['phone']).'</ram:TelephoneUniversalCommunication>';
		}
		if (!empty($party['email'])) {
			$contact .= '<ram:EmailURIUniversalCommunication>'.$this->el('ram:URIID', $party['email']).'</ram:EmailURIUniversalCommunication>';
		}
		if ($contact !== '' && $isSeller) {
			$xml .= '<ram:DefinedTradeContact>'.$contact.'</ram:DefinedTradeContact>';
		}
		$xml .= $this->postal($party);
		if (!empty($party['endpoint']['id'])) {
			$xml .= '<ram:URIUniversalCommunication>'.$this->el('ram:URIID', $party['endpoint']['id'], array('schemeID' => $party['endpoint']['scheme'])).'</ram:URIUniversalCommunication>';
		}
		if ($party['vatId'] !== '') {
			$xml .= '<ram:SpecifiedTaxRegistration>'.$this->el('ram:ID', $party['vatId'], array('schemeID' => 'VA')).'</ram:SpecifiedTaxRegistration>';
		}
		$xml .= '</'.$element.'>';

		return $xml;
	}

	protected function postal(array $address) {
		return '<ram:PostalTradeAddress>'
			.$this->el('ram:PostcodeCode', $address['postcode'])
			.$this->el('ram:LineOne', $address['street'])
			.$this->el('ram:LineTwo', $address['street2'])
			.$this->el('ram:CityName', $address['city'])
			.$this->el('ram:CountryID', $address['country'])
			.'</ram:PostalTradeAddress>';
	}

	protected function date($ymd) {
		return '<udt:DateTimeString format="102">'.$this->x(str_replace('-', '', substr((string) $ymd, 0, 10))).'</udt:DateTimeString>';
	}

}
