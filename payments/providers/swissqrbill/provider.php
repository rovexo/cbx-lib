<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Swiss QR-bill — bank transfer the way Switzerland actually does it.
 *
 * Instructions flow: the payment-result page (and the order detail) show the payment part — the
 * creditor, the amount, and a STRUCTURED reference the customer's banking app carries through to
 * the credit advice, which is what makes reconciliation possible. Settlement is manual in the
 * ledger (the designed path, not a workaround); camt.053 import is a listed future step.
 *
 * The reference is an ISO 11649 Creditor Reference (`RFxx…`), generated from the payment id — valid
 * with ANY IBAN. (QRR references need a QR-IBAN + banker-issued customer id; SCOR is the standard
 * that works for every shop out of the box. The setting exists so QRR can be added without schema
 * change.) The machine-readable Swiss QR Code payload (SPC) is persisted as data, and the QR
 * IMAGE renders from it at view time through the vendored chillerlan/php-qrcode (MIT + Apache-2.0
 * portions; see external/chillerlan/) — renderQrSvg() below, Swiss cross composed over the centre.
 */
class ConfigboxPaymentProviderSwissqrbill extends ConfigboxPaymentProvider {

	public function getKey() {
		return 'swissqrbill';
	}

	public function getTitle() {
		return KText::_('PAYMENTS_SWISSQR_TITLE', 'Swiss QR-bill (bank transfer)');
	}

	public function getFlow($settings) {
		return ConfigboxPaymentFlow::INSTRUCTIONS;
	}

	public function getConfigFields() {
		return array(
			$this->productInfoField('PAYMENTS_SWISSQR_PRODUCT'),
			array('name' => 'creditor_iban', 'type' => 'text', 'label' => 'IBAN', 'required' => true,
				'helpText' => KText::_('PAYMENTS_SWISSQR_IBAN_HELP')),
			array('name' => 'creditor_name', 'type' => 'text', 'label' => KText::_('Account holder'), 'required' => true,
				'helpText' => KText::_('PAYMENTS_SWISSQR_NAME_HELP')),
			array('name' => 'creditor_street', 'type' => 'text', 'label' => KText::_('Street and number'),
				'helpText' => KText::_('PAYMENTS_SWISSQR_ADDRESS_HELP')),
			array('name' => 'creditor_city', 'type' => 'text', 'label' => KText::_('Postal code and city'),
				'helpText' => KText::_('PAYMENTS_SWISSQR_ADDRESS_HELP')),
			array('name' => 'creditor_country', 'type' => 'text', 'label' => KText::_('Country code'), 'default' => 'CH',
				'helpText' => KText::_('PAYMENTS_SWISSQR_COUNTRY_HELP')),
		);
	}

	public function isConfigured($settings) {
		return self::ibanLooksValid((string) $settings->get('creditor_iban', ''))
			&& trim((string) $settings->get('creditor_name', '')) !== '';
	}

	public function getConfigurationProblem($settings) {
		if (self::ibanLooksValid((string) $settings->get('creditor_iban', '')) == false) {
			return KText::_('PAYMENTS_SWISSQR_PROBLEM_IBAN');
		}
		if (trim((string) $settings->get('creditor_name', '')) === '') {
			return KText::_('PAYMENTS_SWISSQR_PROBLEM_NAME');
		}
		return '';
	}

	public function begin(ConfigboxPaymentContext $ctx) {

		$reference = self::creditorReference($ctx->paymentId);
		$amountMajor = number_format(ConfigboxPaymentUrls::toMajor($ctx->amountMinor, $ctx->currency), 2, '.', '');
		$s = $ctx->settings;

		// The Swiss QR Code payload (SPC / version 0200), SCOR reference. Rendered as data on the
		// payment part; becomes the QR image's content once the lib decision lands.
		$payload = implode("\n", array(
			'SPC', '0200', '1',
			strtoupper(str_replace(' ', '', (string) $s->get('creditor_iban'))),
			'K', (string) $s->get('creditor_name'), (string) $s->get('creditor_street'), (string) $s->get('creditor_city'),
			'', '', strtoupper((string) $s->get('creditor_country', 'CH')),
			'', '', '', '', '', '', '',
			$amountMajor, $ctx->currency,
			'', '', '', '', '', '', '',
			'SCOR', $reference,
			KText::sprintf('PAYMENTS_SWISSQR_UNSTRUCTURED', $ctx->orderNumber),
			'EPD',
		));

		return ConfigboxPaymentStep::instructions(array(
			'kind'       => 'swissqrbill',
			'headline'   => KText::_('PAYMENTS_SWISSQR_HEADLINE'),
			'creditor'   => array(
				'name' => (string) $s->get('creditor_name'),
				'iban' => strtoupper(trim((string) $s->get('creditor_iban'))),
				'street' => (string) $s->get('creditor_street'),
				'city' => (string) $s->get('creditor_city'),
			),
			'amount'     => $amountMajor,
			'currency'   => $ctx->currency,
			'reference'  => $reference,
			'qrPayload'  => $payload,
		), $reference, array('reference' => $reference));

	}

	/**
	 * ISO 11649: RF + two check digits + reference body. Check digits are mod-97-10 over
	 * body + "RF00" with letters mapped A=10…Z=35 — same arithmetic as IBAN validation.
	 */
	public static function creditorReference($paymentId) {

		$body = 'CBX'.str_pad((string) (int) $paymentId, 8, '0', STR_PAD_LEFT);

		$numeric = '';
		foreach (str_split($body.'RF00') as $char) {
			$numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
		}

		// bcmod-free mod 97 over an arbitrarily long digit string.
		$remainder = 0;
		foreach (str_split($numeric) as $digit) {
			$remainder = ($remainder * 10 + (int) $digit) % 97;
		}
		$check = str_pad((string) (98 - $remainder), 2, '0', STR_PAD_LEFT);

		return 'RF'.$check.$body;

	}

	/** Structural IBAN check incl. the mod-97 test — refuses typos, not a bank lookup. */
	public static function ibanLooksValid($iban) {

		$iban = strtoupper(preg_replace('/\s+/', '', (string) $iban));
		if (preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban) == false) {
			return false;
		}

		$rearranged = substr($iban, 4).substr($iban, 0, 4);
		$numeric = '';
		foreach (str_split($rearranged) as $char) {
			$numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
		}
		$remainder = 0;
		foreach (str_split($numeric) as $digit) {
			$remainder = ($remainder * 10 + (int) $digit) % 97;
		}
		return $remainder === 1;

	}

	/**
	 * The Swiss QR code as inline SVG — the SPC payload through the vendored chillerlan renderer,
	 * with the Swiss cross mark composed over the centre. ECC level M is MANDATED by the Swiss
	 * Implementation Guidelines precisely so the cross may cover the middle modules; the mark is
	 * 7mm of the 46mm code, ~15% of the side. Rendered at view time from the persisted payload
	 * (never stored — the payload is the record, the image is presentation).
	 *
	 * @param string $payload the SPC string persisted in the payment's instructions
	 * @return string SVG markup, or '' when rendering is unavailable (the text payment part stands alone)
	 */
	public static function renderQrSvg($payload) {

		try {
			require_once(dirname(__FILE__, 4).'/external/chillerlan/autoload.php');
			configboxChillerlanAutoload();

			$options = new \chillerlan\QRCode\QROptions(array(
				'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
				'outputBase64' => false,
				'addQuietzone' => true,
				'svgAddXmlHeader' => false,
			));

			$svg = (new \chillerlan\QRCode\QRCode($options))->render($payload);

			// Compose the Swiss cross: parse the viewBox for the coordinate space, then a white
			// separating field, the black square, and the white cross bars, centred.
			if (preg_match('/viewBox="0 0 (\d+(?:\.\d+)?) (\d+(?:\.\d+)?)"/', $svg, $m)) {
				$side = (float) $m[1];
				$mark = $side * 0.1522;          // 7mm of 46mm
				$field = $mark * 1.17;           // the white separation border around the mark
				$c = $side / 2;
				$bar = $mark * 0.20;             // cross bar thickness
				$arm = $mark * 0.62;             // cross bar length
				$cross = sprintf(
					'<g class="swiss-cross">'
					.'<rect x="%1$F" y="%2$F" width="%3$F" height="%3$F" fill="#fff"/>'
					.'<rect x="%4$F" y="%5$F" width="%6$F" height="%6$F" fill="#000"/>'
					.'<rect x="%7$F" y="%8$F" width="%9$F" height="%10$F" fill="#fff"/>'
					.'<rect x="%8$F" y="%7$F" width="%10$F" height="%9$F" fill="#fff"/>'
					.'</g>',
					$c - $field / 2, $c - $field / 2, $field,
					$c - $mark / 2, $c - $mark / 2, $mark,
					$c - $bar / 2, $c - $arm / 2, $bar, $arm
				);
				$svg = str_replace('</svg>', $cross.'</svg>', $svg);
			}

			return $svg;
		}
		catch (Throwable $e) {
			KLog::log('Swiss QR image rendering failed: '.$e->getMessage(), 'error', '', 'payments');
			return '';
		}

	}

}
