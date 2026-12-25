<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The settings of the geolocation services - the one writer of `geolocation_settings`, built from the `providersetting`
 * rows with `settingsRegistry => 'geolocation'` like a part source's blob is.
 *
 * Unlike there, the blob holds every service's settings, each under its own name (ConfigboxGeolocation::getOwnBlob()):
 * trying another service and coming back loses no key.
 *
 * @see ConfigboxGeolocationProvider
 */
class KenedoPropertyGeolocationsettings extends KenedoPropertyPartsourcesettings {

	protected function getRegistryName() {
		return 'geolocation';
	}

	/**
	 * What the parent compares with is the chosen service's part.
	 */
	protected function getStoredBlob($data) {
		return ConfigboxGeolocation::getOwnBlob((string) ($data->geolocation_type ?? ''), parent::getStoredBlob($data));
	}

	function getDataFromRequest(&$data) {

		parent::getDataFromRequest($data);

		$own = (string) $data->{$this->propertyName};
		$stored = parent::getStoredBlob($data);

		$data->{$this->propertyName} = ($own === '') ? $stored : ConfigboxGeolocation::replaceOwnBlob((string) $data->geolocation_type, $own, $stored);
	}

}
