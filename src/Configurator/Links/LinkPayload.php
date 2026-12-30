<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

/**
 * What a link to a configuration holds: the product and what the customer selected.
 *
 * A selection is what the question's type says a link carries (ConfigboxQuestion::getLinkSelection()). Null means
 * the customer left a question empty that starts with an answer. Questions without a selection are not in it.
 */
class LinkPayload
{
    /**
     * @param array<int, string|null> $selections Question id => selection
     */
    public function __construct(
        public readonly int $productId,
        public readonly array $selections
    ) {
    }

    /**
     * @return array{p: int, s: array<int, string|null>} What the code from before the namespaces works with
     */
    public function toRecord(): array
    {
        return ['p' => $this->productId, 's' => $this->selections];
    }
}
