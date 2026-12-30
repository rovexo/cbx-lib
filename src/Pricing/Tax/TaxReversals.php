<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use KenedoObserver;
use KenedoPlatform;
use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * Orders taken back for the VAT returns: cancelled or refunded, whole or in part.
 *
 * An order cancelled or refunded after its quarter was reported reduces the return of the quarter in which that
 * happened, as a correction for its original quarter (Art. 61 of Regulation 282/2011 as amended; OssReturns reports
 * it). The moment is the order's `tax_reversed_at`; markReversed() sets it. A refund of some lines
 * (ConfigboxOrderRefund) is a partial reversal with its own amounts per rate and its own date (#__cbx_tax_reversal).
 *
 * Today a Commerce order is reversed when it is cancelled, a classic order when its status turns cancelled or
 * refunded (getClassicStatuses()). A refund recorded another way (a store's own payments flow) calls markReversed()
 * itself.
 *
 * Events:
 *   onConfigboxTaxReportReversalStatuses(&$statuses)                  the classic status codes that reverse an order (int[])
 *   onConfigboxTaxReportReversed($docType, $orderId, $when[, $taxes])  after an order was marked reversed
 */
class TaxReversals
{
    public function __construct(protected DistanceSalesThreshold $threshold, protected SchemaReader $schema, protected Database $database)
    {
    }

    /**
     * Marks an order as reversed for the tax returns - cancelled or refunded - at a moment. An order already marked
     * keeps its first moment.
     *
     * PART OF AN ORDER: with $taxes (a refund of some lines, ConfigboxOrderRefund) only those amounts are reversed,
     * per rate, recorded in #__cbx_tax_reversal under $source / $sourceId (forget() takes them back). Several partial
     * reversals of one order are fine; each counts in the quarter of its own moment.
     *
     * @param string $docType order (Commerce) | classic
     * @param string $when datetime (UTC), '' for now
     * @param array<array-key, mixed>|null $taxes null: the whole order; else a list of {rate, taxable, tax} (positive
     *                                            amounts taken back), each an array or a record
     * @param string $source What reversed it (refund), for a partial reversal
     * @param int $sourceId Its id
     * @return bool Whether it was marked now
     */
    #[LegacyName('ConfigboxTaxReport::markReversed')]
    public function markReversed(string $docType, int $orderId, string $when = '', ?array $taxes = null, string $source = '', int $sourceId = 0): bool
    {
        if ($taxes !== null) {
            return $this->markPartlyReversed($docType, $orderId, $when, $taxes, $source, $sourceId);
        }

        $table = ($docType === 'classic') ? '#__cbx_classic_order_records' : '#__cbx_order';

        if (!$this->schema->hasColumn($table, 'tax_reversed_at')) {
            return false;
        }

        $when = ($when !== '') ? $when : KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $marked = ($this->database->run(
            'UPDATE `' . $table . '` SET `tax_reversed_at` = :when WHERE `id` = :id AND `tax_reversed_at` IS NULL',
            ['when' => $when, 'id' => $orderId]
        ) > 0);

        if ($marked) {
            $this->threshold->forget();
            KenedoObserver::triggerEvent('onConfigboxTaxReportReversed', [$docType, $orderId, $when]);
        }

        return $marked;
    }

    /**
     * Takes back the partial reversals of a source (a refund removed).
     */
    #[LegacyName('ConfigboxTaxReport::forgetReversal')]
    public function forget(string $source, int $sourceId): void
    {
        if (!$this->schema->hasTable('#__cbx_tax_reversal')) {
            return;
        }

        $this->database->run('DELETE FROM `#__cbx_tax_reversal` WHERE `source` = :source AND `source_id` = :id', ['source' => $source, 'id' => $sourceId]);
        $this->threshold->forget();
    }

    /**
     * The classic order status codes that reverse an order: cancelled and refunded, as the store's observers name
     * them.
     *
     * @return list<int>
     */
    #[LegacyName('ConfigboxTaxReport::reversalStatuses')]
    public function getClassicStatuses(): array
    {
        $statuses = [];

        foreach (['cancelled', 'refunded'] as $type) {
            $code = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', [$type], true);
            if ($code !== null && $code !== false) {
                $statuses[] = is_scalar($code) ? (int) $code : 0;
            }
        }

        $observed = $this->askObservers($statuses ?: [6, 7]);
        $codes = [];

        // Whatever an observer left is taken as a list of numbers, as it always was
        foreach (is_array($observed) ? $observed : [] as $code) {
            $codes[] = is_scalar($code) ? (int) $code : 0;
        }

        return array_values(array_unique($codes));
    }

    /**
     * The partial reversals of documents, by document: what OssReturns takes back on their own dates.
     *
     * @param string $docType order | classic
     * @param list<int> $ids
     * @return array<int, list<array{at: string, rate: float, taxable: float, tax: float}>> By document id, in the
     *                                                                                     order they were recorded
     */
    public function getPartialReversals(string $docType, array $ids): array
    {
        if (!$ids || !$this->schema->hasTable('#__cbx_tax_reversal')) {
            return [];
        }

        $rows = $this->database->getRows(
            'SELECT `order_id`, `reversed_at`, `rate`, `taxable`, `tax` FROM `#__cbx_tax_reversal` WHERE `doc_type` = :type AND `order_id` IN (:ids) ORDER BY `id`',
            ['type' => $docType, 'ids' => $ids]
        );
        $reversals = [];

        foreach (Row::listOf($rows) as $row) {
            $reversals[$row->int('order_id')][] = [
                'at' => $row->string('reversed_at'), 'rate' => $row->float('rate'), 'taxable' => $row->float('taxable'), 'tax' => $row->float('tax'),
            ];
        }

        return $reversals;
    }

    /**
     * The SQL that selects the ids of documents with a partial reversal between :from3 and :until3 (a query that
     * selects nothing before 3.8.411): for the IN (...) of a query that binds both.
     *
     * @param string $docType order | classic
     */
    public function getPartialReversalSubquery(string $docType): string
    {
        if (!$this->schema->hasTable('#__cbx_tax_reversal')) {
            return 'SELECT 0 FROM DUAL WHERE :from3 IS NULL AND :until3 IS NULL';
        }

        return "SELECT `order_id` FROM `#__cbx_tax_reversal` WHERE `doc_type` = '" . (($docType === 'classic') ? 'classic' : 'order')
            . "' AND `reversed_at` >= :from3 AND `reversed_at` <= :until3";
    }

    /**
     * @param array<array-key, mixed> $taxes
     * @see markReversed() with taxes
     */
    protected function markPartlyReversed(string $docType, int $orderId, string $when, array $taxes, string $source, int $sourceId): bool
    {
        if (!$this->schema->hasTable('#__cbx_tax_reversal')) {
            return false;
        }

        $when = ($when !== '') ? $when : KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $marked = false;

        foreach ($taxes as $tax) {
            $tax = Row::of((is_array($tax) || is_object($tax)) ? $tax : null) ?? new Row([]);

            if ($tax->float('taxable') == 0.0 && $tax->float('tax') == 0.0) {
                continue;
            }

            $row = (object) [
                'doc_type' => ($docType === 'classic') ? 'classic' : 'order', 'order_id' => $orderId, 'reversed_at' => $when,
                'rate' => round($tax->float('rate'), 4), 'taxable' => round($tax->float('taxable'), 2), 'tax' => round($tax->float('tax'), 2),
                'source' => $source, 'source_id' => $sourceId,
            ];
            $this->insertReversal($row);
            $marked = true;
        }

        if ($marked) {
            $this->threshold->forget();
            KenedoObserver::triggerEvent('onConfigboxTaxReportReversed', [$docType, $orderId, $when, $taxes]);
        }

        return $marked;
    }

    /**
     * Writes a partial reversal with the database class from before the interfaces: its insertObject() makes the
     * statement from the row's fields, which the database interface has no method for.
     *
     * @param \stdClass $row The columns of #__cbx_tax_reversal; it gets its id
     */
    protected function insertReversal(\stdClass $row): void
    {
        KenedoPlatform::getDb()->insertObject('#__cbx_tax_reversal', $row, 'id');
    }

    /**
     * Lets the store's observers of onConfigboxTaxReportReversalStatuses have their say.
     *
     * @param list<int> $statuses The status codes as the store names them
     * @return mixed What they left in their place
     */
    protected function askObservers(array $statuses): mixed
    {
        KenedoObserver::triggerEvent('onConfigboxTaxReportReversalStatuses', [&$statuses]);

        return $statuses;
    }
}
