<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use Commerce2QuoteService;
use KenedoObject;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\NumberFormatter;

/**
 * The taxes of a quote or an order as the document shows them: which taxes its rates are made of, and what one tax
 * is called.
 */
class DocumentTaxes
{
    public function __construct(
        protected TaxComponents $components,
        protected NumberFormatter $numbers,
        protected SchemaReader $schema,
        protected Database $database,
    ) {
    }

    /**
     * The components of a document's lines by their combined rate - what TaxComponents::expand() needs for a frozen
     * document. A rate whose lines carry different sets of taxes is left whole (one line with the combined rate).
     *
     * @param string $docType quote | order
     * @return array<string, array<array-key, mixed>> rateKey => components
     */
    #[LegacyName('ConfigboxTaxRates::componentsOfDocument')]
    public function componentsByRate(string $docType, int $docId): array
    {
        $table = ($docType === 'quote') ? '#__cbx_quote_line' : '#__cbx_order_line';
        $fk = ($docType === 'quote') ? 'quote_id' : 'order_id';

        if (!$this->schema->hasColumn($table, 'tax_components')) {
            return [];
        }

        $lines = [];
        $rows = $this->database->getRows(
            'SELECT `tax_rate`, `tax_components`, `taxable_amount` AS `net`, `tax_amount` AS `tax` FROM `' . $table . '` WHERE `' . $fk . '` = :id AND `tax_amount` <> 0',
            ['id' => $docId]
        );

        // Records, as the database class from before the interfaces gave them: three amounts and a text, all text
        foreach ($rows as $row) {
            $lines[] = new KenedoObject($row);
        }

        return $this->components->byRateOf($lines);
    }

    /**
     * The label of one tax on a document: its own name with its rate ("PST 7%"), or the store's usual label
     * (Commerce2QuoteService::taxAtRateLabel(), "VAT 19%").
     *
     * @param array<array-key, mixed> $tax rate, name
     */
    #[LegacyName('ConfigboxTaxRates::label')]
    public function label(array $tax): string
    {
        $values = new Row($tax);
        $name = trim($values->string('name'));

        if (Commerce2QuoteService::isDefaultTaxName($name)) {
            return Commerce2QuoteService::taxAtRateLabel($values->float('rate'));
        }

        return sprintf(KText::_('TAX_NAMED_AT_RATE', '%s %s'), $name, $this->numbers->formatTaxRate($values->float('rate')));
    }
}
