<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * The pages a host keeps for each product, configurator page and product list of CBX (WordPress, whose hidden posts
 * give them their addresses). A host whose routes ask CBX what an address means leaves it out.
 */
interface RecordPages
{
    /**
     * Makes the pages anew: after a language was added or an address word was changed for many records at once.
     */
    public function renewPages(): void;

    /**
     * @return string An address word as the host keeps it: "Oak desk" becomes "oak-desk"
     */
    public function toAddressWord(string $word): string;

    /**
     * What an editor writes into a text of the website to show a record there.
     *
     * @param string $view product, configuratorpage or productlist
     */
    public function getEmbedCode(string $view, int $recordId): string;
}
