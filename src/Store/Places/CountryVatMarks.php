<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Places;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The two marks a country's record carries for VAT: "VAT free" and "in the EU's VAT area". Each list of
 * country ids is a cache entry (`countryIdsVatFree`, `countryIdsEuVatArea`).
 *
 * These are the marks as the store set them, published or not; what tax a customer pays is decided by
 * Pricing\Tax\TaxTreatments, which reads them.
 */
class CountryVatMarks implements Forgettable
{
    /** @var array<array-key, string|int|float>|null */
    protected ?array $vatFree = null;

    /** @var array<array-key, string|int|float>|null */
    protected ?array $euVatArea = null;

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return array<array-key, string|int|float> The ids of the countries marked VAT free, as the database gives
     *                                           them (texts)
     */
    #[LegacyName('ConfigboxCacheHelper::getCountryIdsVatFree')]
    public function getIdsVatFree(): array
    {
        if ($this->vatFree === null) {
            $this->vatFree = $this->entries->remember('countryIdsVatFree', static function (): array {
                $db = KenedoPlatform::getDb();
                $db->setQuery("SELECT `id` FROM `#__cbx_countries` WHERE `vat_free` = '1'");

                return $db->loadResultList();
            });
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('countryIdsVatFree');
        }

        return $this->vatFree ?? [];
    }

    /**
     * @return array<array-key, string|int|float> The ids of the countries in the EU's VAT area, as the database
     *                                           gives them (texts)
     */
    #[LegacyName('ConfigboxCacheHelper::getCountryIdsEuVatArea')]
    public function getIdsInEuVatArea(): array
    {
        if ($this->euVatArea === null) {
            $this->euVatArea = $this->entries->remember('countryIdsEuVatArea', static function (): array {
                $db = KenedoPlatform::getDb();
                $db->setQuery("SELECT `id` FROM `#__cbx_countries` WHERE `in_eu_vat_area` = '1'");

                return $db->loadResultList();
            });
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('countryIdsEuVatArea');
        }

        return $this->euVatArea ?? [];
    }

    /**
     * Drops both lists. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->vatFree = null;
        $this->euVatArea = null;
    }
}
