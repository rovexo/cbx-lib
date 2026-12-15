<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPaymentSecrets - the one way to a classic payment method's credentials.
 *
 * PCI DSS 3.5/3.6 in spirit: as few copies of a secret as possible, each encrypted, read where it is
 * used and nowhere else.
 *
 * - **Where the secrets live.** In the payment method record only (`#__configbox_payment_methods.params`),
 *   encrypted with ConfigboxSecretStore. Which settings are secret is declared by the connector
 *   (`<connector>_get_secret_setting_keys()` in its administration.php) or, for a payment provider, by its
 *   config fields of type `secret`. That declaration is the single source of truth for the form, the
 *   writer, the order freeze, the log redaction and migration 3.8.200.
 * - **What an order keeps.** An order freezes the methods it was offered
 *   (`#__cbcheckout_order_payment_methods`) - the fees, the mode, the ids - but never their secrets
 *   (stripForOrder()). Behaviour that has to stay as it was at order time (test or live mode, the
 *   merchant id) still comes from the frozen copy.
 * - **Where a connector gets them.** At payment time - the payment page (bridge.php), the capture call,
 *   the notification (IPN) - from the LIVE method record, decrypted here: getSettingsForOrder() hands a
 *   connector the frozen settings with the live secrets laid over them, get() reads one. Rotating a key
 *   on the method therefore takes effect on the next action on any order, old ones included.
 * - **Never on the order object.** The decrypted values are not put back on `$orderRecord->payment->params`,
 *   which is passed around and printed; they exist only in the KStorage a connector asked for.
 *
 * A method that was deleted, or now runs on another connector than the one the order was placed with,
 * gives no secrets: such an order cannot be charged online any more (getUnpayableOrders(), shown on the
 * dashboard's setup checklist).
 *
 * @see docs/technical/com_configbox_payment_secrets.md
 */
class ConfigboxPaymentSecrets {

	/**
	 * Setting names that look like credentials - used only where no declaration can be read (the
	 * connector's folder is gone, or the frozen row names no connector). Over-matching is the safe side
	 * there: such a row is never read for its secrets anyway.
	 */
	const FALLBACK_SECRET_PATTERN = '/(secret|passw|passphrase|licen[cs]e|signature|token|private|transactionkey|md5|site_code|api_key)/i';

	/** Order statuses in which an order can still be paid: In Checkout, Ordered, Awaiting payment. */
	const UNPAID_STATUSES = array(1, 2, 15);

	/** @var object[] live method rows by id, per request */
	protected static $liveMethods = array();

	// ============================================================================================
	// The declaration
	// ============================================================================================

	/**
	 * The names of the secret settings of a connector or payment provider.
	 *
	 * @param string $connectorName legacy connector ('' for a provider method)
	 * @param string $providerKey   payment provider ('' for a connector method)
	 * @return string[]|null null: unknown (connector folder or provider gone) - callers fall back to the pattern
	 */
	public static function getSecretKeys($connectorName, $providerKey = '') {

		if ((string) $providerKey !== '') {
			try {
				$keys = array();
				foreach (ConfigboxPaymentRegistry::getProvider($providerKey)->getConfigFields() as $field) {
					if (($field['type'] ?? '') === 'secret') {
						$keys[] = (string) $field['name'];
					}
				}
				return $keys;
			}
			catch (Exception $e) {
				return null;
			}
		}

		if (self::isNoConnector($connectorName)) {
			return null;
		}

		return ConfigboxPspHelper::getPspConnectorSecretKeys($connectorName);
	}

	/**
	 * Whether a connector_name names no legacy connector. Provider methods carry '' - or '0', written by an
	 * older form (the select's empty value cast to a number).
	 *
	 * @param string|null $connectorName
	 * @return bool
	 */
	public static function isNoConnector($connectorName) {
		return in_array((string) $connectorName, array('', '0'), true);
	}

	/**
	 * A legacy connector's settings as field declarations (name + type `secret` or `text`) - the shape
	 * ConfigboxProviderSettings reads, so connector blobs are written by the same writer as provider ones.
	 *
	 * @param string $connectorName
	 * @return array[]
	 */
	public static function getConnectorFields($connectorName) {

		$secretKeys = (array) self::getSecretKeys($connectorName);
		$fields = array();

		foreach (ConfigboxPspHelper::getPspConnectorSettingKeys($connectorName) as $key) {
			$fields[] = array('name' => (string) $key, 'type' => in_array($key, $secretKeys, true) ? 'secret' : 'text');
		}

		return $fields;
	}

	/**
	 * Whether $key counts as secret, for the declared list or (null) the fallback pattern.
	 *
	 * @param string        $key
	 * @param string[]|null $secretKeys
	 * @return bool
	 */
	public static function isSecretKey($key, $secretKeys) {
		if ($secretKeys === null) {
			return (bool) preg_match(self::FALLBACK_SECRET_PATTERN, (string) $key);
		}
		return in_array((string) $key, $secretKeys, true);
	}

	// ============================================================================================
	// Blobs (the ini lines key="value" of the params column)
	// ============================================================================================

	/**
	 * The ini blob for pairs - the same encoding ConfigboxProviderSettings writes (quotes as a sentinel).
	 *
	 * @param string[] $pairs
	 * @return string
	 */
	public static function buildBlob(array $pairs) {
		$lines = array();
		foreach ($pairs as $key => $value) {
			$value = trim(preg_replace('/[\x00-\x1F\x7F]/', '', (string) $value));
			$lines[] = $key.'="'.str_replace('"', ConfigboxProviderSettings::QUOTE_SENTINEL, $value).'"';
		}
		return implode("\n", $lines);
	}

	/**
	 * The blob without its secrets: the declared keys, every encrypted value whatever its key, and - with
	 * no declaration ($secretKeys null) - every key that looks like a credential.
	 *
	 * Pure (string in, string out). An unchanged blob comes back byte for byte, which keeps the
	 * migration idempotent.
	 *
	 * @param string        $blob
	 * @param string[]|null $secretKeys
	 * @return string
	 */
	public static function stripBlob($blob, $secretKeys) {

		$blob = (string) $blob;
		if (trim($blob) === '') {
			return $blob;
		}

		$pairs = ConfigboxProviderSettings::parseBlob($blob);
		$kept = array();
		$removed = false;

		foreach ($pairs as $key => $value) {
			if (self::isSecretKey($key, $secretKeys) || ConfigboxSecretStore::isEncrypted($value)) {
				$removed = true;
				continue;
			}
			$kept[$key] = $value;
		}

		return $removed ? self::buildBlob($kept) : $blob;
	}

	/**
	 * What an order may keep of a payment method's params.
	 *
	 * @param string $connectorName
	 * @param string $providerKey
	 * @param string $blob
	 * @return string
	 */
	public static function stripForOrder($connectorName, $providerKey, $blob) {
		return self::stripBlob($blob, self::getSecretKeys($connectorName, $providerKey));
	}

	/**
	 * The blob with its declared secrets encrypted (plaintext from before 3.8.200 / before the first
	 * save through the form). Everything else stays as it is.
	 *
	 * @param string   $blob
	 * @param string[] $secretKeys
	 * @return string
	 */
	public static function encryptBlobSecrets($blob, array $secretKeys) {

		$pairs = ConfigboxProviderSettings::parseBlob((string) $blob);
		$changed = false;

		foreach ($pairs as $key => $value) {
			if (in_array((string) $key, $secretKeys, true) && (string) $value !== '' && !ConfigboxSecretStore::isEncrypted($value)) {
				$pairs[$key] = ConfigboxSecretStore::encrypt((string) $value);
				$changed = true;
			}
		}

		return $changed ? self::buildBlob($pairs) : (string) $blob;
	}

	/**
	 * Builds a connector method's blob from the submitted form - the legacy half of
	 * KenedoPropertyPaymentmethodparams::getDataFromRequest(). Secrets are encrypted, a blank secret keeps
	 * the stored one, a secret whose Remove was pressed (`<key>__secret_clear=1`) is emptied.
	 *
	 * @param string   $connectorName
	 * @param string[] $submitted  setting => submitted value
	 * @param string[] $cleared    secret settings whose Remove was pressed
	 * @param string   $storedBlob the record's current blob
	 * @return string
	 */
	public static function buildConnectorBlob($connectorName, array $submitted, array $cleared, $storedBlob) {

		$fields = self::getConnectorFields($connectorName);

		if ($cleared) {
			$stored = ConfigboxProviderSettings::parseBlob((string) $storedBlob);
			foreach ($cleared as $key) {
				unset($stored[$key]);
			}
			$storedBlob = self::buildBlob($stored);
		}

		return ConfigboxProviderSettings::buildBlobFromFields($fields, $submitted, (string) $storedBlob);
	}

	// ============================================================================================
	// The form
	// ============================================================================================

	/**
	 * A connector settings.php's input for a secret: "Stored - ends in ‧‧‧‧1234" + Replace / Remove, or an
	 * empty input. The value is never written into the page.
	 *
	 * @param KenedoPropertyPaymentmethodparams $property the params property rendering the settings ($this in settings.php)
	 * @param string $key
	 * @return string HTML
	 */
	public static function renderConnectorSecretInput($property, $key) {

		$blob = $property->getStoredBlob();
		$pairs = ConfigboxProviderSettings::parseBlob($blob);
		$stored = isset($pairs[$key]) ? (string) $pairs[$key] : '';
		$state = ($stored === '') ? null : KenedoPropertySecret::getEnding((string) ConfigboxSecretStore::decrypt($stored));

		return KenedoPropertySecret::renderSecretInput('psp-secret-'.$key, $key, $state, false, true);
	}

	// ============================================================================================
	// Payment time
	// ============================================================================================

	/**
	 * The live method row (id, connector_name, provider, params), cached per request.
	 *
	 * @param int $methodId
	 * @return object|null
	 */
	public static function getLiveMethod($methodId) {

		$methodId = (int) $methodId;
		if (!$methodId) {
			return null;
		}

		if (!array_key_exists($methodId, self::$liveMethods)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `connector_name`, `provider`, `params` FROM `#__configbox_payment_methods` WHERE `id` = :id",
				array('id' => $methodId));
			self::$liveMethods[$methodId] = $db->loadObject() ?: null;
		}

		return self::$liveMethods[$methodId];
	}

	/** Forget the cached method rows (after a save in the same request, and for tests). */
	public static function flushCache() {
		self::$liveMethods = array();
	}

	/**
	 * One secret of a payment method, decrypted, from the live record.
	 *
	 * @param int         $methodId
	 * @param string      $key
	 * @param string      $default
	 * @param string|null $expectedConnector the connector the caller works for - a method that now runs on
	 *                                       another one answers $default (one PSP never gets another's key)
	 * @return string
	 */
	public static function get($methodId, $key, $default = '', $expectedConnector = null) {

		$method = self::getLiveMethod($methodId);

		if (!$method) {
			KLog::log('Payment secrets: payment method '.(int) $methodId.' does not exist any more - its credentials are not available.', 'payment');
			return $default;
		}

		if ($expectedConnector !== null && (string) $method->connector_name !== (string) $expectedConnector) {
			KLog::log('Payment secrets: payment method '.(int) $methodId.' runs on "'.$method->connector_name.'" now, not on "'.$expectedConnector.'" - its credentials are not handed over.', 'payment');
			return $default;
		}

		$pairs = ConfigboxProviderSettings::parseBlob((string) $method->params);

		if (!isset($pairs[$key]) || (string) $pairs[$key] === '') {
			return $default;
		}

		return (string) ConfigboxSecretStore::decrypt((string) $pairs[$key]);
	}

	/**
	 * The settings a connector works with for an order: the order's frozen settings (as they were when
	 * the order was placed) with the live method's secrets laid over them. For bridge.php
	 * (`$this->pspSettings`), the capture tasks and the IPN classes (setPaymentOptionSettings()).
	 *
	 * @param ConfigboxOrderData $orderRecord
	 * @return KStorage
	 */
	public static function getSettingsForOrder($orderRecord) {

		$payment = isset($orderRecord->payment) ? $orderRecord->payment : null;

		if (!$payment) {
			return new KStorage();
		}

		$frozen = ($payment->params instanceof KStorage) ? (array) $payment->params->getProperties() : ConfigboxProviderSettings::parseBlob((string) $payment->params);
		$settings = new KStorage($frozen);

		$connectorName = (string) $payment->connector_name;
		$secretKeys = self::getSecretKeys($connectorName);

		if (!$secretKeys) {
			return $settings;
		}

		$method = self::getLiveMethod((int) $payment->id);

		if (!$method || (string) $method->connector_name !== $connectorName) {
			KLog::log('Payment secrets: order '.(int) $orderRecord->id.' was placed with payment method '.(int) $payment->id.' ("'.$connectorName.'"), which '
				.($method ? 'runs on "'.$method->connector_name.'" now' : 'was deleted').' - the order cannot be charged online.', 'payment');
			return $settings;
		}

		$live = ConfigboxProviderSettings::parseBlob((string) $method->params);

		foreach ($secretKeys as $key) {
			$settings->set($key, isset($live[$key]) ? (string) ConfigboxSecretStore::decrypt((string) $live[$key]) : '');
		}

		return $settings;
	}

	/**
	 * Settings for a log line: every secret replaced by "(hidden)".
	 *
	 * @param KStorage|array $settings
	 * @param string         $connectorName
	 * @return array
	 */
	public static function redact($settings, $connectorName) {

		$pairs = ($settings instanceof KStorage) ? (array) $settings->getProperties() : (array) $settings;
		$secretKeys = self::getSecretKeys($connectorName);

		foreach ($pairs as $key => $value) {
			if ((string) $value !== '' && (self::isSecretKey($key, $secretKeys) || ConfigboxSecretStore::isEncrypted($value))) {
				$pairs[$key] = '(hidden)';
			}
		}

		return $pairs;
	}

	// ============================================================================================
	// Orders that cannot be paid any more
	// ============================================================================================

	/**
	 * Unpaid classic orders whose payment method was deleted or now runs on another connector - they
	 * cannot be charged online any more (there is no credential for them, and keeping one on the order
	 * would be the thing this class exists to prevent).
	 *
	 * @param int $limit
	 * @return object[] id, created_on, payment_id, connector_name, live_connector (null: deleted)
	 */
	public static function getUnpayableOrders($limit = 50) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT o.`id`, o.`created_on`, o.`payment_id`, f.`connector_name`, m.`connector_name` AS `live_connector`
			FROM `#__cbcheckout_order_records` AS o
			JOIN `#__cbcheckout_order_payment_methods` AS f ON f.`order_id` = o.`id` AND f.`id` = o.`payment_id`
			LEFT JOIN `#__configbox_payment_methods` AS m ON m.`id` = o.`payment_id`
			WHERE o.`status` IN (".implode(',', array_map('intval', self::UNPAID_STATUSES)).")
			AND f.`connector_name` NOT IN ('', '0')
			AND (m.`id` IS NULL OR m.`connector_name` != f.`connector_name`)
			ORDER BY o.`id` DESC
			LIMIT ".(int) $limit);

		return (array) $db->loadObjectList();
	}

	// ============================================================================================
	// Migration 3.8.200 (and the specs that re-run it)
	// ============================================================================================

	/**
	 * Encrypts the declared secrets stored in plain text in the payment method records.
	 *
	 * @return int methods changed
	 */
	public static function encryptStoredMethodSecrets() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `connector_name`, `provider`, `params` FROM `#__configbox_payment_methods` WHERE `params` IS NOT NULL AND `params` != ''");
		$methods = (array) $db->loadObjectList();

		$changed = 0;

		foreach ($methods as $method) {

			$secretKeys = self::getSecretKeys((string) $method->connector_name, (string) ($method->provider ?? ''));

			if (!$secretKeys) {
				continue;
			}

			$blob = self::encryptBlobSecrets((string) $method->params, $secretKeys);

			if ($blob !== (string) $method->params) {
				$db->setPreparedQuery("UPDATE `#__configbox_payment_methods` SET `params` = :params WHERE `id` = :id",
					array('params' => $blob, 'id' => (int) $method->id));
				$db->query();
				$changed++;
			}
		}

		self::flushCache();

		return $changed;
	}

	/**
	 * Removes the secrets from every order's frozen payment methods. Orders copy the same few blobs over
	 * and over, so the work is per distinct blob (compared byte for byte), one UPDATE each, in one
	 * transaction - not per row.
	 *
	 * @return array rows (order rows changed), blobs (distinct blobs changed), undeclared (connectors
	 *               stripped by the fallback pattern), unpayable (unpaid orders whose method is gone)
	 * @throws Exception
	 */
	public static function stripFrozenOrderSecrets() {

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT DISTINCT `connector_name`, CAST(`params` AS BINARY) AS `params` FROM `#__cbcheckout_order_payment_methods` WHERE `params` IS NOT NULL AND `params` != ''");
		$blobs = (array) $db->loadObjectList();

		$rows = 0;
		$changedBlobs = 0;
		$undeclared = array();
		$keysByConnector = array();

		$db->startTransaction();

		try {
			foreach ($blobs as $blob) {

				$connectorName = (string) $blob->connector_name;

				if (!array_key_exists($connectorName, $keysByConnector)) {
					// A frozen row names no provider: a provider method ('' connector) keeps its secrets
					// encrypted, and those go by their prefix; the pattern does the rest.
					$keysByConnector[$connectorName] = self::isNoConnector($connectorName) ? null : self::getSecretKeys($connectorName);
					if ($keysByConnector[$connectorName] === null && !self::isNoConnector($connectorName)) {
						$undeclared[] = $connectorName;
					}
				}

				$stripped = self::stripBlob((string) $blob->params, $keysByConnector[$connectorName]);

				if ($stripped === (string) $blob->params) {
					continue;
				}

				$db->setPreparedQuery("UPDATE `#__cbcheckout_order_payment_methods` SET `params` = :stripped
					WHERE `connector_name` = :connector AND CAST(`params` AS BINARY) = CAST(:params AS BINARY)",
					array('stripped' => $stripped, 'connector' => $connectorName, 'params' => (string) $blob->params));
				$db->query();

				$rows += (int) $db->getAffectedRows();
				$changedBlobs++;
			}
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		$db->commitTransaction();

		return array(
			'rows' => $rows,
			'blobs' => $changedBlobs,
			'undeclared' => $undeclared,
			'unpayable' => count(self::getUnpayableOrders(1000)),
		);
	}

}
