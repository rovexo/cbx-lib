<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use Rovexo\CbxCore\Framework\Data\Row;

/**
 * One currency of the store, with real types.
 *
 * The database and the cache give a currency as a plain record whose numbers are strings. That
 * record stays what the code from before the namespaces works with and what goes out in API
 * responses; it is kept here as `$record` so that nothing about either changes.
 */
class Currency
{
    /**
     * @param float $rate What one unit of the base currency is in this one
     * @param object $record The record this was made from
     */
    public function __construct(
        public readonly int $id,
        public readonly string $code,
        public readonly string $symbol,
        public readonly float $rate,
        public readonly bool $isBase,
        public readonly bool $isDefault,
        public readonly bool $isEnabled,
        public readonly object $record
    ) {
    }

    public static function fromRecord(object $record): self
    {
        $row = new Row(get_object_vars($record));

        return new self(
            $row->int('id'),
            $row->string('code'),
            $row->string('symbol'),
            $row->float('multiplicator', 1.0),
            $row->bool('base'),
            $row->bool('default'),
            $row->bool('published', true),
            $record
        );
    }

    /**
     * @return string The currency's name in the current language; the cache fills it in per language
     */
    public function getTitle(): string
    {
        return (new Row(get_object_vars($this->record)))->string('title');
    }
}
