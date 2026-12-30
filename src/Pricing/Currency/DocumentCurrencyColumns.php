<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * The columns a Commerce 2 document keeps its currency and its money in.
 *
 * Every quote, order and payment references its currency by id (`currency_id`, an FK to #__cbx_currencies that
 * refuses the currency's deletion) and keeps the frozen ISO code (`currency`); quotes and orders also keep the
 * exchange rate they were made at (`currency_rate`). The money columns are what a recalculation at another rate
 * scales (DocumentCurrencyConversion); which of them a site has depends on the updates it has run.
 */
class DocumentCurrencyColumns
{
    /** Money columns of a document - what a recalculation at another rate scales */
    public const DOC_MONEY = [
        'total_net', 'total_tax', 'total_gross', 'total_discount', 'commission_total', 'overage_total', 'partner_total_net',
        'list_total_net', 'list_total_tax', 'list_total_gross', 'partner_total_tax', 'partner_total_gross', 'cart_discount',
    ];

    /** Money columns of a document's lines */
    public const LINE_MONEY = [
        'unit_price_net', 'line_total_net', 'price_override_net', 'taxable_amount', 'tax_amount', 'commission_amount',
        'partner_unit_price_net', 'overage_amount', 'list_line_net', 'list_tax_amount', 'list_line_gross', 'approver_line_net',
        'approver_tax_amount', 'approver_line_gross', 'partner_line_net', 'partner_tax_amount', 'partner_line_gross',
    ];

    /** The price layers of a line (LinePriceLayers): each has a net, a tax and a gross column */
    public const LINE_LAYERS = ['list', 'approver', 'partner'];

    /** The tables that name a currency, and whether they keep a rate with it */
    protected const TABLES = ['#__cbx_quote' => true, '#__cbx_order' => true, '#__cbx_payment' => false];

    public function __construct(protected SchemaReader $schema, protected Database $database)
    {
    }

    /**
     * @param string $docType quote | order
     * @return list<string> The money columns the document's table has
     */
    public function documentMoney(string $docType): array
    {
        $table = DocumentTables::of($docType)->document;

        return array_values(array_filter(self::DOC_MONEY, fn (string $column): bool => $this->schema->hasColumn($table, $column)));
    }

    /**
     * @param string $docType quote | order
     * @return list<string> The money columns the table of the document's lines has; an order's lines also keep what
     *                      an import changed (import_adjustment_net)
     */
    public function lineMoney(string $docType): array
    {
        $table = DocumentTables::of($docType)->line;
        $columns = self::LINE_MONEY;

        if ($docType === 'order') {
            $columns[] = 'import_adjustment_net';
        }

        return array_values(array_filter($columns, fn (string $column): bool => $this->schema->hasColumn($table, $column)));
    }

    /**
     * @return bool Whether a table has a column (a site that has not run every update yet may not)
     */
    public function has(string $table, string $column): bool
    {
        return $this->schema->hasColumn($table, $column);
    }

    /**
     * Gives documents without a currency id the id of their ISO code (the base currency's rate, 1, where a document
     * is in the base currency and has none). Touches rows without an id only, so it can run any number of times.
     */
    #[LegacyName('ConfigboxDocumentCurrency::backfill')]
    public function backfill(): DocumentCurrencyBackfill
    {
        $mapped = 0;
        $unmapped = [];

        foreach ($this->tablesWithCurrency() as $table => $withRate) {
            $mapped += $this->database->run(
                'UPDATE `' . $table . '` AS d JOIN `#__cbx_currencies` AS c ON c.`code` = d.`currency` SET d.`currency_id` = c.`id`'
                . ($withRate ? ", d.`currency_rate` = IF(d.`currency_rate` IS NULL AND c.`base` = '1', 1, d.`currency_rate`)" : '')
                . ' WHERE d.`currency_id` IS NULL'
            );

            $rows = $this->database->getRows('SELECT `currency`, COUNT(*) AS `n` FROM `' . $table . '` WHERE `currency_id` IS NULL GROUP BY `currency`');

            foreach (Row::listOf($rows) as $row) {
                $unmapped[$table][$row->string('currency')] = $row->int('n');
            }
        }

        return new DocumentCurrencyBackfill($mapped, $unmapped);
    }

    /**
     * How many quotes, orders and payments are in a currency.
     *
     * @param int $currencyId #__cbx_currencies id
     */
    #[LegacyName('ConfigboxDocumentCurrency::countDocumentsIn')]
    public function countDocumentsIn(int $currencyId): int
    {
        $count = 0;

        foreach (array_keys($this->tablesWithCurrency()) as $table) {
            $count += (int) $this->database->getValue('SELECT COUNT(*) FROM `' . $table . '` WHERE `currency_id` = :id', ['id' => $currencyId]);
        }

        return $count;
    }

    /**
     * @return array<string, bool> The tables of TABLES this site has, with a `currency_id` (3.8.195)
     */
    protected function tablesWithCurrency(): array
    {
        return array_filter(
            self::TABLES,
            fn (string $table): bool => $this->schema->hasTable($table) && $this->schema->hasColumn($table, 'currency_id'),
            ARRAY_FILTER_USE_KEY
        );
    }
}
