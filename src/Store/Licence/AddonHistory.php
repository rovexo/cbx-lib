<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Add-ons that end and come back (spec §6): when each stopped being licensed (for the 90-day export and the
 * "preview ended" notice), which were ever licensed, and the offer to fill in the materials of the orders placed
 * while the bill of materials was off (decision D7). Data is never deleted when an add-on ends.
 */
class AddonHistory
{
    /** How long after an add-on ended its data can be downloaded, in days (D5) */
    public const EXPORT_DAYS = 90;

    public function __construct(
        protected LicenceVariables $variables,
        protected Addons $addons,
        protected EntitlementAddons $entitlementAddons,
        protected LicenceClock $clock
    ) {
    }

    /**
     * After a successful check: remembers when each add-on stopped being licensed and offers the BOM backfill
     * once when the bill of materials comes back.
     */
    public function noteChanges(): void
    {
        $ended = $this->getEnded();
        $changed = false;

        foreach (Addons::ALL as $addon) {
            $licensed = $this->addons->has($addon);

            if ($licensed && isset($ended[$addon])) {
                // Back. The bill of materials offers to fill in what orders missed meanwhile
                $at = Claims::at($ended, $addon, 'at');

                if ($addon === Addons::BOM && !empty($at)) {
                    $this->variables->set(LicenceVariables::BOM_BACKFILL, (string) Claims::int($at));
                }

                unset($ended[$addon]);
                $changed = true;
            } elseif (!$licensed && !isset($ended[$addon]) && $this->wasEverLicensed($addon)) {
                $listed = $this->entitlementAddons->getListed($addon);
                $ended[$addon] = [
                    'at' => $this->clock->now(),
                    'source' => ($listed !== null) ? $listed['source'] : '',
                ];
                $changed = true;
            }
        }

        // Remembered as licensed, so an add-on that never was does not "end"
        $seen = Claims::decode($this->variables->get(LicenceVariables::SEEN));

        foreach (Addons::ALL as $addon) {
            if ($this->addons->has($addon) && empty($seen[$addon])) {
                $listed = $this->entitlementAddons->getListed($addon);
                $seen[$addon] = ($listed !== null) ? $listed['source'] : 'ordered';
                $this->variables->set(LicenceVariables::SEEN, (string) \json_encode($seen));
            }
        }

        if ($changed) {
            $this->variables->set(LicenceVariables::ENDED, (string) \json_encode($ended));
        }
    }

    /**
     * @return bool Whether the add-on was licensed at a successful check, at any time
     */
    public function wasEverLicensed(string $addon): bool
    {
        return !empty(Claims::decode($this->variables->get(LicenceVariables::SEEN))[$addon]);
    }

    /**
     * Whether this store has the add-on in its licence history and it did not end: it was licensed at a
     * successful check, and no later successful check found it gone. For visitor pages that must tell "this
     * store does not offer it" from "not available right now" (Addons::has() is false either way).
     */
    #[LegacyName('ConfigboxLicense::hadAddon')]
    public function had(string $addon): bool
    {
        return $this->wasEverLicensed($addon) && !isset($this->getEnded()[$addon]);
    }

    /**
     * Add-ons that ended, with when.
     *
     * @return array<array-key, mixed> addon => {at: int, source: string}, as it is stored
     */
    #[LegacyName('ConfigboxLicense::getEndedAddons')]
    public function getEnded(): array
    {
        return Claims::decode($this->variables->get(LicenceVariables::ENDED));
    }

    /**
     * @return bool Whether the data of an add-on may be downloaded: while it is licensed, and for EXPORT_DAYS
     *              after it ended (D5)
     */
    #[LegacyName('ConfigboxLicense::mayExport')]
    public function mayExport(string $addon): bool
    {
        if ($this->addons->has($addon)) {
            return true;
        }

        $ended = $this->getEnded();

        return isset($ended[$addon]) && ($this->clock->now() - Claims::int(Claims::at($ended, $addon, 'at'))) <= self::EXPORT_DAYS * 86400;
    }
}
