<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals\Recipients;

use KenedoTimeHelper;
use Rovexo\CbxCore\Store\TimeZones\CustomerZones;
use Rovexo\CbxCore\Store\TimeZones\ZoneNames;

/**
 * The time zones of the people told about approvals, and the zone a mail's times are written in.
 *
 * While a person's mail is written, every time is in that person's zone (writeTimesIn()); afterwards times
 * are the reader's of the request again (giveBack()). The time class from before the namespaces
 * (KenedoTimeHelper) is told which zone to write in.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\Recipients\RecipientZones`.
 */
class RecipientZones
{
    public function __construct(protected ZoneNames $names, protected CustomerZones $customerZones)
    {
    }

    /**
     * @return bool Whether the text names a time zone
     */
    public function isValid(string $zone): bool
    {
        return $this->names->isValid($zone);
    }

    /**
     * @return string The zone of the customer record behind an address, else the store's
     */
    public function getForEmail(string $email): string
    {
        return $this->customerZones->getNameForEmail($email);
    }

    /**
     * Writes every time in this zone until giveBack().
     */
    public function writeTimesIn(string $zone): void
    {
        KenedoTimeHelper::setOutputTimeZoneResolver(static function () use ($zone): string {
            return $zone;
        });
    }

    /**
     * Times are written in the reader's zone again.
     */
    public function giveBack(): void
    {
        $this->customerZones->forget();
    }
}
