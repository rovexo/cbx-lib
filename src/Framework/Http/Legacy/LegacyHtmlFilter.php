<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http\Legacy;

use KRequest;
use Rovexo\CbxCore\Framework\Http\HtmlFilter;

/**
 * The component's own HTML filter: HTMLPurifier with the settings `KRequest` has always used (iframes,
 * video and audio, ids and the modal attributes of links stay; scripts go). The settings stay where they
 * were, in `KRequest::filterHtml()`.
 */
class LegacyHtmlFilter implements HtmlFilter
{
    public function filter(string $html): string
    {
        return (string) KRequest::filterHtml($html);
    }
}
