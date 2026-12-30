<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use Commerce2CommissionService;
use Commerce2FreezeService;
use ConfigboxDocumentDiscount;
use Exception;
use KenedoDatabase;
use KenedoObject;
use KenedoPlatform;
use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Pricing\Tax\TaxComponents;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;
use stdClass;

/**
 * Puts the amounts of a quote or an order into the document's currency.
 *
 * A document is frozen with the prices of the base currency. Right after, it gets its currency and every amount is
 * converted at the currency's rate (setForNewDocument()); the rate stays on the document as `currency_rate`. A quote
 * that is still a draft can be put into another currency: every amount is recalculated from its base price at the
 * new rate - amount / old rate x new rate - never relabelled (changeQuoteCurrency()).
 *
 * Scaling keeps what belongs together in line: the tax of a line is worked out again from its scaled net and its
 * rate (scaling the rounded tax would drift), each tax of a rate made of several is rounded on its own
 * (TaxComponents::taxOn()), and the document's totals, discount and tax breakdown follow from the lines
 * (refreshTotals()).
 *
 * @see docs/technical/com_configbox_document_currency.md
 */
class DocumentCurrencyConversion
{
    public function __construct(
        protected EnabledCurrencies $enabled,
        protected DocumentCurrencyRules $rules,
        protected DocumentCurrencyColumns $columns,
        protected TaxComponents $taxes,
        protected Database $database,
        protected DocumentChangeTimes $changeTimes,
    ) {
    }

    /**
     * Sets a new document's currency and converts the amounts it was frozen with (the base currency) at the
     * currency's rate. Call right after the lines are written, before the discount is applied.
     *
     * @param string $docType quote | order
     * @return float The rate
     */
    #[LegacyName('ConfigboxDocumentCurrency::setForNewDocument')]
    public function setForNewDocument(string $docType, int $docId, Currency $currency): float
    {
        $rate = $this->rateOf($currency);

        // With the database class from before the interfaces: a currency that is not in the table is refused by
        // the database, and what the caller is told then is that class's own exception and wording
        $db = $this->getLegacyDatabase();
        $db->setPreparedQuery(
            'UPDATE `' . DocumentTables::of($docType)->document . '` SET `currency` = :code, `currency_id` = :cid, `currency_rate` = :rate WHERE `id` = :id',
            ['code' => $currency->code, 'cid' => $currency->id, 'rate' => $rate, 'id' => $docId]
        );
        $db->query();

        if ($rate != 1.0) {
            $this->scaleLines($docType, $docId, $rate);
            $this->scaleDocument($docType, $docId, $rate);
            $this->refreshTotals($docType, $docId);
        }

        return $rate;
    }

    /**
     * Puts a quote that is still open (DocumentCurrencyRules::quoteFrozenReason() says '') into another currency:
     * every amount is recalculated from its base price at the new currency's rate (amount / old rate x new rate),
     * the discount, the tax per rate and what the sales partner earns follow.
     *
     * @param int|string $currency Id or ISO code of an enabled currency
     * @return bool Whether anything changed
     * @throws KenedoValidationException When the quote is frozen or the currency is not an enabled one
     */
    #[LegacyName('ConfigboxDocumentCurrency::changeQuoteCurrency')]
    public function changeQuoteCurrency(int $quoteId, int|string $currency): bool
    {
        $quote = $this->database->getRow('SELECT * FROM `#__cbx_quote` WHERE `id` = :id', ['id' => $quoteId]);
        $row = Row::of($quote);

        if ($quote === null || $row === null) {
            throw new KenedoValidationException('There is no quote with ID ' . $quoteId . '.');
        }

        $new = $this->enabled->need($currency);

        if ($row->int('currency_id') === $new->id) {
            return false;
        }

        $reason = $this->rules->quoteFrozenReason(new KenedoObject($quote));

        if ($reason !== '') {
            throw new KenedoValidationException($reason);
        }

        $oldRate = $row->float('currency_rate');

        if ($oldRate <= 0) {
            throw new KenedoValidationException(
                KText::_('CURRENCY_NO_RATE', 'This quote does not record the exchange rate it was made at, so it cannot be recalculated in another currency.')
            );
        }

        $newRate = $this->rateOf($new);
        $factor = $newRate / $oldRate;

        // Started and ended with the database class from before the interfaces, as it always was: only an
        // Exception takes the changes back here, where the interface's transaction() takes them back on every
        // failure
        $db = $this->getLegacyDatabase();
        $db->startTransaction();

        try {
            $this->scaleLines('quote', $quoteId, $factor);
            $this->scaleDocument('quote', $quoteId, $factor);

            $this->database->run(
                'UPDATE `#__cbx_quote` SET `currency` = :code, `currency_id` = :cid, `currency_rate` = :rate WHERE `id` = :id',
                ['code' => $new->code, 'cid' => $new->id, 'rate' => $newRate, 'id' => $quoteId]
            );

            $this->refreshTotals('quote', $quoteId);
            Commerce2CommissionService::applyToDocument('quote', $quoteId);
            $this->changeTimes->touchQuotes($quoteId);

            $db->commitTransaction();
        } catch (Exception $e) {
            $db->rollbackTransaction();
            throw $e;
        }

        return true;
    }

    /**
     * Scales the lines (and their configuration prices and tax rows) of a document. The tax of a line is worked out
     * again from its net and rate.
     *
     * @param string $docType quote | order
     * @param int $afterLineId Only lines with a higher id (lines just added to a quote); 0 = all
     */
    #[LegacyName('ConfigboxDocumentCurrency::scaleLines')]
    public function scaleLines(string $docType, int $docId, float $factor, int $afterLineId = 0): void
    {
        $tables = DocumentTables::of($docType);
        // With the database class from before the interfaces: the factor is written into these statements as a
        // decimal number, which the database multiplies exactly. A value given by placeholder would be a floating
        // point number, and an amount could round the other way
        $db = $this->getLegacyDatabase();

        $sets = [];

        foreach ($this->columns->lineMoney($docType) as $column) {
            $sets[] = '`' . $column . '` = IF(`' . $column . '` IS NULL, NULL, ROUND(`' . $column . '` * ' . $factor . ', 4))';
        }

        $where = '`' . $tables->foreignKey . '` = ' . $docId . (($afterLineId !== 0) ? ' AND `id` > ' . $afterLineId : '');

        $db->setQuery('UPDATE `' . $tables->line . '` SET ' . implode(', ', $sets) . ' WHERE ' . $where);
        $db->query();

        // The tax again from the scaled net - scaling the rounded tax would drift from rate x net.
        $db->setQuery(
            'UPDATE `' . $tables->line . '` SET `taxable_amount` = `line_total_net`, `tax_amount` = ROUND(`line_total_net` * `tax_rate` / 100, 4)'
            . ' WHERE ' . $where . ' AND `tax_amount` <> 0'
        );
        $db->query();

        // The layers' tax likewise (LinePriceLayers), and their gross from net and tax.
        foreach (DocumentCurrencyColumns::LINE_LAYERS as $layer) {
            $net = $layer . '_line_net';
            $tax = $layer . '_tax_amount';

            if (!$this->columns->has($tables->line, $net)) {
                continue;
            }

            $db->setQuery(
                'UPDATE `' . $tables->line . '` SET `' . $tax . '` = IF(`' . $tax . '` = 0, 0, ROUND(`' . $net . '` * `tax_rate` / 100, 4))'
                . ' WHERE ' . $where . ' AND `' . $net . '` IS NOT NULL'
            );
            $db->query();
            $db->setQuery(
                'UPDATE `' . $tables->line . '` SET `' . $layer . '_line_gross` = `' . $net . '` + `' . $tax . '` WHERE ' . $where . ' AND `' . $net . '` IS NOT NULL'
            );
            $db->query();
        }

        // A rate of several taxes (GST + PST ...): each tax on its own, rounded to the cent (TaxComponents::taxOn())
        $this->retaxSeparately($tables->line, $where);

        $db->setQuery(
            'UPDATE `' . $tables->config . '` SET `price_net` = ROUND(`price_net` * ' . $factor . ', 4)'
            . ' WHERE `line_id` IN (SELECT `id` FROM `' . $tables->line . '` WHERE ' . $where . ')'
        );
        $db->query();

        $db->setQuery(
            'UPDATE `' . $tables->tax . '` AS r JOIN `' . $tables->line . '` AS l ON l.`id` = r.`line_id`'
            . ' SET r.`taxable_amount` = l.`line_total_net`, r.`tax_amount` = l.`tax_amount`'
            . ' WHERE l.' . str_replace('`id`', 'l.`id`', $where)
        );
        $db->query();
    }

    /**
     * A document's totals and tax breakdown from its lines: through its discount where it has one (rounded to the
     * cent again), straight from the lines otherwise.
     *
     * @param string $docType quote | order
     */
    #[LegacyName('ConfigboxDocumentCurrency::refreshTotals')]
    public function refreshTotals(string $docType, int $docId): void
    {
        $tables = DocumentTables::of($docType);
        // With the database class from before the interfaces: the whole row as that class gives it (whole numbers
        // as numbers) goes on to ConfigboxDocumentDiscount, and updateObject() makes its statement from the
        // record's fields
        $db = $this->getLegacyDatabase();

        $db->setPreparedQuery('SELECT * FROM `' . $tables->document . '` WHERE `id` = :id', ['id' => $docId]);
        $document = $db->loadObject();
        $row = Row::of($document);
        $discount = ($document !== null) ? ConfigboxDocumentDiscount::amountFor($docType, $document) : 0.0;

        // Through the discount: the cart's part and the document's own percentage, over the lines as they are.
        if ($discount != 0.0 || ($row !== null && $row->float('total_discount') != 0.0)) {
            ConfigboxDocumentDiscount::apply($docType, $docId, $discount);
            return;
        }

        $sums = Row::of($this->database->getRow(
            'SELECT COALESCE(SUM(`line_total_net`), 0) AS `net`, COALESCE(SUM(`tax_amount`), 0) AS `tax` FROM `' . $tables->line . '`'
            . ' WHERE `' . $tables->foreignKey . '` = :docId',
            ['docId' => $docId]
        )) ?? new Row([]);

        $jurisdiction = (string) $this->database->getValue(
            'SELECT `jurisdiction` FROM `' . $tables->tax . '` WHERE `' . $tables->foreignKey . '` = :docId ORDER BY `id` LIMIT 1',
            ['docId' => $docId]
        );

        $update = new stdClass();
        $update->id = $docId;
        $update->total_net = round($sums->float('net'), 4);
        $update->total_tax = round($sums->float('tax'), 4);
        $update->total_gross = round($sums->float('net') + $sums->float('tax'), 4);
        $update->tax_breakdown = Commerce2FreezeService::buildTaxBreakdown($docType, $docId, $jurisdiction);
        $db->updateObject($tables->document, $update, 'id');
    }

    /**
     * @return float The currency's rate against the base currency as a document freezes it: five decimals, 1 for
     *               the base currency and for a currency without a rate
     */
    #[LegacyName('ConfigboxDocumentCurrency::rateOf')]
    public function rateOf(Currency $currency): float
    {
        if ($currency->isBase) {
            return 1.0;
        }

        return ($currency->rate > 0) ? round($currency->rate, 5) : 1.0;
    }

    /**
     * The tax of the lines whose rate is made of several taxes, each tax on its own (TaxComponents::taxOn()) - the
     * SQL in scaleLines() took rate x net for all of them. Their price layers likewise.
     *
     * @param string $where The lines' condition
     */
    protected function retaxSeparately(string $lineTable, string $where): void
    {
        if (!$this->columns->has($lineTable, 'tax_components')) {
            return;
        }

        // With the database class from before the interfaces: the condition comes as text with its ids in it
        $db = $this->getLegacyDatabase();
        $db->setQuery('SELECT * FROM `' . $lineTable . '` WHERE ' . $where . ' AND `tax_amount` <> 0 AND `tax_components` IS NOT NULL');

        foreach (Row::listOf($db->loadObjectList()) as $line) {
            $rate = $line->float('tax_rate');
            $components = $this->taxes->decode($line->stringOrNull('tax_components'));

            if (!$this->taxes->roundsSeparately($rate, $components)) {
                continue;
            }

            $sets = ['`tax_amount` = :tax'];
            $params = ['id' => $line->int('id'), 'tax' => $this->taxes->taxOn($line->float('line_total_net'), $rate, $components)];

            foreach (DocumentCurrencyColumns::LINE_LAYERS as $layer) {
                $net = $line->raw($layer . '_line_net');

                if ($net === null || $net === '' || $line->float($layer . '_tax_amount') == 0.0) {
                    continue;
                }

                $tax = $this->taxes->taxOn($line->float($layer . '_line_net'), $rate, $components);
                $sets[] = '`' . $layer . '_tax_amount` = :' . $layer . 'Tax';
                $sets[] = '`' . $layer . '_line_gross` = :' . $layer . 'Gross';
                $params[$layer . 'Tax'] = $tax;
                $params[$layer . 'Gross'] = round($line->float($layer . '_line_net') + $tax, 4);
            }

            $this->database->run('UPDATE `' . $lineTable . '` SET ' . implode(', ', $sets) . ' WHERE `id` = :id', $params);
        }
    }

    /**
     * Scales a document's own money columns (its discount among them).
     *
     * @param string $docType quote | order
     */
    protected function scaleDocument(string $docType, int $docId, float $factor): void
    {
        $sets = [];

        foreach ($this->columns->documentMoney($docType) as $column) {
            $sets[] = '`' . $column . '` = IF(`' . $column . '` IS NULL, NULL, ROUND(`' . $column . '` * ' . $factor . ', 4))';
        }

        // With the database class from before the interfaces, for the factor: see scaleLines()
        $db = $this->getLegacyDatabase();
        $db->setQuery('UPDATE `' . DocumentTables::of($docType)->document . '` SET ' . implode(', ', $sets) . ' WHERE `id` = ' . $docId);
        $db->query();
    }

    /**
     * The database class from before the interfaces, for what the database interface cannot do here: statements
     * with a decimal factor in their text (scaleLines(), scaleDocument()), a condition that comes as text
     * (retaxSeparately()), a whole row as a record with its numbers as numbers and updateObject() (refreshTotals()),
     * the transaction of changeQuoteCurrency(), and the statement of setForNewDocument() that the database can
     * refuse.
     *
     * @return KenedoDatabase
     */
    protected function getLegacyDatabase()
    {
        return KenedoPlatform::getDb();
    }
}
