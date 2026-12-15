<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Provider discovery and settings resolution.
 *
 * A provider lives in payments/providers/<key>/provider.php declaring class
 * ConfigboxPaymentProvider<Ucfirstkey>; the customization dir's payments/providers/ mirror wins on
 * key collision, so a client install can override a shipped provider without forking it.
 *
 * Settings live on the PAYMENT METHOD row (`#__configbox_payment_methods`.params, ini style, as the
 * commercial method config always has) — a provider key alone has no settings of its own, which is
 * what lets one shop run e.g. two Stripe methods with different accounts.
 */
class ConfigboxPaymentRegistry {

	protected static $providers = null;

	/** @return ConfigboxPaymentProvider[] keyed by provider key */
	public static function getProviders() {

		if (self::$providers !== null) {
			return self::$providers;
		}

		self::$providers = array();

		$dirs = array(
			KenedoPlatform::p()->getComponentDir('com_configbox').'/payments/providers',
			KenedoPlatform::p()->getDirCustomization().'/payments/providers',
		);

		foreach ($dirs as $base) {
			if (is_dir($base) == false) {
				continue;
			}
			foreach (scandir($base) as $key) {
				if ($key[0] === '.' || is_file($base.'/'.$key.'/provider.php') == false) {
					continue;
				}
				$className = 'ConfigboxPaymentProvider'.ucfirst($key);
				if (class_exists($className) == false) {
					require_once($base.'/'.$key.'/provider.php');
				}
				if (class_exists($className)) {
					self::$providers[$key] = new $className();
				}
				else {
					KLog::log('Payments: provider dir "'.$key.'" has no class '.$className, 'error', '', 'payments');
				}
			}
		}

		return self::$providers;

	}

	/**
	 * @param string $key
	 * @return ConfigboxPaymentProvider
	 * @throws Exception unknown key — a stored payment naming a vanished provider must surface loudly
	 */
	public static function getProvider($key) {
		$providers = self::getProviders();
		if (isset($providers[$key]) == false) {
			throw new Exception('Payments: unknown provider "'.$key.'".');
		}
		return $providers[$key];
	}

	/**
	 * @param string $key
	 * @return bool
	 */
	public static function hasProvider($key) {
		$providers = self::getProviders();
		return isset($providers[$key]);
	}

	/**
	 * The provider settings of the (first published) payment method bound to $key, as KStorage.
	 * @return KStorage
	 */
	public static function getSettingsForProvider($key) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery(
			"SELECT `params` FROM `#__configbox_payment_methods` WHERE `provider` = :key AND `published` = '1' ORDER BY `ordering` LIMIT 1",
			array('key' => $key));
		$params = (string) $db->loadResult();
		// Through the one reader: secrets decrypt here and only here (docs §15b).
		return ConfigboxProviderSettings::readBlob($params);
	}

}
