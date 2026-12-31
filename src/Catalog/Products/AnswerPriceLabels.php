<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Products;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * The word beside an answer's one-time price on the configurator page ("€ 24.00 Price").
 */
class AnswerPriceLabels
{
    /**
     * @param object $product The product's record as ProductDisplayData leaves it
     * @param bool $hasRecurring Whether one of the question's answers has a recurring price beside it
     * @return string The product's label for its price. The standard one only where a recurring price has to be told apart from it: '' elsewhere
     */
    public function getRegular(object $product, bool $hasRecurring): string
    {
        $row = new Row(\get_object_vars($product));

        // Mind the case: `pricelabel` is what the store entered, `priceLabel` the text to show
        if ($row->string('pricelabel') === '' && !$hasRecurring) {
            return '';
        }

        return $row->string('priceLabel');
    }
}
