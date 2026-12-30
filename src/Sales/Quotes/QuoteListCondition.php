<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes;

use InvalidArgumentException;

/**
 * What a filter of the quote lists adds to the lists' query: a piece of SQL for the WHERE, and the values of
 * its placeholders. A value never goes into the SQL text - QuoteList binds it (the storefront list) or
 * escapes it (the back office's list).
 *
 *     new QuoteListCondition('q.`currency` = :currency', ['currency' => $value])
 *
 * The tables are those of QuoteList::FROM: `q` the quote, `c` the customer, `sp` the sales partner, `m` the
 * regional sales manager. Anything else is a subquery: q.`id` IN (SELECT ...).
 *
 * @see docs/customization/com_configbox_back_office_documents.md
 */
class QuoteListCondition
{
    /** @var array<string, int|float|string> Placeholder name (without the colon) => value */
    public array $params = [];

    /**
     * @param string $sql Without AND in front; an OR in it is put in brackets by the list
     * @param array<array-key, mixed> $params Placeholder name => a number or a text (true and false count as 1 and 0)
     * @throws InvalidArgumentException For a placeholder name that is none, or a value that is a list, an object or NULL
     */
    public function __construct(public string $sql, array $params = [])
    {
        foreach ($params as $name => $value) {
            if (!\is_string($name) || !\preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
                throw new InvalidArgumentException('A condition of a quote list filter names its placeholders: "' . $name . '" is no name (letters, digits, _).');
            }

            if (\is_bool($value)) {
                $value = (int) $value;
            }

            if (!\is_int($value) && !\is_float($value) && !\is_string($value)) {
                throw new InvalidArgumentException('The value of :' . $name . ' in a condition of a quote list filter has to be a number or a text, it is ' . \get_debug_type($value) . '.');
            }

            $this->params[$name] = $value;
        }
    }
}
