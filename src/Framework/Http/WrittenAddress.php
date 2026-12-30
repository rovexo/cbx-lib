<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * The readable address of a page of the storefront, as PageAddresses::write() gives it to a host.
 *
 * The host puts its own parts in front: its base, the language's part and the shop's path
 * (/de/shop/<path>?<query>).
 */
class WrittenAddress
{
    /**
     * @param string                $path  The words of the address joined by "/", without a slash at either end and
     *                                     without a part for the language: "oak-desk/dimensions", "checkout/payment/9".
     *                                     '' is the shop's first page
     * @param array<string, string> $query The parameters of the link that have no word, in the order they came
     */
    public function __construct(
        public readonly string $path,
        public readonly array $query = [],
    ) {
    }
}
