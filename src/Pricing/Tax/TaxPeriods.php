<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use DateTime;
use DateTimeZone;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The periods of the VAT returns: the quarters of the One-Stop Shop return, the quarters or months of an EC Sales
 * List. Calendar arithmetic only, free of the server's time zone.
 */
class TaxPeriods
{
    /**
     * @param int $quarter 1-4; anything below is the first quarter, anything above the fourth
     * @return array{0: string, 1: string} The first and the last day (Y-m-d)
     */
    #[LegacyName('ConfigboxTaxReport::quarterBounds')]
    public function getQuarterBounds(int $year, int $quarter): array
    {
        $quarter = max(1, min(4, $quarter));
        $startMonth = ($quarter - 1) * 3 + 1;

        return [sprintf('%04d-%02d-01', $year, $startMonth), $this->getLastDayOf($year, $startMonth + 2)];
    }

    /**
     * The period of an EC Sales List: a quarter (Q1-Q4) or a month (1-12).
     *
     * @param string|int $period 'Q1'..'Q4' or 1..12; anything else is taken as a month, January for none
     * @return array{0: string, 1: string} The first and the last day (Y-m-d)
     */
    #[LegacyName('ConfigboxTaxReport::periodBounds')]
    public function getPeriodBounds(int $year, string|int $period): array
    {
        if (is_string($period) && preg_match('/^Q([1-4])$/i', $period, $match)) {
            return $this->getQuarterBounds($year, (int) $match[1]);
        }

        $month = max(1, min(12, (int) $period));

        return [sprintf('%04d-%02d-01', $year, $month), $this->getLastDayOf($year, $month)];
    }

    /**
     * The quarter a day is in.
     *
     * @param string $date Y-m-d (what follows the day is not looked at)
     * @return string e.g. 2026-Q3
     */
    #[LegacyName('ConfigboxTaxReport::quarterOf')]
    public function getQuarterOf(string $date): string
    {
        return substr($date, 0, 4) . '-Q' . (int) ceil((int) substr($date, 5, 2) / 3);
    }

    /**
     * @return string Y-m-d, the last day of a month
     */
    protected function getLastDayOf(int $year, int $month): string
    {
        $day = new DateTime(sprintf('%04d-%02d-01', $year, $month), new DateTimeZone('UTC'));

        return $day->format('Y-m-t');
    }
}
