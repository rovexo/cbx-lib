<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * A cookie the browser is to keep, or to forget (an expiry in the past).
 */
class Cookie
{
    /**
     * @param string $value As it is: whoever sends the cookie encodes it, and it is read decoded
     * @param int $expires Unix time; 0 until the browser is closed
     * @param string $domain '' for the host of the request alone
     * @param string $sameSite Lax, Strict or None (None needs $secure)
     */
    public function __construct(
        public readonly string $name,
        public readonly string $value,
        public readonly int $expires = 0,
        public readonly string $path = '/',
        public readonly string $domain = '',
        public readonly bool $secure = false,
        public readonly bool $httpOnly = true,
        public readonly string $sameSite = 'Lax',
    ) {
    }
}
