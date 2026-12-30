<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store;

use KenedoModel;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * The store's own record (Store information): its address, the company's country, VAT ID, e-mail addresses and
 * legal texts, in the language of the request.
 *
 * Remembered for the web request: the price path asks for it twice per tax rate it looks up (TaxTreatments), which
 * on a configurator page was about 50 identical queries, close to half of all the queries a page switch issued.
 * Each caller gets a copy of its own, so one changing a value cannot change it for the next. Not remembered on the
 * console (Runtime::isConsole()) - a long-running process would keep a record an administrator changed meanwhile
 * (remembers()).
 *
 * After writing the store's record: forget().
 */
class StoreRecords
{
    /** @var array<string, object|null> The records this request has read, by store id and language */
    protected array $records = [];

    public function __construct(protected Runtime $runtime)
    {
    }

    /**
     * @param int|null $storeId Null for the store of the request (getStoreId())
     * @return object|null The record as ConfigboxModelShopData gives it (a ConfigboxShopData), null for a store that
     *                     has none
     */
    #[LegacyName('ConfigboxStoreHelper::getStoreRecord')]
    public function get(?int $storeId = null): ?object
    {
        $storeId ??= $this->getStoreId();

        if (!$this->remembers()) {
            return $this->read($storeId);
        }

        $key = $storeId . '|' . KText::getLanguageTag();

        if (!\array_key_exists($key, $this->records)) {
            $this->records[$key] = $this->read($storeId);
        }

        $record = $this->records[$key];

        return ($record !== null) ? clone $record : null;
    }

    /**
     * Makes the next get() read the store's record again. Call it after writing it.
     */
    #[LegacyName('ConfigboxStoreHelper::forgetStoreRecords')]
    public function forget(): void
    {
        $this->records = [];
        KenedoModel::getModel('ConfigboxModelShopData')->forgetRecords();
    }

    /**
     * The store of the request: 1, unless the customization folder has a function getStoreId() that says another
     * (system_overrides).
     */
    #[LegacyName('ConfigboxStoreHelper::getStoreId')]
    public function getStoreId(): int
    {
        $function = $this->getStoreIdFunction();

        if (!\function_exists($function)) {
            return 1;
        }

        $storeId = $function();

        return \is_numeric($storeId) ? (int) $storeId : 0;
    }

    /**
     * @return string The name of the plain function a customization folder says the store's id with
     */
    protected function getStoreIdFunction(): string
    {
        return 'getStoreId';
    }

    /**
     * Whether a record that was read is kept for the rest of the request: in a web request, not in a process of the
     * command line, which may run for long.
     */
    protected function remembers(): bool
    {
        return !$this->runtime->isConsole();
    }

    protected function read(int $storeId): ?object
    {
        $record = KenedoModel::getModel('ConfigboxModelShopData')->getRecord($storeId);

        return \is_object($record) ? $record : null;
    }
}
