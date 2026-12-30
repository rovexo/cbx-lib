<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The invoice of a classic-checkout order (`#__cbx_classic_order_records`) - the one place it is made.
 *
 * The invoice is a Commerce document like the quote and the order confirmation: it is rendered by the
 * `commerce2quotepdf` view with its `invoice` template, so it has the same letterhead, address blocks,
 * line table (configuration details and code on each line), totals with the tax per rate and footer.
 * asDocument() turns the frozen order record into the shape those templates read - the same pattern as
 * Commerce2QuoteDocument::orderAsDocument() for a Commerce order.
 *
 * Callers: ConfigboxModelInvoice::writeInvoice() (the stored PDF) and the test automation preview.
 *
 * @see docs/technical/com_configbox_pdf_documents.md
 */
class ConfigboxInvoiceDocument {

	/**
	 * Renders the invoice in the language of the order's customer.
	 *
	 * @param int $orderId
	 * @param string $invoiceNumber The number printed on it (prefix and serial)
	 * @param string $invoiceDate The invoice date, UTC 'Y-m-d H:i:s' - the moment it was released
	 * @return string[] ['html' => string, 'pdf' => string (the PDF's bytes)]
	 * @throws KenedoNotFoundException
	 */
	public static function render($orderId, $invoiceNumber, $invoiceDate) {

		return self::inOrderLanguage($orderId, function() use ($orderId, $invoiceNumber, $invoiceDate) {
			$view = self::getView($orderId, $invoiceNumber, $invoiceDate);
			$html = $view->getViewOutput('invoice');
			$pdf = ConfigboxDomPdfHelper::render($html, $view)->output();
			return array('html' => $html, 'pdf' => $pdf);
		});

	}

	/**
	 * The invoice's view, prepared - ready for getViewOutput('invoice'). Renders in the current
	 * language; render() switches to the order's.
	 *
	 * @param int $orderId
	 * @param string $invoiceNumber
	 * @param string $invoiceDate UTC 'Y-m-d H:i:s'
	 * @return ConfigboxViewCommerce2Quotepdf
	 * @throws KenedoNotFoundException
	 */
	public static function getView($orderId, $invoiceNumber, $invoiceDate) {

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderModel->unsetOrderRecord($orderId);
		$orderRecord = $orderModel->getOrderRecord($orderId);

		if (!$orderRecord) {
			throw new KenedoNotFoundException('There is no order with ID '.(int) $orderId.'.');
		}

		/** @var ConfigboxViewCommerce2Quotepdf $view */
		$view = KenedoView::getView('ConfigboxViewCommerce2Quotepdf');
		$view->layout = 'invoice';
		$view->orderRecord = $orderRecord;
		$view->quote = self::asDocument($orderRecord, (string) $invoiceNumber, (string) $invoiceDate);
		$view->prepareTemplateVars();

		return $view;
	}

	/**
	 * Runs $fn with the language of the order's customer switched on and the caches that hold
	 * translated texts (the order record, the store record) forgotten - and switches back afterwards.
	 *
	 * @param int $orderId
	 * @template T
	 * @param callable(): T $fn
	 * @return T What $fn returns
	 */
	public static function inOrderLanguage($orderId, $fn) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `language_tag` FROM `#__cbx_classic_order_users` WHERE `order_id` = :orderId LIMIT 1", array('orderId' => (int) $orderId));
		$customerLanguage = (string) $db->loadResult();

		$originalLanguage = KText::getLanguageTag();
		$switch = ($customerLanguage !== '' && $customerLanguage !== $originalLanguage);

		if ($switch) {
			KText::setLanguage($customerLanguage);
			self::forgetTranslatedRecords($orderId);
		}

		try {
			return $fn();
		}
		finally {
			if ($switch) {
				KText::setLanguage($originalLanguage);
				self::forgetTranslatedRecords($orderId);
			}
		}

	}

	protected static function forgetTranslatedRecords($orderId) {
		KenedoModel::getModel('ConfigboxModelOrderrecord')->unsetOrderRecord($orderId);
		ConfigboxStoreHelper::forgetStoreRecords();
	}

	/**
	 * A classic order record in the shape the Commerce document templates read (see
	 * Commerce2QuoteService::projectQuote()), plus what only an invoice has (`invoice`).
	 *
	 * Lines: the order's positions at their regular price before discounts, then the discount (one line
	 * per tax rate it falls under), the coupon, delivery and the payment fee - each with its frozen rate
	 * and tax, so the totals and the tax per rate add up to the amount payable.
	 *
	 * @param ConfigboxOrderData $orderRecord
	 * @param string $invoiceNumber
	 * @param string $invoiceDate UTC 'Y-m-d H:i:s'
	 * @return array
	 */
	public static function asDocument($orderRecord, $invoiceNumber, $invoiceDate) {

		$taxExempt = (bool) $orderRecord->isVatFree;
		// How the order is taxed and why - the shop's one decision (ConfigboxTaxTreatment), recorded with
		// the order; isVatFree above is its `exempt`
		$treatment = !empty($orderRecord->taxTreatment) ? $orderRecord->taxTreatment : ConfigboxTaxTreatment::forOrder((int) $orderRecord->id);
		$lines = array();

		foreach ($orderRecord->positions as $position) {
			$lines[] = self::line(
				(string) $position->productTitle,
				(int) $position->quantity,
				(float) $position->totalUnreducedNet,
				(float) $position->totalUnreducedTax,
				(float) $position->taxRate,
				$taxExempt,
				array(
					'sku' => (string) $position->product_sku,
					'configurationCode' => !empty($position->configuration_code) ? (string) $position->configuration_code : null,
					'selections' => self::selections($position),
				)
			);
		}

		// The discount, split by the rates of the positions it reduces (it is spread over them).
		$discounts = array();
		foreach ($orderRecord->positions as $position) {
			if ((float) $position->totalDiscountNet == 0) {
				continue;
			}
			$key = number_format((float) $position->taxRate, 4, '.', '');
			if (!isset($discounts[$key])) {
				$discounts[$key] = array('rate' => (float) $position->taxRate, 'net' => 0.0, 'tax' => 0.0);
			}
			$discounts[$key]['net'] += (float) $position->totalDiscountNet;
			$discounts[$key]['tax'] += (float) $position->totalDiscountTax;
		}

		$discountTitle = !empty($orderRecord->discount->title) ? (string) $orderRecord->discount->title : KText::_('INVOICE_PDF_LINE_DISCOUNT', 'Discount');
		foreach ($discounts as $discount) {
			$lines[] = self::line($discountTitle, 1, round($discount['net'], 2), round($discount['tax'], 2), $discount['rate'], $taxExempt);
		}

		if (!empty($orderRecord->couponData) && (float) $orderRecord->couponData->baseCouponDiscountNet != 0) {
			$coupon = $orderRecord->couponData;
			$lines[] = self::line(KText::_('Coupon Discount'), 1, (float) $coupon->couponDiscountNet, (float) $coupon->couponDiscountTax, (float) $coupon->taxRate, $taxExempt);
		}

		if ($orderRecord->delivery && CbSettings::getInstance()->get('disable_delivery') == 0) {
			$lines[] = self::line(
				sprintf(KText::_('INVOICE_PDF_LINE_DELIVERY', 'Delivery, %s'), $orderRecord->delivery->title),
				1, (float) $orderRecord->delivery->priceNet, (float) $orderRecord->delivery->priceTax, (float) $orderRecord->delivery->taxRate, $taxExempt
			);
		}

		if ($orderRecord->payment && (float) $orderRecord->payment->priceNet != 0) {
			$lines[] = self::line(
				sprintf(KText::_('INVOICE_PDF_LINE_PAYMENT', 'Payment fee, %s'), $orderRecord->payment->title),
				1, (float) $orderRecord->payment->priceNet, (float) $orderRecord->payment->priceTax, (float) $orderRecord->payment->taxRate, $taxExempt
			);
		}

		$net = 0.0;
		$tax = 0.0;
		foreach ($lines as $line) {
			$net += (float) $line['lineTotalNet'];
			$tax += (float) $line['taxAmount'];
		}

		$address = $orderRecord->orderAddress;
		$billing = self::address($address, 'billing');
		$shipping = self::address($address, 'shipping');
		if ($shipping === null || self::sameAddress($billing, $shipping)) {
			$shipping = null;
		}

		$paymentDays = (int) CbSettings::getInstance()->get('invoice_payment_days');
		$paid = !empty($orderRecord->paid) && !empty($orderRecord->paid_on);

		return array(
			'quoteId' => (int) $orderRecord->id,
			'quoteNumber' => $invoiceNumber,
			'createdAt' => $invoiceDate,
			'validUntil' => null,
			'currency' => !empty($orderRecord->currency->code) ? (string) $orderRecord->currency->code : '',
			'customer' => array(
				'partyId' => 0,
				'name' => trim($address->billing_first_name.' '.$address->billing_last_name),
				'email' => (string) $address->billing_email,
			),
			'raisedBy' => null,
			'billingAddress' => $billing,
			'shippingAddress' => $shipping,
			'note' => '',
			'lines' => $lines,
			'totals' => array(
				'net' => round($net, 2),
				'tax' => round($tax, 2),
				'gross' => round((float) $orderRecord->payableAmount, 2),
			),
			// Net lines for the group that sees net prices - and for a tax-exempt order, which has no tax to include
			'b2b' => ($taxExempt || ConfigboxPrices::groupShowsNet($orderRecord->groupData->b2b_mode)),
			'invoice' => array(
				'number' => $invoiceNumber,
				'date' => $invoiceDate,
				// No date of delivery is recorded for a classic order: the invoice is released when the
				// order is paid or cleared for invoicing, and the date of supply is taken to be that day.
				'deliveryDate' => $invoiceDate,
				'orderId' => (int) $orderRecord->id,
				'orderDate' => (string) $orderRecord->created_on,
				'customerNumber' => (int) $orderRecord->user_id,
				'paymentMethod' => !empty($orderRecord->payment->title) ? (string) $orderRecord->payment->title : '',
				'paidOn' => $paid ? (string) $orderRecord->paid_on : '',
				// How the invoice asks for the money (paymentKind()): paid, cash_on_delivery, transfer or unknown
				'paymentKind' => self::paymentKind($paid, $orderRecord->payment, (int) $orderRecord->id),
				'paymentDays' => $paymentDays,
				'dueDate' => (!$paid && $paymentDays > 0) ? gmdate('Y-m-d H:i:s', strtotime($invoiceDate.' UTC') + $paymentDays * 86400) : '',
				'taxExempt' => $taxExempt ? self::exemptionKind($treatment, $address, (int) $orderRecord->store_id) : '',
				// The note a VAT-free invoice must carry (Article 138 / 146 of Directive 2006/112/EC), '' for none
				'taxNote' => $taxExempt ? (string) $treatment->note : '',
				'customerVatId' => ($treatment->buyerVatId !== '') ? (string) $treatment->buyerVatId : (string) $address->vat_number,
				'sellerVatId' => (string) $treatment->sellerVatId,
				// The VIES check of the customer's VAT ID (ConfigboxVatIdValidation): status, checkedAt, ref - null for none
				'vatIdCheck' => !empty($treatment->vatIdCheck) ? array('status' => (string) $treatment->vatIdCheck->status, 'checkedAt' => (string) $treatment->vatIdCheck->checkedAt, 'ref' => (string) $treatment->vatIdCheck->ref) : null,
			),
		);
	}

	/**
	 * What the invoice says about paying, from the order's payment state and its payment method:
	 *   paid              the order is paid (a card or payment service, or a payment the store booked)
	 *   cash_on_delivery  the cash-on-delivery method: paid to the carrier
	 *   transfer          paid by bank transfer: the bank transfer method, or a payment provider whose
	 *                     flow is payment instructions (Swiss QR-bill, a voucher - ConfigboxPaymentFlow::
	 *                     INSTRUCTIONS, from the order's payment ledger or else the chosen method's
	 *                     provider): the transfer sentence, the payment terms and the bank details
	 *   unknown           anything else not paid yet (no method, an online payment that did not complete):
	 *                     a neutral sentence - never a transfer request the customer may not owe that way
	 *
	 * @param bool        $paid
	 * @param object|null $payment the order's payment method (id, connector_name)
	 * @param int         $orderId
	 * @return string
	 */
	public static function paymentKind($paid, $payment, $orderId = 0) {
		if ($paid) {
			return 'paid';
		}
		$connector = ($payment && !empty($payment->connector_name)) ? (string) $payment->connector_name : '';
		if ($connector === 'cashondelivery') {
			return 'cash_on_delivery';
		}
		if ($connector === 'banktransfer' || self::paymentFlow($payment, (int) $orderId) === ConfigboxPaymentFlow::INSTRUCTIONS) {
			return 'transfer';
		}
		return 'unknown';
	}

	/**
	 * The payment flow of an order paid through a payment provider: the newest payment of its ledger, else
	 * the provider of the payment method chosen. '' where neither is known (a classic connector).
	 */
	protected static function paymentFlow($payment, $orderId) {

		$db = KenedoPlatform::getDb();

		if ($orderId) {
			$db->setPreparedQuery("SELECT `flow` FROM `#__cbx_classic_payments` WHERE `order_id` = :id ORDER BY `id` DESC LIMIT 1", array('id' => $orderId));
			$flow = (string) $db->loadResult();
			if ($flow !== '') {
				return $flow;
			}
		}

		if (!$payment || empty($payment->id)) {
			return '';
		}

		$db->setPreparedQuery("SELECT `provider` FROM `#__cbx_payment_methods` WHERE `id` = :id", array('id' => (int) $payment->id));
		$providerKey = (string) $db->loadResult();
		if ($providerKey === '') {
			return '';
		}

		try {
			return (string) ConfigboxPaymentRegistry::getProvider($providerKey)->getFlow(ConfigboxPaymentRegistry::getSettingsForProvider($providerKey));
		}
		catch (Throwable $e) {
			return '';
		}
	}

	/**
	 * One line in the projection's shape. A tax-exempt order carries no tax and no rate.
	 */
	protected static function line($title, $quantity, $totalNet, $tax, $rate, $taxExempt, array $extra = array()) {

		$quantity = max(1, (int) $quantity);

		return array_merge(array(
			'title' => (string) $title,
			'sku' => '',
			'configurationCode' => null,
			'selections' => array(),
			'quantity' => $quantity,
			'unitPriceNet' => round($totalNet / $quantity, 4),
			'lineTotalNet' => round($totalNet, 2),
			'taxRate' => $taxExempt ? 0.0 : (float) $rate,
			'taxAmount' => $taxExempt ? 0.0 : round($tax, 2),
		), $extra);
	}

	/**
	 * The position's selections that show in overviews, as text: the answer's title, or what the
	 * customer entered (an upload: its file name). The template escapes them.
	 *
	 * @param ConfigboxOrderPositionData $position
	 * @return array[]
	 */
	protected static function selections($position) {

		$selections = array();

		foreach ((array) $position->configuration as $selection) {

			if (empty($selection->show_in_overviews)) {
				continue;
			}

			if (!empty($selection->answer_id)) {
				$value = (string) $selection->optionTitle;
			}
			elseif ($selection->question_type == 'upload') {
				/** @var ConfigboxQuestionUpload $uploadType */
				$uploadType = ConfigboxQuestion::getTypeClassName('upload');
				$value = (string) $uploadType::cleanName((string) $selection->output_value);
			}
			else {
				$value = (string) $selection->output_value;
			}

			$selections[] = array(
				'questionId' => (int) $selection->question_id,
				'question' => (string) $selection->questionTitle,
				'value' => $value,
			);
		}

		return $selections;
	}

	/**
	 * The billing or delivery address of the order's customer in the snapshot shape the templates read.
	 *
	 * @param ConfigboxUserData $address
	 * @param string $prefix 'billing' | 'shipping'
	 * @return array|null
	 */
	protected static function address($address, $prefix) {

		$read = function($field) use ($address, $prefix) {
			$key = $prefix.'_'.$field;
			return isset($address->$key) ? trim((string) $address->$key) : '';
		};

		$snapshot = array(
			'recipient_name' => trim($read('first_name').' '.$read('last_name')),
			'organization' => $read('company_name'),
			'line1' => $read('address_line_1'),
			'line2' => $read('address_line_2'),
			'postal_code' => $read('postal_code'),
			'city' => $read('city'),
			'country_code' => $read('country_2_code'),
			'subdivision_code' => '',
		);

		if (implode('', $snapshot) === '') {
			return null;
		}

		// The buyer's VAT ID belongs with the billing address
		if ($prefix === 'billing' && trim((string) $address->vat_number) !== '') {
			$snapshot['tax_id'] = trim((string) $address->vat_number);
		}

		return $snapshot;
	}

	protected static function sameAddress($billing, $shipping) {
		unset($billing['tax_id'], $shipping['tax_id']);
		return $billing == $shipping;
	}

	/**
	 * Why a tax-exempt order carries no tax: 'intra-eu' (an intra-Community supply to a business in another
	 * EU country with its VAT ID) or 'export' (delivery outside the EU) - as ConfigboxTaxTreatment decided
	 * for the order. Whether the order is taxed at all is the order record's isVatFree (the same decision).
	 *
	 * An order placed before 3.8.180 has no recorded treatment and is VAT-free by the old country flags
	 * (kind 'exempt'): its note is picked the old way - 'domestic' there means no note.
	 *
	 * @param object $treatment ConfigboxTaxTreatment::forOrder()
	 * @param ConfigboxUserData $address
	 * @param int $storeId
	 * @return string
	 */
	protected static function exemptionKind($treatment, $address, $storeId) {

		if ($treatment->kind === ConfigboxTaxTreatment::INTRA_EU_EXEMPT) {
			return 'intra-eu';
		}
		if ($treatment->kind === ConfigboxTaxTreatment::EXPORT_EXEMPT) {
			return 'export';
		}

		return self::legacyExemptionKind($address, $storeId);
	}

	/**
	 * The note of a VAT-free order without a recorded treatment (placed before 3.8.180), by the country
	 * flags it froze: 'intra-eu', 'export' or 'domestic' (no note).
	 *
	 * @param ConfigboxUserData $address
	 * @param int $storeId
	 * @return string
	 */
	protected static function legacyExemptionKind($address, $storeId) {

		$countryId = !empty($address->shipping_country_id) ? (int) $address->shipping_country_id : (int) $address->billing_country_id;
		$country = ConfigboxCountryHelper::getOrderCountry($countryId, $address->order_id);
		$store = ConfigboxStoreHelper::getStoreRecord($storeId);
		$storeCountryId = !empty($store->country_id) ? (int) $store->country_id : 0;

		if ($country && !empty($country->in_eu_vat_area) && trim((string) $address->vat_number) !== '') {
			return ($storeCountryId !== 0 && $storeCountryId === $countryId) ? 'domestic' : 'intra-eu';
		}

		return 'export';
	}

}
