<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The currencies a new document, a changed quote or a preference may name: the enabled ones.
 *
 * A currency the store has disabled since stays on the documents and preferences that have it
 * (CurrencyRepository::find() knows it); it cannot be chosen anew.
 */
class EnabledCurrencies
{
    public function __construct(protected CurrencyRepository $currencies)
    {
    }

    /**
     * @param int|string $idOrCode The currency's id or its ISO code, as the store writes it
     * @return Currency|null Null for a currency the store does not have or has disabled
     */
    #[LegacyName('ConfigboxDocumentCurrency::getEnabled')]
    public function find(int|string $idOrCode): ?Currency
    {
        $currency = $this->currencies->find($idOrCode);

        return ($currency !== null && $currency->isEnabled) ? $currency : null;
    }

    /**
     * An enabled currency that somebody asked for. The ISO code is taken in any case and with spaces around it.
     *
     * @param int|string $idOrCode The currency's id or its ISO code
     * @throws KenedoValidationException When it is not an enabled one (a 422 over the API)
     */
    #[LegacyName('ConfigboxDocumentCurrency::requireEnabled')]
    public function need(int|string $idOrCode): Currency
    {
        $currency = $this->find(is_string($idOrCode) ? strtoupper(trim($idOrCode)) : $idOrCode);

        if ($currency === null) {
            throw new KenedoValidationException(
                sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), (string) $idOrCode)
            );
        }

        return $currency;
    }
}
