<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Calculations;

use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The names of calculations, for the back office's pickers and lists. A question's form asks for them once per field
 * that takes a calculation, so they are read without the calculations themselves - and each time, so that one that was
 * made a moment ago is among them.
 *
 * A store that offers other calculations replaces this class with `CbxCustom\Configurator\Calculations\CalculationNames`.
 */
class CalculationNames
{
    public function __construct(protected Database $database)
    {
    }

    /**
     * @param int $productId 0 for the calculations of all products
     * @return array<int, string> Calculation id => name, by name
     */
    public function get(int $productId = 0): array
    {
        $names = [];

        $rows = ($productId > 0)
            ? $this->database->getRows('SELECT `id`, `name` FROM `#__cbx_calculations` WHERE `product_id` = :productId ORDER BY `name`, `id`', ['productId' => $productId])
            : $this->database->getRows('SELECT `id`, `name` FROM `#__cbx_calculations` ORDER BY `name`, `id`');

        foreach ($rows as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }

        return $names;
    }
}
