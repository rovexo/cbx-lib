<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

/**
 * What giving documents the id of their currency came to (DocumentCurrencyColumns::backfill()).
 */
class DocumentCurrencyBackfill
{
    /**
     * @param int $mapped Rows that were given an id
     * @param array<string, array<string, int>> $unmapped Table => ISO code => rows whose code is no currency of the store
     */
    public function __construct(public readonly int $mapped, public readonly array $unmapped)
    {
    }

    /**
     * @return array{mapped: int, unmapped: array<string, array<string, int>>} As the code from before the namespaces gets it
     */
    public function toRecord(): array
    {
        return ['mapped' => $this->mapped, 'unmapped' => $this->unmapped];
    }
}
