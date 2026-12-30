<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Makes the request forget what it read about the licence: after a check, after a key was saved, and for
 * tests. The services here keep what they read for the request; a plain statement on the `licence_*` system
 * variables or on the licence key needs forget() after it.
 */
class LicenceMemory
{
    public function __construct(
        protected LicenceVariables $variables,
        protected StoredEntitlement $stored,
        protected EntitlementAddons $entitlementAddons,
        protected AddonGrace $grace,
        protected Addons $addons,
        protected InstallationIdentity $identity,
        protected EngineAddons $engine
    ) {
    }

    /**
     * Forgets the variables, the checked token, every answer about an add-on, the identity, and what the
     * encoded engine read. That the identity changed in this request stays known (StoredEntitlement).
     */
    #[LegacyName('ConfigboxLicense::flushCache')]
    public function forget(): void
    {
        $this->variables->forget();
        $this->stored->forget();
        $this->addons->forget();
        $this->entitlementAddons->forget();
        $this->grace->forget();
        $this->identity->forget();
        $this->engine->forget();
    }
}
