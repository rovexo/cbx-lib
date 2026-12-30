<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The idempotency key of a request to a payment service provider: the same whenever this payment sends this
 * request, never the same in another store. The payment's id alone would not do - two stores on one provider
 * account, or a copy of a store, reach the same id, and the provider takes the second payment for a repetition of
 * the first.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\PaymentRequestKeys`.
 */
class PaymentRequestKeys
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int    $paymentId `#__cbx_payment` id
     * @param string $request   What is asked for: pay, capture, refund, ...
     * @return string At most 45 characters for a request name of up to 12
     */
    #[LegacyName('Commerce2PaymentService::getRequestKey')]
    public function get(int $paymentId, string $request = 'pay'): string
    {
        $random = (string) $this->database->getValue('SELECT `request_key` FROM `#__cbx_payment` WHERE `id` = :id', ['id' => $paymentId]);

        // Without one: a payment from before 3.8.374, which keeps the key it was sent with
        return 'cbx-' . $request . '-' . $paymentId . (($random !== '') ? '-' . $random : '');
    }
}
