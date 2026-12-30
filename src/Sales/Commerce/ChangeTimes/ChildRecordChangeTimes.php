<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\ChangeTimes;

use Closure;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Records hanging off a quote or an order - a line, a line's configuration, a tax rate, a payment - that are
 * stored or deleted through their models (the back office, the REST API): what they belong to gets a fresh
 * `updated_at`.
 *
 * - A line: its document (a deleted line takes its own time with it).
 * - A line's configuration: the line and its document.
 * - A tax rate: the line it is for and that line's document, or the document where it is for no line.
 * - A payment: its order.
 *
 * A table that is none of these (getOwners()) has nothing to stamp. A model of your store whose records hang
 * off a quote or an order: replace getOwners().
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\ChangeTimes\ChildRecordChangeTimes`.
 */
class ChildRecordChangeTimes
{
    public const QUOTE_LINE_CONFIG_TABLE = '#__cbx_quote_line_config';
    public const ORDER_LINE_CONFIG_TABLE = '#__cbx_order_line_config';
    public const QUOTE_TAX_RATE_TABLE = '#__cbx_quote_tax_rate';
    public const ORDER_TAX_RATE_TABLE = '#__cbx_order_tax_rate';
    public const PAYMENT_TABLE = '#__cbx_payment';

    public function __construct(protected Database $database, protected DocumentChangeTimes $changeTimes)
    {
    }

    /**
     * A record was stored: stamp what it belongs to. Called from the models' afterStore().
     *
     * @param string                      $table One of the line, line-config, tax-rate or payment tables (#__ form)
     * @param int|array<array-key, mixed> $ids
     */
    #[LegacyName('ConfigboxCommerceTouch::child')]
    public function touchOwnersOf(string $table, int|array $ids): void
    {
        ($this->beforeDelete($table, $ids))();
    }

    /**
     * Before records are deleted: what they belong to, so it can be stamped once they are gone. Called from
     * the models' delete().
     *
     * @param string                      $table One of the line, line-config, tax-rate or payment tables (#__ form)
     * @param int|array<array-key, mixed> $ids
     * @return Closure(): void Stamps the lines and documents they belonged to; call it after the delete
     */
    #[LegacyName('ConfigboxCommerceTouch::beforeChildDelete')]
    public function beforeDelete(string $table, int|array $ids): Closure
    {
        $type = $this->getDocumentType($table);
        $owners = $this->getOwners($table, $this->changeTimes->getIds($ids), $type);
        $changeTimes = $this->changeTimes;

        return static function () use ($changeTimes, $type, $owners): void {
            $changeTimes->touchLines($type, $owners['lines']);
            $changeTimes->touchDocuments($type, $owners['documents']);
        };
    }

    /**
     * @return string 'order' for the tables of an order and for a payment, 'quote' for every other table
     */
    public function getDocumentType(string $table): string
    {
        return (str_starts_with($table, DocumentChangeTimes::ORDER_TABLE) || $table === self::PAYMENT_TABLE)
            ? DocumentChangeTimes::TYPE_ORDER
            : DocumentChangeTimes::TYPE_QUOTE;
    }

    /**
     * What records belong to.
     *
     * @param list<int> $ids  The records' ids, above zero
     * @param string    $type getDocumentType() of the table
     * @return array{lines: list<int|string>, documents: list<int|string>} The lines and the documents to stamp
     */
    protected function getOwners(string $table, array $ids, string $type): array
    {
        $lines = [];
        $documents = [];

        if ($ids === []) {
            return ['lines' => $lines, 'documents' => $documents];
        }

        $name = $this->database->quoteName($table);
        $document = $this->database->quoteName($type . '_id');

        switch ($table) {
            case DocumentChangeTimes::QUOTE_LINE_TABLE:
            case DocumentChangeTimes::ORDER_LINE_TABLE:
                // A deleted line takes its own time with it; its document is what changed
                $documents = $this->known($this->database->getColumn('SELECT DISTINCT ' . $document . ' FROM ' . $name . ' WHERE `id` IN (:ids)', ['ids' => $ids]));
                break;

            case self::QUOTE_LINE_CONFIG_TABLE:
            case self::ORDER_LINE_CONFIG_TABLE:
                $lines = $this->known($this->database->getColumn('SELECT DISTINCT `line_id` FROM ' . $name . ' WHERE `id` IN (:ids)', ['ids' => $ids]));
                break;

            case self::QUOTE_TAX_RATE_TABLE:
            case self::ORDER_TAX_RATE_TABLE:
                foreach ($this->database->getRows('SELECT ' . $document . ' AS `doc_id`, `line_id` FROM ' . $name . ' WHERE `id` IN (:ids)', ['ids' => $ids]) as $row) {
                    if ((int) $row['line_id'] > 0) {
                        $lines[] = (int) $row['line_id'];
                    } else {
                        $documents[] = (int) $row['doc_id'];
                    }
                }
                break;

            case self::PAYMENT_TABLE:
                $documents = $this->known($this->database->getColumn('SELECT DISTINCT `order_id` FROM ' . $name . ' WHERE `id` IN (:ids)', ['ids' => $ids]));
                break;
        }

        return ['lines' => $lines, 'documents' => $documents];
    }

    /**
     * @param list<string|null> $values
     * @return list<string> Without what a column did not hold
     */
    protected function known(array $values): array
    {
        return array_values(array_filter($values, static fn (?string $value): bool => $value !== null));
    }
}
