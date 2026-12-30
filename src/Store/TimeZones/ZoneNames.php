<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use DateTimeZone;
use Exception;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Which texts are the name of a time zone.
 *
 * Everything ConfigBox stores is UTC; a zone only decides how a stored time is shown. What is stored as
 * somebody's zone (a customer's, a state's, a country's, the store's default) is a name PHP knows: an IANA name
 * or UTC.
 */
class ZoneNames
{
    /** @var array<string, int>|null The names PHP knows, as keys; null until first asked */
    protected ?array $known = null;

    /**
     * @return bool A zone name PHP knows - an IANA name or UTC, written as PHP lists it. Offsets ("+02:00") are
     *              refused: they have no summer time, so a stored offset would be wrong half of the year.
     */
    #[LegacyName('ConfigboxTimeZoneHelper::isValid')]
    public function isValid(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        $this->known ??= \array_flip(DateTimeZone::listIdentifiers());

        return isset($this->known[$name]);
    }

    /**
     * @return bool Anything PHP makes a zone of - a fixed offset and an old name too (a website set to a bare
     *              "UTC+2" answers Etc/GMT-2). Only for what a host says its own zone is; nothing of it is stored.
     */
    public function isUsable(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        try {
            new DateTimeZone($name);

            return true;
        } catch (Exception) {
            return false;
        }
    }
}
