<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The store's tax classes as the table has them (Settings > Tax classes): what the forms that list a rate per tax
 * class loop over. Which taxes a class charges at a place is TaxRateResolver's.
 *
 * Read once per request; forget() drops it.
 */
class TaxClasses
{
    /** @var array<array-key, array<array-key, mixed>>|null The rows; null until asked */
    protected ?array $classes = null;

    public function __construct(protected Database $database)
    {
    }

    /**
     * All data of the tax classes table.
     *
     * @return array<array-key, array<array-key, mixed>> The rows as the database gives them: every value text or
     *         NULL
     */
    #[LegacyName('ConfigboxPrices::getTaxClasses')]
    public function getAll(): array
    {
        if ($this->classes === null) {
            $this->classes = $this->database->getRows('SELECT * FROM `#__cbx_tax_classes`');
        }

        return $this->classes;
    }

    /**
     * Forgets the rows - after a tax class was added, changed or removed within one request.
     */
    public function forget(): void
    {
        $this->classes = null;
    }

    /**
     * The default rate of each tax class, as a store's observers of onConfigboxGetTaxRate(&$taxRate, $taxRateId,
     * $userId = NULL) leave it. Nothing in the component asks this: no price is taxed by it (see the event's entry
     * in docs/customization/com_configbox_events_and_observers.md). It is here because it was in the class from
     * before the namespaces, where nothing asked it either, and it is the one place that fires the event.
     *
     * @return array<array-key, float> Tax class id => percent
     */
    protected function getDefaultRates(): array
    {
        $rates = [];

        foreach ($this->database->getRows('SELECT `id`, `default_tax_rate` as `taxRate` FROM `#__cbx_tax_classes`') as $class) {
            $rate = $class['taxRate'] ?? null;
            $id = $class['id'] ?? null;
            KenedoObserver::triggerEvent('onConfigboxGetTaxRate', [&$rate, $id, null]);

            if (\is_int($id) || \is_string($id)) {
                $rates[$id] = \is_scalar($rate) ? (float) $rate : 0.0;
            }
        }

        return $rates;
    }
}
