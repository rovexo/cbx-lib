<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\ChangeTimes;

use KenedoTimeHelper;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * THE one place that keeps `updated_at` of quotes, orders and their lines current. Every write path that
 * changes an existing quote, order or line calls one of these after its write. Inserts set `updated_at`
 * together with `created_at`; after that, a change goes through here.
 *
 * - A line's change is its document's change too: touchQuoteLines() and touchOrderLines() stamp the lines AND
 *   their quote or order in one statement, with the same time. The other lines keep theirs.
 * - A change to the document itself (status, approval, prices released, reference, cost centre, addresses,
 *   payment, paid flag, conversion) stamps only the document.
 * - Records hanging off a document (line configuration, tax rates, payments) stamp what they belong to:
 *   ChildRecordChangeTimes.
 *
 * Times are UTC, written by PHP like `created_at` - not by MySQL, whose session time zone is the server's.
 * That is also why this is not an `ON UPDATE CURRENT_TIMESTAMP` column: it would write the server's local time
 * next to a UTC `created_at`, and it would move the times of seeded sample data and of every migration that
 * touches the rows.
 *
 * What it is for: "changed since" questions (the REST API, syncs, webhooks).
 *
 * An id is a whole number above zero, or a text that starts with one; anything else in a list is passed over.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\ChangeTimes\DocumentChangeTimes`.
 */
class DocumentChangeTimes
{
    public const TYPE_QUOTE = 'quote';
    public const TYPE_ORDER = 'order';

    public const QUOTE_TABLE = '#__cbx_quote';
    public const ORDER_TABLE = '#__cbx_order';
    public const QUOTE_LINE_TABLE = '#__cbx_quote_line';
    public const ORDER_LINE_TABLE = '#__cbx_order_line';

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return string UTC, Y-m-d H:i:s - the value every touch writes
     */
    #[LegacyName('ConfigboxCommerceTouch::now')]
    public function now(): string
    {
        return (string) KenedoTimeHelper::getFormattedOnly('now', 'datetime');
    }

    /**
     * A quote changed (not one of its lines: touchQuoteLines() for those).
     *
     * @param int|array<array-key, mixed> $quoteIds
     */
    #[LegacyName('ConfigboxCommerceTouch::quote')]
    public function touchQuotes(int|array $quoteIds): void
    {
        $this->stamp(self::QUOTE_TABLE, $quoteIds);
    }

    /**
     * An order changed (status, payment, paid flag, store approval, ...).
     *
     * @param int|array<array-key, mixed> $orderIds
     */
    #[LegacyName('ConfigboxCommerceTouch::order')]
    public function touchOrders(int|array $orderIds): void
    {
        $this->stamp(self::ORDER_TABLE, $orderIds);
    }

    /**
     * Quote lines changed (quantity, price, override, customer price, configuration, tax): the lines and their
     * quote get the same fresh time.
     *
     * @param int|array<array-key, mixed> $lineIds
     */
    #[LegacyName('ConfigboxCommerceTouch::quoteLine')]
    public function touchQuoteLines(int|array $lineIds): void
    {
        $this->stampLines(self::QUOTE_LINE_TABLE, 'quote_id', self::QUOTE_TABLE, $lineIds);
    }

    /**
     * Order lines changed: the lines and their order get the same fresh time.
     *
     * @param int|array<array-key, mixed> $lineIds
     */
    #[LegacyName('ConfigboxCommerceTouch::orderLine')]
    public function touchOrderLines(int|array $lineIds): void
    {
        $this->stampLines(self::ORDER_LINE_TABLE, 'order_id', self::ORDER_TABLE, $lineIds);
    }

    /**
     * By document type, for code that handles quotes and orders alike.
     *
     * @param string                      $type 'order'; anything else is a quote
     * @param int|array<array-key, mixed> $ids
     */
    #[LegacyName('ConfigboxCommerceTouch::document')]
    public function touchDocuments(string $type, int|array $ids): void
    {
        if ($type === self::TYPE_ORDER) {
            $this->touchOrders($ids);
        } else {
            $this->touchQuotes($ids);
        }
    }

    /**
     * By document type, for code that handles quote and order lines alike.
     *
     * @param string                      $type 'order'; anything else is a quote
     * @param int|array<array-key, mixed> $lineIds
     */
    #[LegacyName('ConfigboxCommerceTouch::line')]
    public function touchLines(string $type, int|array $lineIds): void
    {
        if ($type === self::TYPE_ORDER) {
            $this->touchOrderLines($lineIds);
        } else {
            $this->touchQuoteLines($lineIds);
        }
    }

    /**
     * @param int|array<array-key, mixed> $ids
     * @return list<int> The ids above zero, each once, in the order they came
     */
    public function getIds(int|array $ids): array
    {
        $out = [];

        foreach ((array) $ids as $id) {
            // A list or an object in the list is no id
            if (!\is_scalar($id)) {
                continue;
            }

            $id = (int) $id;

            if ($id > 0) {
                $out[$id] = $id;
            }
        }

        return array_values($out);
    }

    /**
     * @param int|array<array-key, mixed> $ids
     */
    protected function stamp(string $table, int|array $ids): void
    {
        $ids = $this->getIds($ids);

        if ($ids === []) {
            return;
        }

        $this->database->run(
            'UPDATE ' . $this->database->quoteName($table) . ' SET `updated_at` = :now WHERE `id` IN (:ids)',
            ['now' => $this->now(), 'ids' => $ids]
        );
    }

    /**
     * @param int|array<array-key, mixed> $lineIds
     */
    protected function stampLines(string $lineTable, string $documentColumn, string $documentTable, int|array $lineIds): void
    {
        $lineIds = $this->getIds($lineIds);

        if ($lineIds === []) {
            return;
        }

        $now = $this->now();

        $this->database->run(
            'UPDATE ' . $this->database->quoteName($lineTable) . ' AS l INNER JOIN ' . $this->database->quoteName($documentTable) . ' AS d ON d.`id` = l.' . $this->database->quoteName($documentColumn)
            . ' SET l.`updated_at` = :now, d.`updated_at` = :now2 WHERE l.`id` IN (:ids)',
            ['now' => $now, 'now2' => $now, 'ids' => $lineIds]
        );
    }
}
