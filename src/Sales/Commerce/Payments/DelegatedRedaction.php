<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Commerce2DelegatedCredential;
use Commerce2DelegatedHttp;

/**
 * Tells the HTTPS class of the delegated charges which credential is in use, so that nothing it records holds
 * the credential's secrets.
 *
 * It asks the class from before the namespaces (Commerce2DelegatedHttp). A store replaces this class with
 * `CbxCustom\Sales\Commerce\Payments\DelegatedRedaction`.
 */
class DelegatedRedaction
{
    /**
     * @param Commerce2DelegatedCredential|null $credential The credential of the charge that begins; null when it
     *                                                      is over
     */
    public function set(?Commerce2DelegatedCredential $credential): void
    {
        Commerce2DelegatedHttp::setRedaction($credential);
    }
}
