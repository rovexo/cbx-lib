<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use DateTime;
use DateTimeZone;
use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\TimeZones\StoreZone;

/**
 * The clock of the recommendations: the moment a change is stored with, and which day it is for a deadline.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationTimes`.
 */
class RecommendationTimes
{
    public function __construct(protected StoreZone $storeZone)
    {
    }

    /**
     * @return string Now in UTC, as the tables keep times: Y-m-d H:i:s
     */
    public function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * @return string Today in the store's time zone, Y-m-d: a deadline is a day of the store
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::today')]
    public function today(): string
    {
        try {
            $now = new DateTime('now', new DateTimeZone($this->getStoreZoneName()));
        } catch (Exception) {
            $now = new DateTime('now');
        }

        return $now->format('Y-m-d');
    }

    protected function getStoreZoneName(): string
    {
        return $this->storeZone->getName();
    }
}
