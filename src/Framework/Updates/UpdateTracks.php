<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Updates;

use Rovexo\CbxCore\Framework\Platform\Paths;

/**
 * The two series of update scripts an installation has: the component's own (`helpers/updates/`) and the store's
 * (`updates/` in its customization folder). Each counts for itself.
 *
 * They run in this order, the component's first to its end: a store's script may rely on everything the component's
 * scripts made, never the other way round.
 */
class UpdateTracks
{
    public const CORE = 'core';

    public const CUSTOMIZATION = 'customization';

    public function __construct(protected Paths $paths)
    {
    }

    public function getCore(): UpdateTrack
    {
        return new UpdateTrack(self::CORE, $this->paths->getComponentDir('com_configbox') . '/helpers/updates', 'latest_update_version');
    }

    public function getCustomization(): UpdateTrack
    {
        return new UpdateTrack(self::CUSTOMIZATION, $this->paths->getDirCustomization() . '/updates', 'latest_customization_update_version');
    }

    /**
     * @param string $name 'customization' for the store's series; everything else is the component's, as callers of
     *                     the old unblock command could pass anything
     */
    public function get(string $name): UpdateTrack
    {
        return ($name === self::CUSTOMIZATION) ? $this->getCustomization() : $this->getCore();
    }

    /**
     * @return list<UpdateTrack> In the order they are applied
     */
    public function getAll(): array
    {
        return [$this->getCore(), $this->getCustomization()];
    }
}
