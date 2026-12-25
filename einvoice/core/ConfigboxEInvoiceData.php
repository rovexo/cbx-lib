<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEInvoiceData - an invoice in the terms of EN 16931 (the European e-invoice standard), independent of the
 * syntax. Built once from an invoice document (ConfigboxCommerceInvoice::asDocument() or
 * ConfigboxInvoiceDocument::asDocument() - the shape the PDF templates read) and handed to every format, so CII and
 * UBL say exactly the same.
 *
 * The array (BT = business term of EN 16931):
 *   number BT-1, issueDate BT-2 (Y-m-d), typeCode BT-3 (380 invoice), currency BT-5, dueDate BT-9, buyerReference
 *   BT-10, orderReference BT-13, notes BT-22 [], paymentTerms BT-20, supplyDate BT-72,
 *   seller {name, registrationName, legalId BT-30, vatId BT-31, street, street2, postcode, city, country, contactName,
 *           phone, email, endpoint {scheme, id} BT-34}
 *   buyer  {name, vatId BT-48, street, street2, postcode, city, country, contactName, email, endpoint BT-49}
 *   delivery {name, street, street2, postcode, city, country} BG-15 (null: the buyer's address)
 *   payment {code BT-81, reference BT-83, iban BT-84, accountName BT-85, bic BT-86}
 *   lines [{id, name, sellerId, quantity, unitCode, price, net, category, rate}]
 *   allowances [{amount, reason, category, rate}] (document level, BG-20)
 *   taxes [{category, rate, basis, amount, exemptionReason, exemptionCode}] (BG-23)
 *   totals {lines BT-106, allowances BT-107, charges BT-108, taxBasis BT-109, tax BT-110, rounding BT-114,
 *           gross BT-112, prepaid BT-113, payable BT-115}
 *   problems []   what EN 16931 cannot carry (a second, non-VAT tax): a format writes no file for such an invoice
 *
 * Tax categories (UNTDID 5305) and exemption reason codes (VATEX), by the document's tax treatment
 * (ConfigboxTaxTreatment):
 *   domestic / standard / exempt-less  S with the rate (Z for a 0 % rate)
 *   intra_eu_exempt   K  VATEX-EU-IC  (Article 138)
 *   export_exempt     G  VATEX-EU-G   (Article 146)
 *   customer_exempt   E  the exemption's note as the reason (no VATEX code fits every certificate)
 *   exempt            E  (a store outside the EU's VAT-free flags)
 *   reverse charge    AE VATEX-EU-AE  - CBX decides no domestic reverse charge today; a store that does maps its
 *                     own treatment with the event onConfigboxEInvoiceData.
 *
 * Amounts follow the rules the validators check: category tax = basis x rate, rounded to cents (BR-S-09 ...). Where
 * the document's own per-line rounding differs by a cent, the difference goes into the rounding amount (BT-114), so
 * the amount payable is the PDF's.
 *
 * Event: onConfigboxEInvoiceData(&$data, $document, $context) - change anything before a format writes it.
 */
class ConfigboxEInvoiceData {

	/**
	 * @param array $document The invoice document (quote projection shape + `invoice`)
	 * @param array $context  store (object, Store information), treatment (object, ConfigboxTaxTreatment), supplyDate
	 *                        (Y-m-d), buyerReference, orderReference, buyerEmail, deliveryAddress (snapshot|null)
	 * @return array
	 */
	public static function fromDocument(array $document, array $context) {

		$invoice = $document['invoice'];
		$store = $context['store'];
		$treatment = $context['treatment'];
		$currency = strtoupper((string) $document['currency']);

		$data = array(
			'number' => (string) $invoice['number'],
			'issueDate' => substr((string) $invoice['date'], 0, 10),
			'typeCode' => '380',
			'currency' => $currency,
			'dueDate' => !empty($invoice['dueDate']) ? substr((string) $invoice['dueDate'], 0, 10) : '',
			'buyerReference' => trim((string) (isset($context['buyerReference']) ? $context['buyerReference'] : '')),
			'orderReference' => trim((string) (isset($context['orderReference']) ? $context['orderReference'] : '')),
			'notes' => array(),
			'paymentTerms' => '',
			'supplyDate' => !empty($context['supplyDate']) ? (string) $context['supplyDate'] : substr((string) $invoice['date'], 0, 10),
			'seller' => self::seller($store),
			'buyer' => self::buyer($document, $invoice, $context),
			'delivery' => null,
			'payment' => array(),
			'lines' => array(),
			'allowances' => array(),
			'taxes' => array(),
			'totals' => array(),
			'problems' => array(),
		);

		if (!empty($document['shippingAddress'])) {
			$data['delivery'] = self::address($document['shippingAddress']);
		}

		// The tax note the PDF prints (exemption, certificate) is a note of the e-invoice too
		if (!empty($invoice['taxNote'])) {
			$data['notes'][] = (string) $invoice['taxNote'];
		}

		// A tax that is not VAT (a second tax - PST, QST, a city tax) has no place in EN 16931
		foreach ((isset($document['totals']['taxes']) ? (array) $document['totals']['taxes'] : array()) as $tax) {
			if (isset($tax['kind']) && $tax['kind'] !== 'primary') {
				$data['problems'][] = sprintf('The invoice carries a tax that is not VAT (%s). EN 16931 knows VAT only.', isset($tax['name']) ? $tax['name'] : '');
			}
		}

		$category = self::categoryFor($treatment);

		// The lines
		$lineSum = 0.0;
		$byRate = array();
		$number = 0;
		foreach ($document['lines'] as $line) {
			$number++;
			$net = round((float) $line['lineTotalNet'], 2);
			$quantity = max(1, (int) $line['quantity']);
			// A negative line (a classic invoice's discount) has a negative quantity: a net price is never negative (BR-27)
			if ($net < 0) {
				$quantity = -$quantity;
			}
			$rate = $category['exempt'] ? 0.0 : round((float) $line['taxRate'], 4);
			$cat = $category['exempt'] ? $category['code'] : (($rate == 0.0) ? 'Z' : 'S');
			$data['lines'][] = array(
				'id' => (string) $number,
				'name' => (string) $line['title'],
				'sellerId' => isset($line['sku']) ? (string) $line['sku'] : '',
				'quantity' => $quantity,
				'unitCode' => 'C62',
				'price' => round(abs($net) / abs($quantity), 4),
				'net' => $net,
				'category' => $cat,
				'rate' => $rate,
				'description' => self::selectionsText($line),
			);
			$lineSum += $net;
			$key = $cat.'|'.number_format($rate, 4, '.', '');
			if (!isset($byRate[$key])) {
				$byRate[$key] = array('category' => $cat, 'rate' => $rate, 'basis' => 0.0);
			}
			$byRate[$key]['basis'] += $net;
		}

		// A discount on the whole document (Commerce: per rate it falls under)
		$allowanceSum = 0.0;
		foreach ((isset($document['totals']['discountByRate']) ? (array) $document['totals']['discountByRate'] : array()) as $discount) {
			$amount = round((float) $discount['net'], 2);
			if ($amount == 0.0) {
				continue;
			}
			$rate = $category['exempt'] ? 0.0 : round((float) $discount['rate'], 2);
			$cat = $category['exempt'] ? $category['code'] : (($rate == 0.0) ? 'Z' : 'S');
			$data['allowances'][] = array('amount' => $amount, 'reason' => KText::_('INVOICE_PDF_LINE_DISCOUNT', 'Discount'), 'category' => $cat, 'rate' => $rate);
			$allowanceSum += $amount;
			$key = $cat.'|'.number_format($rate, 4, '.', '');
			if (!isset($byRate[$key])) {
				$byRate[$key] = array('category' => $cat, 'rate' => $rate, 'basis' => 0.0);
			}
			$byRate[$key]['basis'] -= $amount;
		}

		// The tax breakdown: basis and tax per category and rate
		$taxSum = 0.0;
		ksort($byRate);
		foreach ($byRate as $row) {
			$basis = round($row['basis'], 2);
			$amount = round($basis * $row['rate'] / 100, 2);
			$entry = array('category' => $row['category'], 'rate' => $row['rate'], 'basis' => $basis, 'amount' => $amount, 'exemptionReason' => '', 'exemptionCode' => '');
			if ($category['exempt'] && $row['category'] === $category['code']) {
				$entry['exemptionReason'] = $category['reason'];
				$entry['exemptionCode'] = $category['vatex'];
			}
			$data['taxes'][] = $entry;
			$taxSum += $amount;
		}

		$lineSum = round($lineSum, 2);
		$allowanceSum = round($allowanceSum, 2);
		$taxBasis = round($lineSum - $allowanceSum, 2);
		$taxSum = round($taxSum, 2);
		$grandTotal = round($taxBasis + $taxSum, 2);
		$documentGross = round((float) $document['totals']['gross'], 2);
		$rounding = round($documentGross - $grandTotal, 2);
		// Only a cent or two of rounding is rounding; anything more is a document the builder does not understand
		if (abs($rounding) > 0.05) {
			$data['problems'][] = sprintf('The invoice total %s does not follow from its lines and taxes (%s).', number_format($documentGross, 2, '.', ''), number_format($grandTotal, 2, '.', ''));
		}
		$paid = !empty($invoice['paidOn']);
		$payable = round($grandTotal + $rounding, 2);

		$data['totals'] = array(
			'lines' => $lineSum,
			'allowances' => $allowanceSum,
			'charges' => 0.0,
			'taxBasis' => $taxBasis,
			'tax' => $taxSum,
			'gross' => $grandTotal,
			'rounding' => $rounding,
			'prepaid' => $paid ? $payable : 0.0,
			'payable' => $paid ? 0.0 : $payable,
		);

		// How to pay
		$iban = preg_replace('/\s+/', '', (string) $store->shopiban);
		$data['payment'] = array(
			// 58 SEPA credit transfer where the store has an IBAN, else 1 (instrument not defined)
			'code' => ($iban !== '') ? '58' : '1',
			'reference' => (string) $invoice['number'],
			'iban' => $iban,
			'accountName' => trim((string) $store->shopbankaccountholder) !== '' ? trim((string) $store->shopbankaccountholder) : trim((string) $store->shopname),
			'bic' => preg_replace('/\s+/', '', (string) $store->shopbic),
		);
		if ($paid) {
			$data['paymentTerms'] = sprintf(KText::_('INVOICE_PDF_PAID', 'Paid in full on %s. Thank you.'), substr((string) $invoice['paidOn'], 0, 10));
		}
		elseif ($data['dueDate'] !== '') {
			$data['paymentTerms'] = sprintf(KText::_('INVOICE_PDF_PAYMENT_TERMS_DAYS', 'Payment terms: %s days net.'), (int) $invoice['paymentDays']);
		}
		else {
			$data['paymentTerms'] = sprintf(KText::_('INVOICE_PDF_PAY_ON_RECEIPT', 'Please transfer %s on receipt without deduction, quoting the invoice number %s.'), number_format($payable, 2, '.', '').' '.$currency, $data['number']);
		}

		// The buyer reference is mandatory in XRechnung and Peppol: the order's or company's, else the customer's
		// order reference, else the order number
		if ($data['buyerReference'] === '') {
			$data['buyerReference'] = ($data['orderReference'] !== '') ? $data['orderReference'] : (string) (isset($invoice['orderNumber']) ? $invoice['orderNumber'] : $invoice['orderId']);
		}

		KenedoObserver::triggerEvent('onConfigboxEInvoiceData', array(&$data, $document, $context));

		return $data;
	}

	/**
	 * The tax category of a VAT-free treatment, or exempt = false.
	 *
	 * @param object|null $treatment
	 * @return array exempt, code (UNTDID 5305), vatex, reason
	 */
	public static function categoryFor($treatment) {

		$kind = $treatment ? (string) $treatment->kind : '';
		$note = $treatment ? (string) $treatment->note : '';

		switch ($kind) {
			case ConfigboxTaxTreatment::INTRA_EU_EXEMPT:
				return array('exempt' => true, 'code' => 'K', 'vatex' => 'VATEX-EU-IC', 'reason' => ($note !== '') ? $note : 'Intra-Community supply');
			case ConfigboxTaxTreatment::EXPORT_EXEMPT:
				return array('exempt' => true, 'code' => 'G', 'vatex' => 'VATEX-EU-G', 'reason' => ($note !== '') ? $note : 'Export outside the EU');
			case ConfigboxTaxTreatment::CUSTOMER_EXEMPT:
			case ConfigboxTaxTreatment::EXEMPT:
				return array('exempt' => true, 'code' => 'E', 'vatex' => '', 'reason' => ($note !== '') ? $note : 'Exempt from tax');
			case 'reverse_charge':
				return array('exempt' => true, 'code' => 'AE', 'vatex' => 'VATEX-EU-AE', 'reason' => ($note !== '') ? $note : 'Reverse charge');
		}

		return array('exempt' => false, 'code' => 'S', 'vatex' => '', 'reason' => '');
	}

	protected static function seller($store) {

		$countryCode = !empty($store->country_id) ? (string) ConfigboxCountryHelper::getCountry2Code((int) $store->country_id) : '';
		$name = ConfigboxStoreHelper::getLegalName($store);

		$participant = trim((string) CbSettings::getInstance()->get('peppol_participant_id'));
		if ($participant !== '' && strpos($participant, ':') !== false) {
			list($scheme, $id) = explode(':', $participant, 2);
			$endpoint = array('scheme' => trim($scheme), 'id' => trim($id));
		}
		else {
			$endpoint = array('scheme' => 'EM', 'id' => trim((string) $store->shopemailsales));
		}

		return array(
			'name' => $name,
			'legalId' => trim((string) $store->shopcomreg),
			'vatId' => preg_replace('/\s+/', '', (string) $store->shopuid),
			'street' => trim((string) $store->shopaddress1),
			'street2' => trim((string) $store->shopaddress2),
			'postcode' => trim((string) $store->shopzipcode),
			'city' => trim((string) $store->shopcity),
			'country' => strtoupper($countryCode),
			'contactName' => trim((string) $store->shopowner) !== '' ? trim((string) $store->shopowner) : $name,
			'phone' => trim((string) $store->shopphonesales),
			'email' => trim((string) $store->shopemailsales),
			'endpoint' => $endpoint,
		);
	}

	protected static function buyer(array $document, array $invoice, array $context) {

		$billing = !empty($document['billingAddress']) ? $document['billingAddress'] : array();
		$address = self::address($billing);
		$customerName = !empty($document['customer']['name']) ? (string) $document['customer']['name'] : '';
		$email = !empty($context['buyerEmail']) ? (string) $context['buyerEmail'] : (!empty($document['customer']['email']) ? (string) $document['customer']['email'] : '');

		$vatId = !empty($invoice['customerVatId']) ? (string) $invoice['customerVatId'] : (!empty($billing['tax_id']) ? (string) $billing['tax_id'] : '');

		return array(
			'name' => ($address['organization'] !== '') ? $address['organization'] : (($address['name'] !== '') ? $address['name'] : $customerName),
			'contactName' => ($address['name'] !== '') ? $address['name'] : $customerName,
			'vatId' => preg_replace('/\s+/', '', $vatId),
			'street' => $address['street'],
			'street2' => $address['street2'],
			'postcode' => $address['postcode'],
			'city' => $address['city'],
			'country' => $address['country'],
			'email' => $email,
			'endpoint' => array('scheme' => 'EM', 'id' => $email),
		);
	}

	protected static function address($snapshot) {
		$read = function ($key) use ($snapshot) {
			return (is_array($snapshot) && isset($snapshot[$key])) ? trim((string) $snapshot[$key]) : '';
		};
		return array(
			'name' => $read('recipient_name'),
			'organization' => $read('organization'),
			'street' => $read('line1'),
			'street2' => $read('line2'),
			'postcode' => $read('postal_code'),
			'city' => $read('city'),
			'country' => strtoupper($read('country_code')),
		);
	}

	/**
	 * A line's selections as one text (the item description, BT-154): "Question: answer; ..."
	 */
	protected static function selectionsText(array $line) {
		$parts = array();
		foreach ((isset($line['selections']) ? (array) $line['selections'] : array()) as $selection) {
			$question = isset($selection['question']) ? trim((string) $selection['question']) : '';
			$value = isset($selection['value']) ? trim((string) $selection['value']) : '';
			if ($value !== '') {
				$parts[] = ($question !== '') ? $question.': '.$value : $value;
			}
		}
		if (!empty($line['configurationCode'])) {
			$parts[] = (string) $line['configurationCode'];
		}
		return implode('; ', $parts);
	}

}
