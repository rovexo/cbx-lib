<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * Cleans HTML that came with a request (a text from the back office's editor) before it is stored:
 * scripts go, and so does every element and attribute that is not allowed. `Request::getHtml()` and
 * `KRequest::getHtml()` read through it.
 */
interface HtmlFilter
{
    /**
     * @param string $html HTML as somebody sent it
     * @return string The same without what is not allowed
     */
    public function filter(string $html): string;
}
