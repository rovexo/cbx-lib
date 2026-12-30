<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * An encrypted connection to the database, as managed databases ask for it.
 *
 * With nothing given the connection is encrypted and the server's certificate has to be one the web server trusts.
 */
class DatabaseTls
{
    public function __construct(
        /** The file with the certificates of who signed the server's (ca.pem). null: the ones PHP and the system trust */
        public readonly ?string $caFile = null,
        /** false: encrypted, but whoever answers is taken for the server. Only where the network is the host's own */
        public readonly bool $verify = true,
        /** The client's own certificate and key, where the server asks for one */
        public readonly ?string $certificateFile = null,
        public readonly ?string $keyFile = null,
    ) {
    }
}
