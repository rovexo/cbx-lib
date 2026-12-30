<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use KStorage;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The settings of a provider row as a provider reads them: `->get($key)` over the row's stored JSON, the secrets
 * decrypted. Made for the provider and for nobody else - never print, log or store what it holds.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\ProviderSettings`.
 */
class ProviderSettings
{
    public function __construct(protected PaymentProviders $providers)
    {
    }

    /**
     * @param object $providerRow A row of `#__cbx_payment_provider` (its `settings` are read)
     * @return KStorage A new one at every call; empty for a row without settings and for settings that are no
     *                  JSON object
     */
    #[LegacyName('Commerce2PaymentService::settingsOf')]
    public function of(object $providerRow): KStorage
    {
        $data = [];
        $stored = $providerRow->settings ?? null;

        if (\is_scalar($stored) && !empty($stored)) {
            $decoded = \json_decode((string) $stored, true);

            if (\is_array($decoded)) {
                $data = $this->providers->decryptSettings($decoded);
            }
        }

        return new KStorage($data);
    }

    /**
     * @return KStorage The settings of no row: empty
     */
    public function none(): KStorage
    {
        return new KStorage([]);
    }
}
