<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Delivery;

use KenedoObserver;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The delivery of a quote or an order: one line of the document of its own (`line_kind` = 'delivery', no product),
 * with its net amount, its tax rate and a tax row - so the document adds up line by line, and everything that sums,
 * converts, taxes again, invoices or refunds lines carries the delivery with it. The line's `product_snapshot`
 * keeps the method as it was chosen (DeliveryOption::toSnapshot()).
 *
 * The caller brings the document's totals up to date (the freeze sums its lines; quote pricing calls
 * ConfigboxLinePrices::afterPricesChanged()).
 *
 * An order also says on its own row what it was placed with (`delivery_key`, `delivery_title` - the back office's
 * orders list shows and filters by them): the option's key and title, a copy of what the line keeps; or
 * COST_TOLD_LATER for an order that was taken without a method, whose delivery cost the store tells the buyer
 * later (it has no delivery line). write(), remove(), noteOnOrder() and markCostToldLater() keep the two in step.
 */
class DeliveryLines
{
    /** `delivery_key` of an order taken without a delivery method: the store tells the buyer the delivery cost later */
    public const COST_TOLD_LATER = 'later';

    public function __construct(protected Database $database, protected SchemaReader $schema)
    {
    }

    /**
     * Writes the delivery line of a document, in the place of one it has.
     *
     * @param string $documentType quote | order
     * @param string $jurisdiction What the document's tax rows say (the delivery country's id), '' if unknown
     * @param string $taxStatus    taxable | exempt, as the document's lines
     * @param string $reason       The tax treatment's kind, '' for none
     * @return int The line's id
     */
    public function write(string $documentType, int $documentId, DeliveryOption $option, string $jurisdiction = '', string $taxStatus = 'taxable', string $reason = ''): int
    {
        // A store steps in before the line is frozen (a surcharge, a note for the warehouse in ->extra)
        KenedoObserver::triggerEvent('onCbxDeliveryBeforeFreeze', [&$option, $documentType, $documentId]);

        $tables = $this->getTables($documentType);
        $this->remove($documentType, $documentId);

        $ordering = (int) $this->database->getValue(
            'SELECT COALESCE(MAX(`ordering`), -1) + 1 FROM `' . $tables['line'] . '` WHERE `' . $tables['key'] . '` = :id',
            ['id' => $documentId]
        );
        $now = \gmdate('Y-m-d H:i:s');
        $net = \round($option->net, 4);
        $tax = \round($option->tax, 4);

        $line = [
            $tables['key'] => $documentId,
            'ordering' => $ordering,
            'line_kind' => DeliveryOption::LINE_KIND,
            'product_id' => null,
            'product_snapshot' => $this->encode($option),
            'quantity' => 1,
            'unit_price_net' => $net,
            'line_total_net' => $net,
            'list_line_net' => $net,
            'list_tax_amount' => $tax,
            'list_line_gross' => \round($net + $tax, 4),
            'tax_category' => ($option->taxClassId > 0) ? (string) $option->taxClassId : null,
            'tax_status' => ($tax === 0.0 && $taxStatus === 'exempt') ? 'exempt' : 'taxable',
            'taxable_amount' => $net,
            // The rate also on a free delivery: a price set on the line later is taxed with it
            'tax_rate' => \round($option->taxRate, 4),
            'tax_amount' => $tax,
            'tax_components' => ($tax !== 0.0) ? $option->taxComponents : null,
            'taxation_country' => ($option->taxationCountry !== '') ? $option->taxationCountry : null,
            'tax_behavior' => 'exclusive',
            'taxability_reason' => ($reason !== '') ? $reason : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $lineId = $this->insert($tables['line'], $line);

        if ($documentType === 'order') {
            $this->setOrderDelivery($documentId, ($option->key !== '') ? $option->key : DeliveryOption::KIND_CUSTOM, $option->title);
        }

        if ($tax !== 0.0) {
            $this->insert($tables['tax'], [
                $tables['key'] => $documentId,
                'line_id' => $lineId,
                'jurisdiction' => $jurisdiction,
                'tax_name' => KText::_('COMMERCE2_TAXNAME_DEFAULT'),
                'rate' => \round($option->taxRate, 4),
                'taxable_amount' => $net,
                'tax_amount' => $tax,
                'taxation_country' => ($option->taxationCountry !== '') ? $option->taxationCountry : null,
            ]);
        }

        return $lineId;
    }

    /**
     * Takes the delivery line off a document.
     *
     * @return bool Whether it had one
     */
    public function remove(string $documentType, int $documentId): bool
    {
        $tables = $this->getTables($documentType);
        $ids = $this->database->getColumn(
            'SELECT `id` FROM `' . $tables['line'] . '` WHERE `' . $tables['key'] . '` = :id AND `line_kind` = :kind',
            ['id' => $documentId, 'kind' => DeliveryOption::LINE_KIND]
        );

        foreach ($ids as $id) {
            $this->database->run('DELETE FROM `' . $tables['tax'] . '` WHERE `line_id` = :line AND `' . $tables['key'] . '` = :id', ['line' => (int) $id, 'id' => $documentId]);
            $this->database->run('DELETE FROM `' . $tables['line'] . '` WHERE `id` = :line', ['line' => (int) $id]);
        }

        if ($ids !== [] && $documentType === 'order') {
            $this->setOrderDelivery($documentId, null, null);
        }

        return $ids !== [];
    }

    /**
     * Writes onto an order's row what its delivery line says (the key and the title of the method): for an order
     * whose lines were copied from a quote, which carries the quote's delivery line.
     *
     * @return bool Whether the order has a delivery line
     */
    public function noteOnOrder(int $orderId): bool
    {
        $delivery = $this->find('order', $orderId);

        if ($delivery === null) {
            return false;
        }

        $this->setOrderDelivery($orderId, ($delivery->key !== '') ? $delivery->key : DeliveryOption::KIND_CUSTOM, $delivery->title);

        return true;
    }

    /**
     * Marks an order as taken without a delivery method: no method fitted its delivery address and the store tells
     * the buyer the delivery cost later (Settings, Shipping: "When no method fits the address"). The order has no
     * delivery line; its page, its e-mail and the back office say that the cost follows.
     */
    public function markCostToldLater(int $orderId): void
    {
        $this->setOrderDelivery($orderId, self::COST_TOLD_LATER, null);
    }

    /**
     * @param object|array<array-key, mixed>|null $order A row of the orders
     * @return bool Whether the order was taken without a delivery method and its delivery cost is told later
     */
    public function isCostToldLater(object|array|null $order): bool
    {
        $row = Row::of($order);

        return $row !== null && $row->string('delivery_key') === self::COST_TOLD_LATER;
    }

    /**
     * The order's own note of its delivery. Nothing on a database from before the columns (update 3.8.820).
     */
    protected function setOrderDelivery(int $orderId, ?string $key, ?string $title): void
    {
        if (!$this->schema->hasColumn('#__cbx_order', 'delivery_key')) {
            return;
        }

        $this->database->run(
            'UPDATE `#__cbx_order` SET `delivery_key` = :key, `delivery_title` = :title WHERE `id` = :id',
            [
                'key' => ($key !== null) ? \mb_substr($key, 0, 64) : null,
                'title' => ($title !== null && $title !== '') ? \mb_substr($title, 0, 255) : null,
                'id' => $orderId,
            ]
        );
    }

    /**
     * The delivery of a document as it was frozen: the method's snapshot with the line's amounts (in the document's
     * currency - the line's, not the snapshot's, which is in the base currency of the day).
     *
     * @return DeliveryOption|null Null for a document without a delivery line
     */
    public function find(string $documentType, int $documentId): ?DeliveryOption
    {
        $tables = $this->getTables($documentType);
        $line = Row::of($this->database->getRow(
            'SELECT * FROM `' . $tables['line'] . '` WHERE `' . $tables['key'] . '` = :id AND `line_kind` = :kind ORDER BY `id` LIMIT 1',
            ['id' => $documentId, 'kind' => DeliveryOption::LINE_KIND]
        ));

        return ($line !== null) ? $this->fromLine($line) : null;
    }

    /**
     * @param object|array<array-key, mixed>|null $line A row of a quote's or an order's lines
     */
    public function isDeliveryLine(object|array|null $line): bool
    {
        $row = Row::of($line);

        return $row !== null && $row->string('line_kind') === DeliveryOption::LINE_KIND;
    }

    /**
     * A delivery line as an option: what the document kept, at the line's amounts.
     */
    public function fromLine(Row $line): DeliveryOption
    {
        $snapshot = \json_decode($line->string('product_snapshot'), true);
        $option = DeliveryOption::fromSnapshot(\is_array($snapshot) ? $snapshot : []);
        $option->net = $line->float('line_total_net');
        $option->tax = $line->float('tax_amount');
        $option->taxRate = ($option->tax !== 0.0) ? $line->float('tax_rate') : 0.0;
        $option->gross = \round($option->net + $option->tax, 4);

        return $option;
    }

    /**
     * The words a delivery line has where lines are listed without knowing about deliveries (a document's table,
     * an export): "Delivery: Pallet freight, kerbside".
     */
    public function getLineTitle(DeliveryOption $option): string
    {
        return \sprintf(KText::_('CBX_DELIVERY_LINE_TITLE', 'Delivery: %s'), $option->title);
    }

    protected function encode(DeliveryOption $option): string
    {
        $snapshot = $option->toSnapshot();
        // Where lines are listed by their snapshot's title
        $snapshot['methodTitle'] = $option->title;
        $snapshot['title'] = $this->getLineTitle($option);
        // No product: nothing made to order, nothing to send back
        $snapshot['made_to_spec'] = false;
        $json = \json_encode($snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return ($json !== false) ? $json : '{}';
    }

    /**
     * @param array<string, scalar|null> $values
     */
    protected function insert(string $table, array $values): int
    {
        $columns = \array_keys($values);

        return $this->database->insert(
            'INSERT INTO `' . $table . '` (`' . \implode('`, `', $columns) . '`) VALUES (:' . \implode(', :', $columns) . ')',
            $values
        );
    }

    /**
     * @return array{line: string, tax: string, key: string}
     */
    protected function getTables(string $documentType): array
    {
        return ($documentType === 'quote')
            ? ['line' => '#__cbx_quote_line', 'tax' => '#__cbx_quote_tax_rate', 'key' => 'quote_id']
            : ['line' => '#__cbx_order_line', 'tax' => '#__cbx_order_tax_rate', 'key' => 'order_id'];
    }
}
