<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Where an IP address is, as far as the service knows. Text fields are null when it does not say.
 */
class ConfigboxLocation {

	/** @var string|null Two letters, upper case */
	public $countryCode;
	/** @var string|null Two-digit FIPS code of a US state or Canadian province; elsewhere the region's own code */
	public $stateFips;
	public $city;
	public $zipcode;
	/** @var object lat, lon */
	public $coords;
	public $metrocode;
	/** @var string|null The region's code without the country (CA, not US-CA) */
	public $areacode;

	/**
	 * @param object|null $record A record of MaxMind's GeoIP2 library (custom code)
	 */
	public function __construct($record = NULL)
	{
		$this->coords = (object) array('lat' => null, 'lon' => null);

		if(!empty($record)){
			$this->countryCode = $record->country->isoCode;
			$this->stateFips = $record->mostSpecificSubdivision->isoCode;
			$this->city = $record->city->name;
			$this->zipcode = $record->postal->code;
			$this->coords->lat = $record->location->latitude;
			$this->coords->lon = $record->location->longitude;
			$this->metrocode = $record->location->metroCode;
			$this->areacode = $record->mostSpecificSubdivision->isoCode;
		}
	}

	/**
	 * From what a service said, in whichever words it has. The state of a US or Canadian address becomes its FIPS code
	 * (the key the states are found by), from the code or, without one, the name.
	 *
	 * @param array $parts countryCode, stateCode (CA or US-CA), stateName, city, zipcode, lat, lon, metrocode
	 * @return ConfigboxLocation|null null without a country
	 */
	public static function fromParts(array $parts) {

		$text = function($key) use ($parts) {
			$value = isset($parts[$key]) && is_scalar($parts[$key]) ? trim((string) $parts[$key]) : '';
			// "-" is what IP2Location says for "not known"
			return ($value === '' || $value === '-') ? null : $value;
		};

		$country = strtoupper((string) $text('countryCode'));

		if (!preg_match('/^[A-Z]{2}$/', $country)) {
			return null;
		}

		$location = new self();
		$location->countryCode = $country;
		$location->city = $text('city');
		$location->zipcode = $text('zipcode');
		$location->metrocode = $text('metrocode');

		$state = strtoupper((string) $text('stateCode'));
		$state = (strpos($state, $country.'-') === 0) ? substr($state, 3) : $state;

		$location->areacode = ($state === '') ? null : $state;
		$location->stateFips = $location->areacode;

		if ($country === 'US' || $country === 'CA') {
			$location->stateFips = ConfigboxLocationHelper::getStateFips($country, $state, (string) $text('stateName'));
		}

		if (is_numeric($parts['lat'] ?? null) && is_numeric($parts['lon'] ?? null)) {
			$location->coords->lat = (float) $parts['lat'];
			$location->coords->lon = (float) $parts['lon'];
		}

		return $location;
	}

	/**
	 * From MaxMind's record: what the database file holds and what the web service answers have the same shape.
	 *
	 * @param array $record
	 * @return ConfigboxLocation|null
	 */
	public static function fromMaxMind(array $record) {

		// The smallest one, as the GeoIP2 library does (mostSpecificSubdivision)
		$regions = isset($record['subdivisions']) && is_array($record['subdivisions']) ? $record['subdivisions'] : array();
		$region = $regions ? end($regions) : array();

		return self::fromParts(array(
			'countryCode' => $record['country']['iso_code'] ?? '',
			'stateCode'   => $region['iso_code'] ?? '',
			'stateName'   => $region['names']['en'] ?? '',
			'city'        => $record['city']['names']['en'] ?? '',
			'zipcode'     => $record['postal']['code'] ?? '',
			'lat'         => $record['location']['latitude'] ?? null,
			'lon'         => $record['location']['longitude'] ?? null,
			'metrocode'   => $record['location']['metro_code'] ?? null,
		));
	}

}
