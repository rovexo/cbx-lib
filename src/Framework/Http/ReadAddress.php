<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * What the path of a readable address means, as PageAddresses::read() gives it to a host.
 *
 * - $movedTo names the one address the page has in the language that was asked, when the path that was asked is
 *   another one for the same page: a former word of a product or a list, or the word of another language. The
 *   host answers a request that READS (GET, HEAD) with 301 to it and keeps the query. A request that writes (a
 *   form, a payment provider that calls back at an old address) is served as it is with $parameters: a redirect
 *   would lose its body.
 * - $isGone says that the word is a record's that is not shown any more: the host answers 410.
 * - The two exclude each other: an address that is gone has moved nowhere.
 */
class ReadAddress
{
    /**
     * @param array<string, string> $parameters What a request carries for this page: view, prod_id, page_id, tab, ...
     *                                          Always filled, also beside $movedTo and $isGone
     * @param string|null           $movedTo    The page's present path in the language asked, in the form of
     *                                          WrittenAddress::$path; null when the path asked is the page's own.
     *                                          Never the path that was asked
     * @param bool                  $isGone     The record of this address is not shown any more
     */
    public function __construct(
        public readonly array $parameters,
        public readonly ?string $movedTo = null,
        public readonly bool $isGone = false,
    ) {
    }
}
