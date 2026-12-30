<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The sentence of an order's payment method on how it is paid (a provider's getPaymentNote(), "You will receive
 * an invoice..."), as the customer's order page and the back office's show it. Read when it is shown, so a
 * changed text holds for orders that exist.
 *
 * A store words it per method and order with the event onCbxPaymentNote(&$note, $providerKey, $order), or says
 * nothing (''). It replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentNotes`.
 */
class PaymentNotes
{
    public function __construct(
        protected PaymentProviders $providers,
        protected PaymentRecords $records,
        protected ProviderSettings $settings
    ) {
    }

    /**
     * @param object $order A row of `#__cbx_order`
     * @return string '' where the method has none or is gone
     */
    #[LegacyName('Commerce2PaymentService::getPaymentNote')]
    public function getNote(object $order): string
    {
        $key = $order->payment_provider_key ?? null;
        $providerKey = \is_scalar($key) ? (string) $key : '';
        $provider = ($providerKey !== '') ? $this->providers->get($providerKey) : null;
        $note = '';

        // A store's own provider need not have the base class
        if ($provider !== null && \method_exists($provider, 'getPaymentNote')) {
            $row = $this->records->getProviderRowOfKey($providerKey);
            $note = (string) $provider->getPaymentNote(($row !== null) ? $this->settings->of($row) : $this->settings->none());
        }

        $worded = $this->askTheStore($note, $providerKey, $order);

        return \is_scalar($worded) ? (string) $worded : '';
    }

    /**
     * Fires onCbxPaymentNote(&$note, $providerKey, $order).
     *
     * @return mixed The note as the store's observers left it
     */
    protected function askTheStore(string $note, string $providerKey, object $order): mixed
    {
        KenedoObserver::triggerEvent('onCbxPaymentNote', [&$note, $providerKey, $order]);

        return $note;
    }
}
