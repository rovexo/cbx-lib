<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KenedoObject;
use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use WeakMap;

/**
 * The store's currencies.
 *
 * The enabled ones are what the storefront works with. Documents keep a currency the store has
 * switched off since: `find()` knows those too.
 */
class CurrencyRepository
{
    /** @var list<Currency>|null Every currency, enabled or not */
    protected ?array $all = null;

    protected ?Currency $base = null;

    /** @var WeakMap<object, Currency> One Currency per record, for as long as the record lives */
    protected WeakMap $byRecord;

    public function __construct(protected CurrencyRecords $records, protected Database $database)
    {
        $this->byRecord = new WeakMap();
    }

    /**
     * The Currency of a record. The same record gives the same Currency; a record read anew
     * (after the cache was emptied) gives a new one.
     */
    public function fromRecord(object $record): Currency
    {
        return $this->byRecord[$record] ?? ($this->byRecord[$record] = Currency::fromRecord($record));
    }

    /**
     * @return array<int, Currency> The enabled currencies by id
     */
    #[LegacyName('ConfigboxCurrencyHelper::getCurrencies')]
    public function getEnabled(): array
    {
        $currencies = [];

        foreach ($this->records->getEnabled() as $id => $record) {
            $currencies[(int) $id] = $this->fromRecord($record);
        }

        return $currencies;
    }

    #[LegacyName('ConfigboxCurrencyHelper::getCurrencyById')]
    public function getById(int $id): ?Currency
    {
        return $this->getEnabled()[$id] ?? null;
    }

    /**
     * @param string $code ISO 4217 code, as set up in the currencies
     */
    #[LegacyName('ConfigboxCurrencyHelper::getCurrencyByIsoCode')]
    public function getByCode(string $code): ?Currency
    {
        foreach ($this->getEnabled() as $currency) {
            if ($currency->code === $code) {
                return $currency;
            }
        }

        return null;
    }

    /**
     * A currency of the store whether it is enabled or not.
     *
     * @param int|string $idOrCode The currency's id or ISO code
     */
    #[LegacyName('ConfigboxCurrencyHelper::getAnyCurrency')]
    public function find(int|string $idOrCode): ?Currency
    {
        if ($this->all === null) {
            $rows = $this->database->getRows(
                'SELECT `id`, `code`, `symbol`, `multiplicator`, `base`, `default`, `published`, `ordering`'
                . ' FROM `#__cbx_currencies` ORDER BY `ordering`, `id`'
            );
            $this->all = [];
            foreach ($rows as $row) {
                // A currency keeps its record: the kind the database class from before the interfaces gave, all text
                $this->all[] = Currency::fromRecord(new KenedoObject($row));
            }
        }

        $byId = is_int($idOrCode) || ctype_digit($idOrCode);

        foreach ($this->all as $currency) {
            if ($byId ? ($currency->id === (int) $idOrCode) : ($currency->code === $idOrCode)) {
                return $currency;
            }
        }

        return null;
    }

    /**
     * @return Currency|null The currency prices are stored in
     */
    #[LegacyName('ConfigboxCurrencyHelper::getBaseCurrency')]
    public function getBase(): ?Currency
    {
        return $this->base ?? ($this->base = $this->determineBase());
    }

    #[LegacyName('ConfigboxCurrencyHelper::determineBaseCurrency')]
    public function determineBase(): ?Currency
    {
        foreach ($this->getEnabled() as $currency) {
            if ($currency->isBase) {
                return $currency;
            }
        }

        KLog::log('Could not find a base currency. Really bad, choose one in settings -> currencies.', 'error');

        return null;
    }

    /**
     * @return Currency|null The currency the storefront shows when nobody chose or prefers one
     */
    #[LegacyName('ConfigboxCurrencyHelper::getDefaultCurrency')]
    public function getDefault(): ?Currency
    {
        foreach ($this->getEnabled() as $currency) {
            if ($currency->isDefault) {
                return $currency;
            }
        }

        return null;
    }
}
