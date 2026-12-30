<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KText;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;

/**
 * Words of the customer's or company's name, or of the customer's e-mail address.
 */
class CustomerFilter extends QuoteListFilter
{
    public function getKey(): string
    {
        return 'customer';
    }

    public function getLabel(): string
    {
        return (string) KText::_('QUOTE_FILTER_CUSTOMER', 'Customer or company');
    }

    public function getInput(): string
    {
        return self::INPUT_TEXT;
    }

    public function getPosition(): int
    {
        return 600;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        return new QuoteListCondition(
            'c.`display_name` LIKE :customer OR c.`email` LIKE :customer2',
            ['customer' => '%' . $value . '%', 'customer2' => '%' . $value . '%']
        );
    }
}
