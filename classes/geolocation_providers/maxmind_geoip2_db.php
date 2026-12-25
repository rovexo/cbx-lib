<?php
defined('CB_VALID_ENTRY') or die();

/**
 * MaxMind's database file on this server (GeoLite2 or GeoIP2, City or Country). Nothing about the visitor leaves the
 * server. The file is uploaded or fetched on the Settings screen (ConfigboxGeolocationDatabase).
 */
class ConfigboxGeolocationProviderMaxmindGeoip2Db extends ConfigboxGeolocationProvider {

	public function getKey() {
		return 'maxmind_geoip2_db';
	}

	public function getLabel() {
		return KText::_('GEOLOCATION_MAXMIND_DB', 'MaxMind – database file on this server');
	}

	public function getOrdering() {
		return 100;
	}

	public function sendsAddress() {
		return false;
	}

	public function getConfigFields() {
		return array(
			array(
				'name'     => 'maxmind_edition',
				'type'     => 'select',
				'label'    => KText::_('GEOLOCATION_MAXMIND_EDITION', 'Database to download'),
				'choices'  => ConfigboxGeolocationDatabase::getEditions(),
				'default'  => 'GeoLite2-City',
				'helpText' => KText::_('GEOLOCATION_MAXMIND_EDITION_HELP', 'For Download from MaxMind only. A Country database fills in the country but no state, city or postal code.'),
			),
		);
	}

	public function getConfigurationProblem($settings) {
		return is_file(ConfigboxGeolocationDatabase::getPath()) ? '' : KText::_('GEOLOCATION_DB_MISSING', 'There is no database file yet. Upload one or download it from MaxMind.');
	}

	public function locate($ipAddress, $settings) {

		$path = ConfigboxGeolocationDatabase::getPath();

		if (!is_file($path)) {
			throw new ConfigboxGeolocationException($this->getConfigurationProblem($settings));
		}

		try {
			$reader = new MaxMind\Db\Reader($path);
			$record = $reader->get($ipAddress);
			$reader->close();
		}
		catch (Throwable $e) {
			// An IPv6 visitor and a database that only has IPv4 addresses
			if ($e instanceof InvalidArgumentException) {
				return null;
			}
			throw new ConfigboxGeolocationException(sprintf(KText::_('GEOLOCATION_DB_UNREADABLE', 'The database file cannot be read: %s'), $e->getMessage()));
		}

		return is_array($record) ? ConfigboxLocation::fromMaxMind($record) : null;
	}

}
