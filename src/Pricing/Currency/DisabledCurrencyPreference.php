<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

/**
 * A preference that names a currency the store has disabled since (CurrencyPreferences::disabled()).
 */
class DisabledCurrencyPreference
{
    /** A company's preference (#__cbx_company) */
    public const COMPANY = 'company';

    /** That of a sales partner's customer (#__cbx_party) */
    public const CUSTOMER = 'customer';

    /** A shop account's own (#__cbx_users) */
    public const ACCOUNT = 'account';

    /**
     * @param string $kind COMPANY, CUSTOMER or ACCOUNT
     * @param int $id The record's id
     * @param string $name Who it is
     * @param string $currencyCode ISO code of the disabled currency
     */
    public function __construct(
        public readonly string $kind,
        public readonly int $id,
        public readonly string $name,
        public readonly string $currencyCode
    ) {
    }

    /**
     * @return array{kind: string, id: int, name: string, currency: string} As the setup checklist gets it
     */
    public function toRecord(): array
    {
        return ['kind' => $this->kind, 'id' => $this->id, 'name' => $this->name, 'currency' => $this->currencyCode];
    }
}
