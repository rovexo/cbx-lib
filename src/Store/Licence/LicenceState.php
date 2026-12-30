<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Where the licence stands, for the screens and the notices: the state as one word, whether a key was ever
 * checked, whether the check is failing, the role of this address, and whether the catalog is locked.
 */
class LicenceState
{
    /** From how many days before an end the ending notices show */
    public const ENDING_NOTICE_DAYS = 30;

    public function __construct(
        protected LicenceServer $server,
        protected StoredEntitlement $stored,
        protected LicenceVariables $variables,
        protected EntitlementAddons $entitlementAddons,
        protected LicenceClock $clock,
        protected InstallationIdentity $identity,
        protected InstallationAddress $address,
        protected DevelopmentHosts $developmentHosts
    ) {
    }

    /**
     * @return string not_live | unchecked | active | expiring | expired_grace | expired | suspended
     *                | check_failing | domain_not_licensed | key_unknown | key_not_for_cb4 | denied
     */
    #[LegacyName('ConfigboxLicense::getState')]
    public function get(): string
    {
        if (!$this->server->isEnforced()) {
            return 'not_live';
        }

        $entitlement = $this->stored->get();

        if ($entitlement === null) {
            $error = (string) $this->variables->get(LicenceVariables::LAST_ERROR);

            return (\strpos($error, 'KEY_UNKNOWN') === 0) ? 'key_unknown' : 'unchecked';
        }

        $denial = isset($entitlement['denial']) ? Claims::text($entitlement['denial']) : '';

        if ($denial === 'DOMAIN_NOT_LICENSED') {
            return 'domain_not_licensed';
        }

        if ($denial === 'KEY_SUSPENDED') {
            return 'suspended';
        }

        if ($denial === 'KEY_CANCELLED') {
            return 'expired';
        }

        // A CBX 2/3 key (the server's generation gate): no CBX 4 licence - add-ons off, nothing locked
        if ($denial === 'KEY_NOT_FOR_CB4') {
            return 'key_not_for_cb4';
        }

        // A denial this version does not know yet (a newer server): refused all the same, and never shown as
        // "Active"
        if ($denial !== '') {
            return 'denied';
        }

        if ((isset($entitlement['exp']) && Claims::int($entitlement['exp']) < $this->clock->now()) || $this->isCheckFailing()) {
            return 'check_failing';
        }

        $status = Claims::text(Claims::at($entitlement, 'licence', 'status'));

        if ($status === 'suspended') {
            return 'suspended';
        }

        if ($status === 'expired' || $status === 'cancelled') {
            return $this->entitlementAddons->areOn() ? 'expired_grace' : 'expired';
        }

        $termEnd = Claims::text(Claims::at($entitlement, 'licence', 'termEnd'));
        $renews = Claims::at($entitlement, 'licence', 'renews');
        $renews = ($renews === null) || !empty($renews);

        if ($termEnd !== '' && !$renews && $this->clock->daysUntil($termEnd) <= self::ENDING_NOTICE_DAYS) {
            return 'expiring';
        }

        return 'active';
    }

    /**
     * Whether no key has been checked yet: none entered, or entered and never answered by the licence server.
     * An add-on then "needs a licence" - "Not in your licence" is only for a checked key without it.
     */
    #[LegacyName('ConfigboxLicense::isUnchecked')]
    public function isUnchecked(): bool
    {
        return !$this->identity->hasKey() || $this->get() === 'unchecked';
    }

    /**
     * @return string The short note beside an add-on the store cannot use: "Needs a licence" while no key is
     *                checked, "Not in your licence" for a checked key without it
     */
    #[LegacyName('ConfigboxLicense::getAddonMissingNote')]
    public function getAddonMissingNote(): string
    {
        return $this->isUnchecked()
            ? KText::_('LICENCE_NEEDS_LICENCE_SHORT', 'Needs a licence')
            : KText::_('LICENCE_NOT_IN_LICENCE_SHORT', 'Not in your licence');
    }

    /**
     * @return bool Whether the licence could not be checked for more than a day (the notice of spec §10.5 shows)
     */
    #[LegacyName('ConfigboxLicense::isCheckFailing')]
    public function isCheckFailing(): bool
    {
        $lastSuccess = (int) $this->variables->get(LicenceVariables::LAST_SUCCESS);

        if ($lastSuccess <= 0 || (string) $this->variables->get(LicenceVariables::LAST_ERROR) === '') {
            return false;
        }

        return ($this->clock->now() - $lastSuccess) > 86400;
    }

    /**
     * @return string primary | test | internal | development | unknown
     */
    #[LegacyName('ConfigboxLicense::getDomainRole')]
    public function getDomainRole(): string
    {
        $role = Claims::at($this->stored->get(), 'domain', 'role');

        if (!empty($role)) {
            return Claims::text($role);
        }

        return $this->developmentHosts->isDevelopmentHost($this->address->getSiteHost()) ? 'development' : 'unknown';
    }

    /**
     * Decision D6: an expired licence past its grace, or a suspended one, locks catalog editing. A key of
     * another generation (key_not_for_cb4) or an unknown denial does NOT: the store had no CBX 4 licence to
     * lose, and its catalog stays editable while it gets one.
     */
    #[LegacyName('ConfigboxLicense::isCatalogLocked')]
    public function isCatalogLocked(): bool
    {
        return \in_array($this->get(), ['expired', 'suspended'], true);
    }
}
