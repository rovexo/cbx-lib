<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Which shipping zones a country is in, which countries and shipping methods a zone has, and which zone a
 * shipping method is for.
 *
 * Only published countries and published shipping methods count. Zones have no published switch.
 *
 * What was read is kept for the request; AssignmentMemory::forget() drops it.
 */
class ShippingZoneAssignments
{
    /** @var array<int, array<int, int>> Country id => the zones it is in, id => id */
    protected array $zoneIdsByCountry = [];

    /** @var array<int, array<int, int>> Zone id => its published countries, id => id */
    protected array $countryIdsByZone = [];

    /** @var array<int, array<int, int>> Zone id => its published shipping methods, id => id, cheapest first */
    protected array $methodIdsByZone = [];

    /** @var array<int, int|null> Shipping method id => its zone; null for one that is not published, not there or without a zone */
    protected array $zoneIdsByMethod = [];

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return array<int, int> The shipping zones a country is in, id => id; empty for a country that is not
     *                         published and for one in no zone
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getZoneIdsForCountryId')]
    public function getZoneIdsOfCountry(int $countryId): array
    {
        return $this->zoneIdsByCountry[$countryId] ?? ($this->zoneIdsByCountry[$countryId] = $this->toIds($this->database->getColumn(
            'SELECT x.`zone_id`'
            . ' FROM `#__cbx_xref_country_zone` AS x'
            . ' INNER JOIN `#__cbx_countries` AS c ON c.`id` = x.`country_id`'
            . ' INNER JOIN `#__cbx_zones` AS z ON z.`id` = x.`zone_id`'
            . " WHERE x.`country_id` = :countryId AND c.`published` = '1'",
            ['countryId' => $countryId]
        )));
    }

    /**
     * @return array<int, int> The published countries of a zone, id => id
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getZoneCountryIds')]
    public function getCountryIds(int $zoneId): array
    {
        return $this->countryIdsByZone[$zoneId] ?? ($this->countryIdsByZone[$zoneId] = $this->toIds($this->database->getColumn(
            'SELECT x.`country_id`'
            . ' FROM `#__cbx_xref_country_zone` AS x'
            . ' INNER JOIN `#__cbx_countries` AS c ON c.`id` = x.`country_id`'
            . ' INNER JOIN `#__cbx_zones` AS z ON z.`id` = x.`zone_id`'
            . " WHERE x.`zone_id` = :zoneId AND c.`published` = '1'",
            ['zoneId' => $zoneId]
        )));
    }

    /**
     * @return array<int, int> The published shipping methods of a zone, id => id, cheapest first: callers offer
     *                         the first one as the default
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getZoneShippingMethodIds')]
    public function getShippingMethodIds(int $zoneId): array
    {
        return $this->methodIdsByZone[$zoneId] ?? ($this->methodIdsByZone[$zoneId] = $this->toIds($this->database->getColumn(
            "SELECT `id` FROM `#__cbx_shipping_methods` WHERE `published` = '1' AND `zone_id` = :zoneId ORDER BY `price` ASC",
            ['zoneId' => $zoneId]
        )));
    }

    /**
     * @return int|null The zone a shipping method is for; null for a method that is not published, is not there
     *                  or has no zone. One id: a shipping method has one zone
     */
    #[LegacyName('ConfigboxAssignmentsHelper::getZoneIdForShippingMethod')]
    public function getZoneIdOfShippingMethod(int $shippingMethodId): ?int
    {
        return $this->zoneIdsByMethod[$shippingMethodId] ?? $this->findZoneIdOfShippingMethod($shippingMethodId);
    }

    /**
     * Drops what was read. AssignmentMemory::forget() calls this together with the other assignment services.
     */
    public function forget(): void
    {
        $this->zoneIdsByCountry = [];
        $this->countryIdsByZone = [];
        $this->methodIdsByZone = [];
        $this->zoneIdsByMethod = [];
    }

    /**
     * @return list<string> The tables these answers are read from. A change of one of them makes
     *                      AssignmentMemory::forgetForTable() drop what all assignment services remember
     */
    public function getSourceTables(): array
    {
        return ['#__cbx_xref_country_zone', '#__cbx_shipping_methods', '#__cbx_zones', '#__cbx_countries'];
    }

    protected function findZoneIdOfShippingMethod(int $shippingMethodId): ?int
    {
        // Asked before and the answer was "none"
        if (\array_key_exists($shippingMethodId, $this->zoneIdsByMethod)) {
            return null;
        }

        $zoneId = $this->database->getValue(
            "SELECT `zone_id` FROM `#__cbx_shipping_methods` WHERE `id` = :shippingMethodId AND `published` = '1'",
            ['shippingMethodId' => $shippingMethodId]
        );

        return $this->zoneIdsByMethod[$shippingMethodId] = ($zoneId === null || $zoneId === '') ? null : (int) $zoneId;
    }

    /**
     * @param list<string|null> $column Ids as the database gives them
     * @return array<int, int> id => id, in the column's order
     */
    protected function toIds(array $column): array
    {
        $ids = [];

        foreach ($column as $id) {
            $ids[(int) $id] = (int) $id;
        }

        return $ids;
    }
}
