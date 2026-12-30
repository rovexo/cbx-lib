<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use ConfigboxGeolocation;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\ClientAddress;

/**
 * Where an internet address is: the place the store presets a new visitor's country, state and city with (Settings >
 * IP Geolocation tracking). The store's geolocation provider says it (ConfigboxGeolocation); a store's own function
 * overrideGetLocationByIp() may answer in its place.
 *
 * A location is an object with countryCode, stateFips, city, zipcode, coords (lat, lon), metrocode and areacode
 * (ConfigboxLocation).
 */
class IpLocations
{
    /** What a location has to have; a store's function that leaves one out is not believed */
    protected const FIELDS = ['countryCode', 'stateFips', 'city', 'zipcode', 'coords', 'metrocode', 'areacode'];

    /** @var array<string, mixed> What a store's own function said about an address, for this request */
    protected array $ownAnswers = [];

    public function __construct(protected ClientAddress $clientAddress)
    {
    }

    /**
     * Has a store's own function asked again at the next lookup. For a process that serves more than one request.
     */
    public function forget(): void
    {
        $this->ownAnswers = [];
    }

    /**
     * The location of an address.
     *
     * A store's own function is asked once per address in a request (the provider remembers its answers itself).
     *
     * @param string|null $ipAddress Null for the visitor of this request
     * @return object|null Null when nobody knows where the address is, or geolocation is off
     */
    #[LegacyName('ConfigboxLocationHelper::getLocationByIp')]
    public function get(?string $ipAddress = null): ?object
    {
        $ipAddress ??= $this->clientAddress->get();

        $function = $this->getOverrideFunction();

        if (!\is_callable($function)) {
            return ConfigboxGeolocation::locate((string) $ipAddress);
        }

        $key = (string) $ipAddress;

        if (!\array_key_exists($key, $this->ownAnswers)) {
            $this->ownAnswers[$key] = $function($ipAddress);
        }

        $location = $this->ownAnswers[$key];

        // The function leaves it to the store's provider
        if ($location === null) {
            return ConfigboxGeolocation::locate((string) $ipAddress);
        }

        if ($location === false || !$this->isComplete($location) || !\is_object($location)) {
            return null;
        }

        return $location;
    }

    /**
     * @return object|null The coordinates (lat, lon); null without a location
     */
    #[LegacyName('ConfigboxLocationHelper::getCoordsByIp')]
    public function getCoordinates(?string $ipAddress = null): ?object
    {
        $coordinates = $this->read($ipAddress, 'coords');

        return \is_object($coordinates) ? $coordinates : null;
    }

    /**
     * @return string|null ISO 3166-1 alpha-2; null without a location or where it names no country
     */
    #[LegacyName('ConfigboxLocationHelper::getCountryCodeByIp')]
    public function getCountryCode(?string $ipAddress = null): ?string
    {
        return $this->getText($ipAddress, 'countryCode');
    }

    /**
     * @return string|null Null without a location or where it names no city
     */
    #[LegacyName('ConfigboxLocationHelper::getCityByIp')]
    public function getCity(?string $ipAddress = null): ?string
    {
        return $this->getText($ipAddress, 'city');
    }

    /**
     * @return string|null Null without a location or where it names no postal code
     */
    #[LegacyName('ConfigboxLocationHelper::getZipCodeByIp')]
    public function getZipCode(?string $ipAddress = null): ?string
    {
        return $this->getText($ipAddress, 'zipcode');
    }

    protected function getText(?string $ipAddress, string $field): ?string
    {
        $value = $this->read($ipAddress, $field);

        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return mixed What the location of an address holds under a name; null without a location
     */
    protected function read(?string $ipAddress, string $field): mixed
    {
        $location = $this->get($ipAddress);

        return ($location !== null) ? ($location->{$field} ?? null) : null;
    }

    /**
     * @return string The function a store may define to say where an address is: null from it leaves the address to
     *                the store's provider, false says nobody knows
     */
    protected function getOverrideFunction(): string
    {
        return 'overrideGetLocationByIp';
    }

    /**
     * Whether what a store's function gave is a location: every field set, and the coordinates with lat and lon.
     * What is missing is logged for the store's developer.
     */
    protected function isComplete(mixed $location): bool
    {
        $missing = [];

        foreach (self::FIELDS as $field) {
            if (!\is_object($location) || !isset($location->{$field})) {
                $missing[] = $field;
            }
        }

        $coordinates = \is_object($location) ? ($location->coords ?? null) : null;

        if (!\is_object($coordinates) || !isset($coordinates->lat)) {
            $missing[] = 'coords->lat';
        }

        if (!\is_object($coordinates) || !isset($coordinates->lon)) {
            $missing[] = 'coords->lon';
        }

        if ($missing !== []) {
            KLog::log('Location object is missing the properties ' . \implode(',', $missing) . '. Check your override function overrideGetLocationByIp().', 'warning');

            return false;
        }

        return true;
    }
}
