<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * What the Document of a host may implement as well: links in the head of the page that say where a program finds
 * something (<link rel="ai-catalog">). On a host whose Document does not implement it, the page has no such link.
 *
 * Stylesheets and the canonical address have methods of their own (Document).
 */
interface HeadLinks
{
    /**
     * On a request whose answer is no HTML page it does nothing.
     *
     * @param string $relation The link's rel
     * @param string $url Absolute
     * @param string $type The media type of what is there; '' to say none
     */
    public function addHeadLink(string $relation, string $url, string $type = ''): void;
}
