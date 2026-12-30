<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Links;

use CbSettings;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;

/**
 * What the store decided about links to a configuration (Settings, Configurator): whether the address bar follows
 * the selections, which buttons customers get, and how long a short link works.
 *
 * A switch that was never stored counts as on: the feature is on in a store that never opened its settings.
 */
class LinkSettings
{
    /** How many days a short link works where the store names no number */
    public const DEFAULT_DAYS = 28;

    /** The short links' table */
    public const TABLE = '#__cbx_configuration_links';

    public function __construct(protected SchemaReader $schema)
    {
    }

    /**
     * @return bool Whether the address bar follows the selections
     */
    #[LegacyName('ConfigboxConfigurationLinks::isInUrl')]
    public function isInUrl(): bool
    {
        return $this->isOn('configuration_link_in_url');
    }

    /**
     * @return bool Whether customers get the button for the full link
     */
    #[LegacyName('ConfigboxConfigurationLinks::hasLinkButton')]
    public function hasLinkButton(): bool
    {
        return $this->isOn('configuration_link_button');
    }

    /**
     * @return bool Whether the store uses full links at all: in the address bar or behind the button
     */
    public function hasFullLinks(): bool
    {
        return $this->isInUrl() || $this->hasLinkButton();
    }

    /**
     * @return bool Whether short links can be made. Links made before still work when this is off
     */
    #[LegacyName('ConfigboxConfigurationLinks::hasShortLinks')]
    public function hasShortLinks(): bool
    {
        return $this->isOn('configuration_short_links') && $this->hasShortLinkTable();
    }

    /**
     * Whether the short links' table is there: it is not while an update waits to run, and a page must not fail
     * for that.
     */
    public function hasShortLinkTable(): bool
    {
        return (bool) $this->schema->hasTable(self::TABLE);
    }

    /**
     * @return int How many days a short link works
     */
    #[LegacyName('ConfigboxConfigurationLinks::getShortLinkDays')]
    public function getShortLinkDays(): int
    {
        $days = $this->read('configuration_short_link_days');
        $days = \is_scalar($days) ? (int) $days : 0;

        return ($days > 0) ? $days : self::DEFAULT_DAYS;
    }

    /**
     * How long the cleanup leaves an uploaded file alone that no configuration names: a full link may name it,
     * and nothing on the server knows the full links.
     *
     * @param int $default The time the cleanup waits anyway, in seconds
     * @return int Seconds
     */
    #[LegacyName('ConfigboxConfigurationLinks::getUploadGraceSeconds')]
    public function getUploadGraceSeconds(int $default): int
    {
        if (!$this->hasFullLinks()) {
            return $default;
        }

        return \max($default, $this->getShortLinkDays() * 86400);
    }

    /**
     * @return bool False only for a switch the store turned off
     */
    protected function isOn(string $setting): bool
    {
        $value = $this->read($setting);

        return !\is_scalar($value) || (string) $value !== '0';
    }

    protected function read(string $setting): mixed
    {
        return CbSettings::getInstance()->get($setting);
    }
}
