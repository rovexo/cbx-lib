<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2PaymentProvider;
use Commerce2PaymentProviderRegistry;
use Commerce2ProviderSecrets;

/**
 * The payment providers of the Commerce checkout, as the payment services ask for them: the provider of a key, and
 * a provider row's stored settings with the secrets readable.
 *
 * The providers are an open kind and are not part of the namespaced code: a folder `payment_providers/<key>/` with
 * a `provider.php` that declares `Commerce2Provider<Key>`, in the component or - winning over it - in the store's
 * customization folder. Commerce2PaymentProviderRegistry finds, loads and keeps them; this class asks it and
 * changes nothing about that.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentProviders`.
 */
class PaymentProviders
{
    /**
     * @param string $key The provider's key, as a provider row or an order has it
     * @return Commerce2PaymentProvider|null Null for a key that is no provider's (a payment method of the host, a
     *                                       provider that was removed, a broken folder)
     */
    public function get(string $key): ?Commerce2PaymentProvider
    {
        $provider = Commerce2PaymentProviderRegistry::getProvider($key);

        return ($provider instanceof Commerce2PaymentProvider) ? $provider : null;
    }

    /**
     * @param array<array-key, mixed> $values A provider row's settings as they are stored
     * @return array<array-key, mixed> The same with every encrypted value decrypted - for the provider only
     */
    public function decryptSettings(array $values): array
    {
        return Commerce2ProviderSecrets::decryptAll($values);
    }
}
