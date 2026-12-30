<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Http;

/**
 * A page or a part of one: the HTML a view made. The host puts it into its page, or sends it alone when
 * the request asked for the view only (`output_mode=view_only`).
 */
class HtmlResponse extends Response
{
    protected function getDefaultContentType(): string
    {
        return 'text/html; charset=utf-8';
    }
}
