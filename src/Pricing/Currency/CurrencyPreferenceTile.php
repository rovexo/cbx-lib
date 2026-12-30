<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

/**
 * The preferred currency as the overview of the customer and the partner area shows it
 * (AccountCurrencyPreference::tileFor()).
 */
class CurrencyPreferenceTile
{
    /**
     * @param string $code ISO code of the currency in effect
     * @param string $name "EUR - Euro (€)"
     * @param bool $isDefault Nobody chose one: the store's default applies
     * @param bool $forCompany The preference is the company's, not the account's own
     */
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly bool $isDefault,
        public readonly bool $canEdit,
        public readonly bool $forCompany
    ) {
    }

    /**
     * @return array{code: string, name: string, isDefault: bool, canEdit: bool, forCompany: bool} As the templates get it
     */
    public function toRecord(): array
    {
        return [
            'code' => $this->code, 'name' => $this->name, 'isDefault' => $this->isDefault,
            'canEdit' => $this->canEdit, 'forCompany' => $this->forCompany,
        ];
    }
}
