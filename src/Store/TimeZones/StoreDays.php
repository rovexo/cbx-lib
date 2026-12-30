<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * The days of the store: which one it is, and which stored times belong to one.
 *
 * Every time is stored in UTC, but a day is the store's: a tax period, the day a rate changes, a deadline. In Vienna
 * the first of January begins at 23:00 UTC of the 31st of December. Whoever compares a stored time with a day asks
 * here for the day's first and last moment, or for the day of the moment.
 *
 * A list that a person filters by day means the reader's days: name their zone (KenedoTimeHelper::getOutputTimeZoneName()).
 */
class StoreDays
{
    protected const TIME = 'Y-m-d H:i:s';

    public function __construct(protected StoreZone $storeZone)
    {
    }

    /**
     * @return string Y-m-d
     */
    public function today(): string
    {
        return $this->getToday()->format('Y-m-d');
    }

    /**
     * @param int $days 30 for the day in thirty days, -30 for the one thirty days ago
     * @return string Y-m-d
     */
    public function todayPlus(int $days): string
    {
        return $this->getToday()->modify(($days < 0 ? '-' : '+') . \abs($days) . ' days')->format('Y-m-d');
    }

    /**
     * @param string $day Y-m-d (what follows the day is cut off)
     * @param string|null $zone null for the store's
     * @return string The day's first moment in UTC, as times are stored: Y-m-d H:i:s
     */
    public function getStart(string $day, ?string $zone = null): string
    {
        return $this->getFirstMoment($day, 0, $zone)->format(self::TIME);
    }

    /**
     * @param string $day Y-m-d (what follows the day is cut off)
     * @param string|null $zone null for the store's
     * @return string The first moment of the day after, in UTC: a time before it is still of the day
     */
    public function getStartOfNext(string $day, ?string $zone = null): string
    {
        return $this->getFirstMoment($day, 1, $zone)->format(self::TIME);
    }

    /**
     * @param string $day Y-m-d (what follows the day is cut off)
     * @param string|null $zone null for the store's
     * @return string The day's last second in UTC
     */
    public function getEnd(string $day, ?string $zone = null): string
    {
        return $this->getFirstMoment($day, 1, $zone)->modify('-1 second')->format(self::TIME);
    }

    /**
     * @param string $moment A stored time (UTC)
     * @param string|null $zone null for the store's
     * @return string The day it belongs to, Y-m-d. What is no time comes back cut to its first ten characters
     */
    public function getDayOf(string $moment, ?string $zone = null): string
    {
        // PHP would read an empty text as now
        if (\trim($moment) === '') {
            return '';
        }

        try {
            $time = new DateTimeImmutable($moment, new DateTimeZone('UTC'));
        } catch (Exception) {
            return \substr($moment, 0, 10);
        }

        return $time->setTimezone($this->getZone($zone))->format('Y-m-d');
    }

    /**
     * @return int The current time as a Unix timestamp
     */
    protected function getTimestamp(): int
    {
        return \time();
    }

    protected function getToday(): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . $this->getTimestamp()))->setTimezone($this->getZone(null));
    }

    /**
     * @param int $later How many days after the day
     */
    protected function getFirstMoment(string $day, int $later, ?string $zone): DateTimeImmutable
    {
        // What is no day (2026-13-45) counts as the first there is, and nothing is of it; the 31st of February is the 3rd of March, as for PHP
        [$year, $month, $date, $later] = \preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $day, $m) && \strtotime($m[0]) !== false
            ? [(int) $m[1], (int) $m[2], (int) $m[3], $later]
            : [1970, 1, 1, 0];

        // Built from its parts: where clocks change at midnight the day begins at the first moment there is
        return (new DateTimeImmutable('now', $this->getZone($zone)))
            ->setDate($year, $month, $date + $later)
            ->setTime(0, 0)
            ->setTimezone(new DateTimeZone('UTC'));
    }

    protected function getZone(?string $name): DateTimeZone
    {
        try {
            return new DateTimeZone($name ?? $this->storeZone->getName());
        } catch (Exception) {
            return new DateTimeZone('UTC');
        }
    }
}
