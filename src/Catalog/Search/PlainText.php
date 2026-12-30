<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Search;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * A text without its markup, as a search reads it.
 */
class PlainText
{
    /**
     * Markup out, entities decoded, white space collapsed.
     */
    #[LegacyName('ConfigboxSearchIndexHelper::toPlainText')]
    public function of(string $html): string
    {
        // The end of a block is a space: without it "...oak.<br>Also" became one word that nobody types
        $text = (string) \preg_replace('@<(br|/p|/div|/li|/td|/th|/h[1-6])[^>]*>@i', ' ', $html);
        $text = \html_entity_decode(\strip_tags($text), ENT_QUOTES, 'UTF-8');

        return \trim((string) \preg_replace('/\s+/u', ' ', $text));
    }
}
