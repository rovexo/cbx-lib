<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

/**
 * A short link as the customer gets it.
 */
class ShortLink
{
    /**
     * @param string $code The link's code, without the format character
     * @param string $url The link's complete address
     * @param string $expiresAt Until when it works: Y-m-d H:i:s in UTC
     */
    public function __construct(
        public readonly string $code,
        public readonly string $url,
        public readonly string $expiresAt
    ) {
    }

    /**
     * @return array{code: string, url: string, expiresAt: string} What the code from before the namespaces works with
     */
    public function toRecord(): array
    {
        return ['code' => $this->code, 'url' => $this->url, 'expiresAt' => $this->expiresAt];
    }
}
