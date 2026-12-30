<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

/**
 * The tables a Commerce 2 document is kept in: the document's own, its lines, the lines' configuration prices and
 * the tax rows - and the column all of them name the document by.
 */
class DocumentTables
{
    public function __construct(
        public readonly string $document,
        public readonly string $line,
        public readonly string $config,
        public readonly string $tax,
        public readonly string $foreignKey
    ) {
    }

    /**
     * @param string $docType quote | order (whatever is no quote is an order, as it always was)
     */
    public static function of(string $docType): self
    {
        if ($docType === 'quote') {
            return new self('#__cbx_quote', '#__cbx_quote_line', '#__cbx_quote_line_config', '#__cbx_quote_tax_rate', 'quote_id');
        }

        return new self('#__cbx_order', '#__cbx_order_line', '#__cbx_order_line_config', '#__cbx_order_tax_rate', 'order_id');
    }
}
