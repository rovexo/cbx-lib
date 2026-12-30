<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\TimeZones;

use CbSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostSettings;

/**
 * The store's default time zone: what a time is shown in when nothing about the reader decides it, and for
 * e-mails to the store and to people without an account.
 */
class StoreZone
{
    /** The setting (Settings, Time zones) */
    public const SETTING = 'timezone_default';

    public function __construct(protected HostSettings $host, protected ZoneNames $names)
    {
    }

    /**
     * The setting - or, when that is empty or no zone, the website's zone, and UTC for a website that names none
     * PHP can use.
     */
    #[LegacyName('ConfigboxTimeZoneHelper::getStoreZoneName')]
    public function getName(): string
    {
        $setting = $this->getSetting();

        if ($this->names->isValid($setting)) {
            return $setting;
        }

        // The host's answer may also be a fixed-offset Etc/GMT±N (WordPress set to a bare "UTC+2")
        $site = $this->host->getSiteTimezoneName();

        return $this->names->isUsable($site) ? $site : 'UTC';
    }

    /**
     * @return string What the setting holds, '' for none
     */
    protected function getSetting(): string
    {
        $value = CbSettings::getInstance()->get(self::SETTING);

        return \is_scalar($value) ? (string) $value : '';
    }
}
