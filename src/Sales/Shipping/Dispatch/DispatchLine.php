<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * Something ordered that has to be sent: a line of an order without the delivery itself.
 */
class DispatchLine
{
    /**
     * @param string       $code       The configuration code, '' for none
     * @param int          $pieces     What has to go out: the ordered pieces without refunded ones
     * @param float        $value      What one piece cost, net, in the order's currency
     * @param float        $weight     What one piece weighs, in the store's unit
     * @param list<string> $selections What was chosen, in the reader's language
     * @param array<string, mixed> $row The line as it is stored
     */
    public function __construct(
        public readonly int $id,
        public readonly int $productId,
        public readonly string $title,
        public readonly string $sku,
        public readonly string $code,
        public readonly int $pieces,
        public readonly float $value,
        public readonly float $weight,
        public readonly array $selections,
        public readonly array $row
    ) {
    }

    /** What stands under the title on a list: the SKU, else the configuration code */
    public function getReference(): string
    {
        return ($this->code !== '') ? $this->code : $this->sku;
    }

    /** Equal for lines that are the same thing in every respect: a pick list adds those up */
    public function getItemKey(): string
    {
        return \implode('|', [$this->productId, $this->title, $this->sku, $this->code, ...$this->selections]);
    }
}
