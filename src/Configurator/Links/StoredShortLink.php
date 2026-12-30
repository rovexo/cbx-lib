<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use KenedoObject;

/**
 * A short link as the store keeps it: where it leads, and what it opens while its time is not up.
 */
class StoredShortLink
{
    /**
     * @param string|null $selections What the link opens (the payload as JSON); null once its time is up - the
     *                                link then still leads to its product
     * @param string $expiresAt Until when it works: Y-m-d H:i:s in UTC
     */
    public function __construct(
        public readonly int $productId,
        public readonly ?string $selections,
        public readonly string $expiresAt
    ) {
    }

    public function isExpired(): bool
    {
        return $this->selections === null;
    }

    /**
     * @return KenedoObject {product_id, selections, expires_at}: the row as the code from before the namespaces
     *                      got it from the database
     */
    public function toRecord(): KenedoObject
    {
        return new KenedoObject(['product_id' => $this->productId, 'selections' => $this->selections, 'expires_at' => $this->expiresAt]);
    }
}
