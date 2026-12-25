<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce2ProviderApplepay - Apple Pay as a payment method of its own in the Commerce checkout.
 *
 * Apple Pay is a wallet, not a payment service provider: it hands over an encrypted card, and somebody has to charge it.
 * That is the processor, chosen in the settings: Stripe or Mollie, with the store's account there. The processor also
 * vouches for the store at Apple, so the store needs no Apple Developer account and no certificates.
 *
 * The customer sees Apple's button on our payment page (views/commerce2payment/tmpl/applepay.php) and confirms in
 * Apple's sheet, over the page.
 *
 * A processor is a folder with a processor.php: processors/<key>/ here, or applepay_processors/<key>/ in the customization
 * folder, which wins. Its class Commerce2ApplepayProcessor<Key> implements Commerce2PaymentProvider with getKey()
 * "applepay", getTitle() for the settings, renderSettings($settings), and in getClientAssets() the config's `module`: the
 * AMD module that puts the button on the page. This class passes everything on to the chosen one. A payment stays with the
 * processor it was begun with, also when the store has chosen another one since; a processor says which webhook calls are
 * its own with ownsWebhook(Commerce2PaymentCallback $req): bool.
 */
class Commerce2ProviderApplepay extends Commerce2PaymentProviderBase {

	const DEFAULT_PROCESSOR = 'stripe';

	/** @var Commerce2PaymentProvider[]|null */
	protected $processors = null;

	public function getKey() {
		return 'applepay';
	}

	public function getTitle() {
		return KText::_('COMMERCE2_PAYMENT_APPLEPAY_TITLE', 'Apple Pay');
	}

	/**
	 * @return Commerce2PaymentProvider[] key => processor, the ones of the customization folder included
	 */
	public function getProcessors() {

		if ($this->processors !== null) {
			return $this->processors;
		}

		$folders = array(self::DEFAULT_PROCESSOR => ''); // Stands first in the settings
		foreach (array(__DIR__.'/processors', KenedoPlatform::p()->getDirCustomization().'/applepay_processors') as $dir) {
			foreach ((is_dir($dir) ? KenedoFileHelper::getFolders($dir) : array()) ?: array() as $key) {
				if (Commerce2PaymentProviderRegistry::sanitizeKey($key) === $key && is_file($dir.'/'.$key.'/processor.php')) {
					$folders[$key] = $dir.'/'.$key;
				}
			}
		}

		$this->processors = array();
		foreach ($folders as $key => $folder) {
			require_once($folder.'/processor.php');
			$class = 'Commerce2ApplepayProcessor'.ucfirst($key);
			$processor = class_exists($class) ? new $class() : null;
			if ($processor instanceof Commerce2PaymentProvider) {
				$this->processors[$key] = $processor;
			}
			else {
				KLog::log('Apple Pay: "'.$folder.'/processor.php" has no class '.$class.' that implements Commerce2PaymentProvider.', 'error');
			}
		}

		return $this->processors;
	}

	/** @return string */
	public function getProcessorKey($settings) {
		return (string) $settings->get('processor', '') ?: self::DEFAULT_PROCESSOR;
	}

	/**
	 * @param object $settings
	 * @return Commerce2PaymentProvider|null null when the chosen one is gone
	 */
	public function getProcessor($settings) {
		return $this->getProcessors()[$this->getProcessorKey($settings)] ?? null;
	}

	/** @return Commerce2PaymentProvider */
	protected function requireProcessor($settings) {
		$processor = $this->getProcessor($settings);
		if (!$processor) {
			throw new Exception('Apple Pay: there is no processor "'.$this->getProcessorKey($settings).'".');
		}
		return $processor;
	}

	/**
	 * @param object $settings
	 * @param string $condition On the ledger's row `p`, with the placeholder :id
	 * @param int    $id
	 * @return Commerce2PaymentProvider The processor a payment was begun with, else the chosen one
	 */
	protected function getProcessorOfPayment($settings, $condition, $id) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT p.`raw_response` FROM `#__cbx_payment` AS p WHERE ".$condition." AND p.`provider_key` = 'applepay' ORDER BY p.`id` DESC LIMIT 1", array('id' => (int) $id));
		$raw = json_decode((string) $db->loadResult(), true);
		$key = is_array($raw) ? (string) ($raw['processor'] ?? $raw['clientPayload']['processor'] ?? '') : '';

		return $this->getProcessors()[$key] ?? $this->requireProcessor($settings);
	}

	/**
	 * What a processor says about a payment replaces the ledger's data: the processor's key goes along.
	 *
	 * @param Commerce2PaymentProvider $processor
	 * @param Commerce2PaymentOutcome|null $outcome
	 * @return Commerce2PaymentOutcome|null
	 */
	protected function keepProcessor($processor, $outcome) {
		if ($outcome && is_array($outcome->raw)) {
			$outcome->raw['processor'] = (string) array_search($processor, $this->getProcessors(), true);
		}
		return $outcome;
	}

	public function getSettingKeys() {
		$keys = array('processor');
		foreach ($this->getProcessors() as $processor) {
			$keys = array_merge($keys, $processor->getSettingKeys());
		}
		return array_values(array_unique($keys));
	}

	public function getSecretSettingKeys() {
		$keys = array();
		foreach ($this->getProcessors() as $processor) {
			$keys = array_merge($keys, Commerce2ProviderSecrets::getSecretKeys($processor));
		}
		return array_values(array_unique($keys));
	}

	public function isConfigured($settings) {
		$processor = $this->getProcessor($settings);
		return $processor && $processor->isConfigured($settings);
	}

	public function getInputMode() {
		return 'embedded';
	}

	public function supportsWebhook() {
		return true;
	}

	/** The page's hint about test card numbers does not fit: Apple Pay takes the cards in the customer's Wallet. tmpl/applepay.php has its own. */
	public function isTestMode($settings) {
		return false;
	}

	public function getClientAssets($settings) {
		$assets = $this->requireProcessor($settings)->getClientAssets($settings);
		// Outside Safari, Apple shows its code for the iPhone in a window that answers the page
		$assets['opensWindow'] = true;
		$assets['config'] = array('flow' => 'form', 'isWallet' => true) + (array) ($assets['config'] ?? array()) + array('part' => 'applepay');
		return $assets;
	}

	public function startPayment(Commerce2PaymentContext $ctx) {
		if ($this->isConfigured($ctx->settings) == false) {
			return Commerce2PaymentResult::failed(KText::_('COMMERCE2_PAYMENT_PROVIDER_UNAVAILABLE'));
		}
		$result = $this->requireProcessor($ctx->settings)->startPayment($ctx);
		if ($result->clientPayload !== null) {
			$result->clientPayload['processor'] = $this->getProcessorKey($ctx->settings);
		}
		return $result;
	}

	public function confirmPayment(Commerce2PaymentContext $ctx, $client) {
		$processor = $this->getProcessorOfPayment($ctx->settings, 'p.`id` = :id', (int) $ctx->paymentId);
		return $this->keepProcessor($processor, $processor->confirmPayment($ctx, $client));
	}

	public function handleCallback(Commerce2PaymentCallback $req) {

		if ($req->source !== Commerce2PaymentCallback::SOURCE_WEBHOOK) {
			$processor = $this->getProcessorOfPayment($req->settings, 'p.`order_id` = :id', (int) $req->orderId);
			return $this->keepProcessor($processor, $processor->handleCallback($req));
		}

		foreach ($this->getProcessors() as $processor) {
			if (method_exists($processor, 'ownsWebhook') && $processor->ownsWebhook($req)) {
				return $this->keepProcessor($processor, $processor->handleCallback($req));
			}
		}
		return $this->requireProcessor($req->settings)->handleCallback($req);
	}

	public function getPaymentStatus(Commerce2PaymentContext $ctx) {
		$processor = $this->getProcessorOfPayment($ctx->settings, 'p.`id` = :id', (int) $ctx->paymentId);
		return $this->keepProcessor($processor, $processor->getPaymentStatus($ctx));
	}

	public function withdrawPayment(Commerce2PaymentContext $ctx) {
		$processor = $this->getProcessorOfPayment($ctx->settings, 'p.`id` = :id', (int) $ctx->paymentId);
		return method_exists($processor, 'withdrawPayment') && $processor->withdrawPayment($ctx);
	}

}
