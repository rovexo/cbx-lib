<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Calculations;

use Closure;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * Another calculation for a customer group than for everybody: the list a question or an answer stores as JSON.
 *
 * @phpstan-type Override array{group_id: int, calculation_id: int|null}
 */
class CalculationOverrides
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param mixed $json The stored or posted text. What is no JSON (a failed edit, an older browser, a template of the
     *                    store) holds no overrides
     *
     * @return list<Override>
     */
    public function read(mixed $json): array
    {
        $entries = \is_string($json) ? \json_decode($json, true) : null;
        $overrides = [];

        foreach (\is_array($entries) ? $entries : [] as $entry) {
            if (\is_array($entry)) {
                $overrides[] = ['group_id' => $this->toId($entry['group_id'] ?? 0), 'calculation_id' => $this->toId($entry['calculation_id'] ?? 0) ?: null];
            }
        }

        return $overrides;
    }

    /**
     * @param list<Override> $overrides
     */
    public function write(array $overrides): string
    {
        return (string) \json_encode($overrides);
    }

    /**
     * For a copied record: the overrides with the copies of their calculations.
     *
     * @param Closure(int): int $getCopy Calculation ID => ID of its copy
     */
    public function copy(mixed $json, Closure $getCopy): string
    {
        return $this->write(\array_map(
            static fn (array $override): array => ['group_id' => $override['group_id'], 'calculation_id' => ($override['calculation_id'] === null) ? null : $getCopy($override['calculation_id'])],
            $this->read($json)
        ));
    }

    /**
     * The product of a question or an answer that is being edited, read from the tables: also while the product, the
     * page or the question is not published.
     *
     * @param int $questionId An answer's question; 0 for a question, which has its page
     *
     * @return int 0 for a record that is not on a page yet
     */
    public function findProductId(int $questionId, int $pageId): int
    {
        return (int) match (true) {
            $questionId !== 0 => $this->database->getValue(
                'SELECT p.`product_id` FROM `#__cbx_questions` AS q INNER JOIN `#__cbx_pages` AS p ON p.`id` = q.`page_id` WHERE q.`id` = :id',
                ['id' => $questionId]
            ),
            $pageId !== 0 => $this->database->getValue('SELECT `product_id` FROM `#__cbx_pages` WHERE `id` = :id', ['id' => $pageId]),
            default => 0,
        };
    }

    protected function toId(mixed $value): int
    {
        return \is_scalar($value) ? (int) $value : 0;
    }
}
