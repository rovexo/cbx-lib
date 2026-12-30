<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The time the licence goes by: the second of now, and the day in UTC (one check per UTC day; an add-on's dates
 * are UTC days).
 *
 * Tests and the comparison put a clock that stands still in its place. A store replaces this class with
 * `CbxCustom\Store\Licence\LicenceClock`.
 */
class LicenceClock
{
    public function now(): int
    {
        return \time();
    }

    /**
     * @return string Today in UTC, Y-m-d
     */
    #[LegacyName('ConfigboxLicense::today')]
    public function today(): string
    {
        return \gmdate('Y-m-d', $this->now());
    }

    /**
     * Days from today (UTC) to a date, the date itself counting: ending today = 0.
     *
     * @param string $date Y-m-d
     * @return int 0 for what is no date
     */
    #[LegacyName('ConfigboxLicense::daysUntil')]
    public function daysUntil(string $date): int
    {
        $end = \strtotime($date . ' 00:00:00 UTC');
        $today = \strtotime($this->today() . ' 00:00:00 UTC');

        return ($end === false || $today === false) ? 0 : (int) \round(($end - $today) / 86400);
    }
}
