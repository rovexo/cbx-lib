<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KenedoObject;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostPrices;
use Rovexo\CbxCore\Framework\Texts\RecordTexts;
use stdClass;

/**
 * The records of the currencies the store has switched on (#__cbx_currencies), each with its title in
 * the reader's language. One cache entry (`currencies`), read once per request.
 *
 * Where the currencies are the host's (HostPrices), the list holds the store's base currency alone, as the host
 * gives it, and is never kept in the cache.
 *
 * CurrencyRepository makes Currency objects of these records; the component's code asks there.
 */
class CurrencyRecords implements Forgettable
{
    /** @var array<int|string, object> Currency id => record */
    protected array $currencies = [];

    public function __construct(
        protected CacheEntries $entries,
        protected RecordTexts $texts,
        ProcessMemory $memory,
        protected Database $database,
        protected ?HostPrices $hostPrices = null,
    ) {
        $memory->add($this);
    }

    /**
     * The enabled currencies by id. By reference, as before: a caller that binds the list by reference and
     * changes it changes what later callers get.
     *
     * A store without an enabled currency is asked for again by every call.
     *
     * @return array<int|string, object>
     */
    #[LegacyName('ConfigboxCacheHelper::getCurrencies')]
    public function &getEnabled(): array
    {
        if ($this->hostPrices !== null) {
            if ($this->currencies === []) {
                $this->currencies = [1 => $this->hostPrices->getBaseCurrency()];
            }

            return $this->currencies;
        }

        if ($this->currencies === []) {
            $this->currencies = $this->entries->remember('currencies', fn (): array => $this->readEnabled());

            // The title in the reader's language is not a part of the entry
            foreach ($this->currencies as $currency) {
                // Every row of the database is a stdClass
                if ($currency instanceof stdClass) {
                    $id = $currency->id ?? null;
                    $currency->title = $this->texts->get(6, (\is_int($id) || \is_string($id)) ? (int) $id : 0);
                }
            }
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('currencies');
        }

        return $this->currencies;
    }

    /**
     * The enabled currencies as the table has them, for the cache entry.
     *
     * @return array<int|string, KenedoObject> By id; the records the database class from before the interfaces
     *                                         gave: every value text or NULL
     */
    protected function readEnabled(): array
    {
        $records = [];

        foreach ($this->database->getRows("SELECT * FROM `#__cbx_currencies` WHERE `published` = '1'") as $row) {
            $records[$row['id'] ?? ''] = new KenedoObject($row);
        }

        return $records;
    }

    /**
     * Drops the records read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->currencies = [];
    }
}
