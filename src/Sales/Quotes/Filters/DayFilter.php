<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Quotes\Filters;

use KenedoTimeHelper;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Quotes\QuoteListCondition;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Store\TimeZones\StoreDays;

/**
 * One end of a range of days on a date and time column: "from" a day on, or "until" the end of a day. A range
 * is two of these. The days are the reader's, as the times of the list are shown in their zone.
 */
abstract class DayFilter extends QuoteListFilter
{
    /**
     * @return string The column (or expression) of the lists' query that holds the date and time, quoted
     */
    abstract protected function getColumn(): string;

    /**
     * @return bool True for the range's end ("until"): the whole of that day counts
     */
    protected function isUntil(): bool
    {
        return false;
    }

    /**
     * @return bool False for a column that holds days without a time: they are compared as they are
     */
    protected function hasTimes(): bool
    {
        return true;
    }

    public function getInput(): string
    {
        return self::INPUT_DATE;
    }

    public function getCondition(int|string $value, array $filters): ?QuoteListCondition
    {
        $days = Cbx::get(StoreDays::class);
        $zone = $this->hasTimes() ? (string) KenedoTimeHelper::getOutputTimeZoneName() : 'UTC';
        $moment = $this->isUntil() ? $days->getStartOfNext((string) $value, $zone) : $days->getStart((string) $value, $zone);

        return new QuoteListCondition(
            $this->getColumn() . ' ' . ($this->isUntil() ? '<' : '>=') . ' :' . $this->getKey(),
            [$this->getKey() => $moment]
        );
    }
}
