<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Payment;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * In which countries each payment method of the classic checkout is offered, in both directions:
 * `payment_to_country` (method id => country ids) and `country_to_payment` (country id => method ids). Only
 * published methods and published countries. One cache entry (`paymentMethodAssignments`).
 *
 * A store without a single such assignment has no entry: the table is then read by every call.
 */
class PaymentMethodCountries implements Forgettable
{
    /** @var array<string, array<int|string, array<int|string, string>>>|null Null as long as nothing was read or found */
    protected ?array $map = null;

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * Both lists. By reference, as before: a caller that binds them by reference and changes them changes
     * what later callers get.
     *
     * @return array<string, array<int|string, array<int|string, string>>>|null Null for a store without any
     */
    #[LegacyName('ConfigboxCacheHelper::getPaymentMethodAssignments')]
    public function &getMap(): ?array
    {
        if (!isset($this->map)) {
            $this->map = $this->entries->remember('paymentMethodAssignments', fn (): ?array => $this->build());
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('paymentMethodAssignments');
        }

        return $this->map;
    }

    /**
     * Both lists as the cache keeps them, and writes them there: called outside getMap(), it replaces the
     * entry by one that every save leaves behind. Reads the tables; getMap() is the way to the lists. Also what
     * the cache's check mode builds to compare the entry with.
     *
     * @return array<string, array<int|string, array<int|string, string>>>|null
     */
    #[LegacyName('ConfigboxCacheHelper::writePaymentMethodAssignments')]
    public function build(): ?array
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery("
		SELECT a.`payment_id`, a.`country_id` 
		FROM `#__cbx_xref_country_payment_method` AS a 
		LEFT JOIN `#__cbx_countries` AS c ON a.country_id = c.id
		LEFT JOIN `#__cbx_payment_methods` AS p ON a.payment_id = p.id
		WHERE p.`published` = '1' && c.`published` = '1'");

        $map = null;

        foreach ($db->loadAssocList() as $item) {
            $map['payment_to_country'][$item['payment_id']][$item['country_id']] = $item['country_id'];
            $map['country_to_payment'][$item['country_id']][$item['payment_id']] = $item['payment_id'];
        }

        $this->entries->set('paymentMethodAssignments', $map);

        return $map;
    }

    /**
     * Drops the lists. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->map = null;
    }
}
