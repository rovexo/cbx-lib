<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample: the ERP gives out the configuration codes. Copy to configuration_code_generators/erp_codes.php in the
 * customization folder and adapt the request and the answer to your system.
 *
 * Sends {"product": "WB", "parts": {"frame": "ST40", "width": "1400"}, "quantity": 1, "test": false} and expects
 * {"partCode": "WB-1400-ST40"} - or {"error": "Frame ST40 is not available at 1400"}.
 */
class CustomConfigurationCodeGeneratorErpCodes extends ConfigboxConfigurationCodeGenerator {

	/** The customer waits for the answer: give up soon. */
	const TIMEOUT_SECONDS = 5;

	public function getKey() {
		return 'erp_codes';
	}

	public function getLabel() {
		return KText::_('MY_CODE_ERP', 'ERP part codes');
	}

	public function getConfigFields() {
		return array(
			array('name' => 'url', 'type' => 'text', 'label' => KText::_('MY_CODE_ERP_URL', 'Address of the service'), 'required' => true),
			array('name' => 'token', 'type' => 'secret', 'label' => KText::_('MY_CODE_ERP_TOKEN', 'Access token')),
		);
	}

	public function getConfigurationProblem($settings, $product) {
		return (strpos((string) $settings->get('url', ''), 'https://') === 0) ? '' : KText::_('MY_CODE_ERP_URL_MISSING', 'Enter the address of the service, starting with https://');
	}

	public function generate(ConfigboxConfigurationCodeContext $context, $settings) {

		$parts = array();

		foreach ($context->getAnswers() as $answer) {
			$name = ($answer['internalName'] !== '') ? $answer['internalName'] : (string) $answer['questionId'];
			$parts[$name] = ($answer['sku'] !== '') ? $answer['sku'] : $answer['selection'];
		}

		$request = curl_init((string) $settings->get('url'));

		curl_setopt_array($request, array(
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => json_encode(array(
				'product'  => $context->getProductSku(),
				'parts'    => (object) $parts,
				'quantity' => $context->getQuantity(),
				'test'     => $context->isExample(),
			)),
			CURLOPT_HTTPHEADER     => array('Content-Type: application/json', 'Authorization: Bearer '.$settings->get('token', '')),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
		));

		$body = curl_exec($request);
		$status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);

		if ($body === false) {
			// What staff read on the order. The technical reason goes to the log.
			KLog::log('ERP part codes: '.curl_error($request), 'error');
			throw new Exception(KText::_('MY_CODE_ERP_DOWN', 'The ERP did not answer.'));
		}

		$answer = json_decode($body, true);

		if (!empty($answer['error'])) {
			throw new Exception(sprintf(KText::_('MY_CODE_ERP_REFUSED', 'The ERP gave no code: %s'), $answer['error']));
		}

		if ($status !== 200 || empty($answer['partCode'])) {
			throw new Exception(sprintf(KText::_('MY_CODE_ERP_UNEXPECTED', 'The ERP gave an answer without a code (HTTP %s).'), $status));
		}

		return (string) $answer['partCode'];
	}

}
