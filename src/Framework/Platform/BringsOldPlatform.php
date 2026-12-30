<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use InterfaceKenedoPlatform;

/**
 * A host that still has a platform class from before the contracts (`KenedoPlatformJoomla` and its siblings):
 * what the host's services do not cover, that object answers. A host without one gets the component's
 * OldPlatform, which passes every old call on to the contracts.
 *
 * On its way out of the old class a host moves one contract after the other: its platform class extends
 * OldPlatform, a method that is deleted there is answered by the contract from then on.
 */
interface BringsOldPlatform extends Host
{
    public function getOldPlatform(): InterfaceKenedoPlatform;
}
