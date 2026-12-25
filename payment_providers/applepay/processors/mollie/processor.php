<?php
defined('CB_VALID_ENTRY') or die();

// Mollie's class, a store's own version of it included
require_once(Commerce2PaymentProviderRegistry::getProviderFolder('mollie').'/provider.php');

/**
 * Apple Pay charged by Mollie: the Mollie provider with Apple Pay as its only method, on a page that shows just Apple's
 * button. See Commerce2ProviderMollie for how the sheet is opened and the token charged.
 *
 * @see docs.mollie.com/docs/direct-integration-of-apple-pay
 */
class Commerce2ApplepayProcessorMollie extends Commerce2ProviderMollie {

	const PROVIDER_KEY = 'applepay';

	public function getTitle() {
		return 'Mollie';
	}

	protected function getFields() {
		$fields = parent::getFields();
		return array('api_key' => $fields['api_key'], 'applepay_session_key' => $fields['applepay_session_key']);
	}

	public function getMethodChoices() {
		return array();
	}

	protected function getSettingsHint() {
		return KText::_('COMMERCE2_PAYMENT_APPLEPAY_MOLLIE_HINT', 'Switch Apple Pay on in your Mollie dashboard. Then download Mollie\'s domain file and put it on your website, so that it opens at the address below.');
	}

	/** @return string Where Mollie's domain file goes, and where it comes from */
	protected function renderSettingsFooter($settings) {
		$path = '/.well-known/apple-developer-merchantid-domain-association';
		$host = (string) parse_url(self::getWebhookUrl(), PHP_URL_HOST);
		$html = '<div class="cb-field property-type-string commerce2-applepay-domain-file">';
		$html .= '<div class="property-label">'.hsc(KText::_('COMMERCE2_PAYMENT_APPLEPAY_DOMAIN_FILE', 'Domain file')).'</div>';
		$html .= '<div class="property-body"><code>'.hsc('https://'.$host.$path).'</code>';
		$html .= '<div class="form-text"><a href="https://www.mollie.com'.$path.'" target="_blank" rel="noopener">'.hsc(KText::_('COMMERCE2_PAYMENT_APPLEPAY_DOMAIN_FILE_GET', 'Download the file from Mollie')).'</a></div>';
		return $html.'</div></div>';
	}

	/** @return bool */
	public function ownsWebhook(Commerce2PaymentCallback $req) {
		return strpos((string) $req->param('id', ''), 'tr_') === 0;
	}

	public function isAgentOnly($settings = null) {
		return false;
	}

	public function getClientAssets($settings) {
		return array('config' => array('part' => 'applepay', 'module' => 'configbox/payments/applepaysession'));
	}

	/** Not asked for at Mollie: Apple Pay is all there is, and the payment says when it is not switched on. */
	protected function getMethods(Commerce2PaymentContext $ctx) {
		return array(array('id' => self::METHOD_APPLEPAY, 'title' => 'Apple Pay', 'image' => ''));
	}

}
