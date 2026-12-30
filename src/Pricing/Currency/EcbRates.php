<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Currency;

use KLog;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Store\Licence\DevelopmentHosts;
use Rovexo\CbxCore\Store\Licence\InstallationAddress;

/**
 * Euro exchange rates of the European Central Bank, kept in #__cbx_exchange_rate.
 *
 * The One-Stop Shop return is made in euro. A document in another currency is converted at the rate the ECB published
 * for the LAST DAY OF THE PERIOD (the quarter), or - where it published none that day - for the next day it did
 * (Art. 369h(2) Directive 2006/112/EC; rateForPeriodEnd()). The EUR 10,000 threshold counts every sale at the rate of
 * its own day (rateOn()).
 *
 * Rates are fetched from the ECB's reference rate feed (fetch(); the 90-day file, or the full history for older
 * quarters) and stored; a store enters a missing one by hand under Settings - Exchange rates (source 'manual', which a
 * fetched rate never replaces). A rate is "units of the currency per 1 EUR", as the ECB publishes it.
 *
 * Endpoint: env CBX_ECB_RATES_URL, else system var `ecb_rates_url`, else the ECB's own feed.
 */
class EcbRates
{
    public const FEED_90_DAYS = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';
    public const FEED_HISTORY = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml';

    public const SOURCE_ECB = 'ecb';
    public const SOURCE_MANUAL = 'manual';

    /** @var array<string, float|null> The rate on a day, by currency and day */
    protected array $ratesOn = [];

    /** @var array<string, ExchangeRate|null> The latest rate, by currency and day */
    protected array $latest = [];

    public function __construct(
        protected SystemVariables $systemVariables,
        protected Database $database,
        protected DevelopmentHosts $developmentHosts,
        protected InstallationAddress $installationAddress
    ) {
    }

    /**
     * The rate of a currency published on a day, else the last one before it (up to two weeks back).
     *
     * @param string $currency ISO 4217
     * @param string $date Y-m-d
     * @return float|null Units per EUR; 1.0 for EUR; null when none is known
     */
    #[LegacyName('ConfigboxEcbRates::rateOn')]
    public function rateOn(string $currency, string $date): ?float
    {
        $currency = strtoupper($currency);
        if ($currency === 'EUR' || $currency === '') {
            return 1.0;
        }

        $date = substr($date, 0, 10);
        $key = $currency . '|' . $date;

        if (!array_key_exists($key, $this->ratesOn)) {
            $rate = $this->database->getValue(
                "SELECT `rate` FROM `#__cbx_exchange_rate` WHERE `currency` = :currency AND `rate_date` <= :date AND `rate_date` >= :since
                ORDER BY `rate_date` DESC, (`source` = 'manual') DESC LIMIT 1",
                ['currency' => $currency, 'date' => $date, 'since' => $this->shiftDay($date, -14)]
            );
            $this->ratesOn[$key] = (is_numeric($rate) && (float) $rate > 0) ? (float) $rate : null;
        }

        return $this->ratesOn[$key];
    }

    /**
     * The rate a One-Stop Shop return takes for a period: published on its last day, else the next publication.
     * Fetches from the ECB once when it is not stored yet.
     *
     * @param string $periodEnd Y-m-d, the last day of the quarter
     * @return ExchangeRate|null For EUR rate 1
     */
    #[LegacyName('ConfigboxEcbRates::rateForPeriodEnd')]
    public function rateForPeriodEnd(string $currency, string $periodEnd): ?ExchangeRate
    {
        $currency = strtoupper($currency);
        if ($currency === 'EUR' || $currency === '') {
            return new ExchangeRate(1.0, $periodEnd, '');
        }

        $rate = $this->findOnOrAfter($currency, $periodEnd);

        if ($rate === null && $periodEnd < gmdate('Y-m-d')) {
            $this->fetch($periodEnd < gmdate('Y-m-d', time() - 85 * 86400));
            $rate = $this->findOnOrAfter($currency, $periodEnd);
        }

        return $rate;
    }

    /**
     * The latest rate of a currency known on a day - what a return that is not final yet converts with while the rate of
     * its period's last day is not published (ConfigboxTaxReport::ossReport() marks those figures "provisional").
     * A rate entered by hand wins over a fetched one of the same day.
     *
     * @param string $currency ISO 4217
     * @param string $notAfter Y-m-d, the latest day to take a rate of ('' for today)
     * @return ExchangeRate|null For EUR rate 1; null when no rate of the currency is stored at all
     */
    #[LegacyName('ConfigboxEcbRates::latestRate')]
    public function latestRate(string $currency, string $notAfter = ''): ?ExchangeRate
    {
        $currency = strtoupper($currency);
        $notAfter = ($notAfter === '') ? gmdate('Y-m-d') : substr($notAfter, 0, 10);

        if ($currency === 'EUR' || $currency === '') {
            return new ExchangeRate(1.0, $notAfter, '');
        }

        $key = $currency . '|' . $notAfter;

        if (!array_key_exists($key, $this->latest)) {
            $this->latest[$key] = $this->toRate(Row::of($this->database->getRow(
                "SELECT `rate`, `rate_date`, `source` FROM `#__cbx_exchange_rate` WHERE `currency` = :currency AND `rate_date` <= :date AND `rate` > 0
                ORDER BY `rate_date` DESC, (`source` = 'manual') DESC LIMIT 1",
                ['currency' => $currency, 'date' => $notAfter]
            )));
        }

        return $this->latest[$key];
    }

    /**
     * An amount in euro.
     *
     * @param float $rate Units per EUR
     */
    #[LegacyName('ConfigboxEcbRates::toEur')]
    public function toEur(float $amount, string $currency, float $rate): float
    {
        if (strtoupper($currency) === 'EUR' || $rate <= 0) {
            return round($amount, 2);
        }

        return round($amount / $rate, 2);
    }

    /**
     * Stores a rate entered by hand (it wins over a fetched one of the same day).
     *
     * @param float $rate Units per EUR
     */
    #[LegacyName('ConfigboxEcbRates::setManual')]
    public function setManual(string $currency, string $date, float $rate): void
    {
        $this->store(strtoupper($currency), substr($date, 0, 10), $rate, self::SOURCE_MANUAL);
    }

    /**
     * Reads the ECB's feed and stores the rates it lists. Never throws - a feed that does not answer leaves the stored
     * rates as they are.
     *
     * @param bool $fullHistory The whole history since 1999 (large) instead of the last 90 days
     * @return int|false The number of rates stored, false when the feed could not be read
     */
    #[LegacyName('ConfigboxEcbRates::fetch')]
    public function fetch(bool $fullHistory = false): int|false
    {
        $url = $this->getFeedUrl($fullHistory);
        $xml = $this->download($url);

        if ($xml === false || $xml === '') {
            KLog::log('ECB exchange rates could not be read from ' . $url, 'warning');
            return false;
        }

        $rates = $this->parseFeed($xml);

        if ($rates === null) {
            KLog::log('ECB exchange rates: the feed at ' . $url . ' is no XML the shop understands', 'warning');
            return false;
        }

        foreach ($rates as $rate) {
            $this->store($rate['currency'], $rate['date'], $rate['rate'], self::SOURCE_ECB);
        }

        $this->forget();

        return count($rates);
    }

    #[LegacyName('ConfigboxEcbRates::getFeedUrl')]
    public function getFeedUrl(bool $fullHistory = false): string
    {
        $url = getenv('CBX_ECB_RATES_URL');

        if (!is_string($url) || $url === '') {
            $url = $this->systemVariables->get('ecb_rates_url') ?? '';
        }

        if ($url !== '') {
            return $url;
        }

        return $fullHistory ? self::FEED_HISTORY : self::FEED_90_DAYS;
    }

    /**
     * Drops what this request has read already.
     */
    public function forget(): void
    {
        $this->ratesOn = [];
        $this->latest = [];
    }

    /**
     * The rates a feed lists.
     *
     * @return list<array{currency: string, date: string, rate: float}>|null Null when the text is no XML
     */
    public function parseFeed(string $xml): ?array
    {
        $before = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_use_internal_errors($before);

        if ($doc === false) {
            return null;
        }

        $doc->registerXPathNamespace('e', 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref');
        $days = $doc->xpath('//e:Cube[@time]');
        $rates = [];

        foreach (is_array($days) ? $days : [] as $day) {
            $date = (string) $day['time'];
            foreach ($day->children() as $cube) {
                $currency = (string) $cube['currency'];
                $rate = (float) $cube['rate'];
                if ($currency !== '' && $rate > 0) {
                    $rates[] = ['currency' => $currency, 'date' => $date, 'rate' => $rate];
                }
            }
        }

        return $rates;
    }

    protected function findOnOrAfter(string $currency, string $date): ?ExchangeRate
    {
        return $this->toRate(Row::of($this->database->getRow(
            "SELECT `rate`, `rate_date`, `source` FROM `#__cbx_exchange_rate` WHERE `currency` = :currency AND `rate_date` >= :date AND `rate_date` <= :until
            ORDER BY `rate_date` ASC, (`source` = 'manual') DESC LIMIT 1",
            ['currency' => $currency, 'date' => $date, 'until' => $this->shiftDay($date, 10)]
        )));
    }

    protected function toRate(?Row $row): ?ExchangeRate
    {
        return ($row === null) ? null : new ExchangeRate($row->float('rate'), $row->string('rate_date'), $row->string('source'));
    }

    /**
     * @param string $date Y-m-d
     * @return string Y-m-d, so many days later (earlier when negative)
     */
    protected function shiftDay(string $date, int $days): string
    {
        return gmdate('Y-m-d', (int) strtotime($date . ' 12:00:00 UTC') + $days * 86400);
    }

    protected function store(string $currency, string $date, float $rate, string $source): void
    {
        // A fetched rate never replaces one entered by hand
        $onDuplicate = ($source === self::SOURCE_ECB)
            ? "`rate` = IF(`source` = 'manual', `rate`, VALUES(`rate`))"
            : '`rate` = VALUES(`rate`), `source` = VALUES(`source`)';

        $this->database->run(
            'INSERT INTO `#__cbx_exchange_rate` (`currency`, `rate_date`, `rate`, `source`, `created_at`) VALUES (:currency, :date, :rate, :source, :now)
            ON DUPLICATE KEY UPDATE ' . $onDuplicate,
            ['currency' => $currency, 'date' => $date, 'rate' => $rate, 'source' => $source, 'now' => gmdate('Y-m-d H:i:s')]
        );

        $this->forget();
    }

    /**
     * @return string|false The feed's text, false when it could not be read
     */
    protected function download(string $url): string|false
    {
        if (strncmp($url, 'file://', 7) === 0) {
            return @file_get_contents($url);
        }

        if (!function_exists('curl_init')) {
            return false;
        }

        $handle = curl_init($url);

        if ($handle === false) {
            return false;
        }

        $mayUseHttp = $this->developmentHosts->isDevelopmentHost($this->installationAddress->getSiteHost());

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | ($mayUseHttp ? CURLPROTO_HTTP : 0),
        ]);
        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

        return (is_string($raw) && $status >= 200 && $status < 300) ? $raw : false;
    }
}
