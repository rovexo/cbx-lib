<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

use ConfigboxProviderSettings;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The store's accounts with carriers (table cbx_carrier_accounts, Models\CarrierAccountsModel).
 */
class CarrierAccounts
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @return list<CarrierAccount> The active ones in the store's order
     */
    public function getActive(): array
    {
        return \array_map(
            fn (Row $row): CarrierAccount => $this->toAccount($row),
            Row::listOf($this->database->getRows('SELECT * FROM `#__cbx_carrier_accounts` WHERE `is_active` = 1 ORDER BY `ordering`, `id`'))
        );
    }

    public function countAll(): int
    {
        return (int) $this->database->getValue('SELECT COUNT(*) FROM `#__cbx_carrier_accounts`');
    }

    public function find(int $id): ?CarrierAccount
    {
        $row = Row::of($this->database->getRow('SELECT * FROM `#__cbx_carrier_accounts` WHERE `id` = :id', ['id' => $id]));

        return ($row !== null) ? $this->toAccount($row) : null;
    }

    protected function toAccount(Row $row): CarrierAccount
    {
        $services = \preg_split('/[\r\n]+/', $row->string('services'));

        return new CarrierAccount(
            $row->int('id'),
            $row->string('module_key'),
            $row->string('title'),
            $this->readSettings($row->string('settings')),
            $row->int('is_test') === 1,
            new SellingTerms(
                \array_values(\array_filter(\array_map('\trim', ($services !== false) ? $services : []), static fn (string $code): bool => $code !== '')),
                $row->float('markup_percent'),
                $row->float('markup_fixed'),
                $row->int('taxclass_id'),
                $row->int('ordering')
            ),
            $row->int('is_active') === 1
        );
    }

    /**
     * @return array<string, string> Secrets readable
     */
    protected function readSettings(string $blob): array
    {
        $readable = ConfigboxProviderSettings::readBlob($blob);
        $settings = [];
        foreach (\array_keys(ConfigboxProviderSettings::parseBlob($blob)) as $name) {
            $value = $readable->get((string) $name, '');
            $settings[(string) $name] = \is_scalar($value) ? (string) $value : '';
        }

        return $settings;
    }
}
