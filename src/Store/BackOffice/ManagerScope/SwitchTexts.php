<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\BackOffice\ManagerScope;

use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * The words for the store's switches (ManagerSwitches): what each allows, what stands under a field a manager
 * may not use, and what a manager is told who tries the thing anyway.
 */
class SwitchTexts
{
    /**
     * @param string $what One of ManagerSwitches::SWITCHES
     * @return string What the switch allows, as the Settings screen calls it; the name itself for what is no switch
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getSwitchLabel')]
    public function getLabel(string $what): string
    {
        return match ($what) {
            'commission' => KText::_('COMMERCE2_MANAGER_MAY_COMMISSION', 'Change a sales partner\'s commission'),
            'overage' => KText::_('COMMERCE2_MANAGER_MAY_OVERAGE', 'Change a sales partner\'s share of the overage'),
            'conditions' => KText::_('COMMERCE2_MANAGER_MAY_CONDITIONS', 'Change a sales partner\'s prices and conditions'),
            'status' => KText::_('COMMERCE2_MANAGER_MAY_STATUS', 'Suspend a sales partner and set it active again'),
            'territories' => KText::_('COMMERCE2_MANAGER_MAY_TERRITORIES', 'Assign sales territories'),
            'invite' => KText::_('COMMERCE2_MANAGER_MAY_INVITE', 'Invite people to a sales partner\'s account'),
            'security_reset' => KText::_('COMMERCE2_MANAGER_MAY_SECURITY_RESET', 'Reset the second sign-in step of a sales partner\'s people'),
            default => $what,
        };
    }

    /**
     * @param string $what One of ManagerSwitches::SWITCHES
     * @return string What the switch covers, in a sentence or two
     */
    public function getHint(string $what): string
    {
        return match ($what) {
            'commission' => KText::_('COMMERCE2_MANAGER_MAY_COMMISSION_HINT', 'The commission on the sales partner\'s record, and its commission for single products.'),
            'overage' => KText::_('COMMERCE2_MANAGER_MAY_OVERAGE_HINT', 'Overage is what a sales partner sells for above your price. This is the share of it the partner keeps - on its record, and for single products.'),
            'conditions' => KText::_('COMMERCE2_MANAGER_MAY_CONDITIONS_HINT', 'The customer group that decides the partner\'s prices, how its quotes get their prices, whether it may place orders and whether it must name its customers.'),
            'status' => KText::_('COMMERCE2_MANAGER_MAY_STATUS_HINT', 'Pause a sales partner, with the message its employees then see, and set it back to active.'),
            'territories' => KText::_('COMMERCE2_MANAGER_MAY_TERRITORIES_HINT', 'Assign countries, states and provinces to a sales partner and take them away - on its record and on the map.'),
            'invite' => KText::_('COMMERCE2_MANAGER_MAY_INVITE_HINT', 'Send invitations to the employees of a sales partner, send them again and withdraw them.'),
            'security_reset' => KText::_('COMMERCE2_MANAGER_MAY_SECURITY_RESET_HINT', 'When somebody of a sales partner lost their phone and backup codes: remove their authenticator apps and passkeys, so they sign in with the password and set up again. Off unless you switch it on - administrators can always do it.'),
            default => '',
        };
    }

    /**
     * @return string The short line under a field, or in place of a button, a manager may not use
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getLockedHint')]
    public function getLockedHint(): string
    {
        return KText::_('COMMERCE2_MANAGER_LOCKED_HINT', 'Only the administration of your store can change this.');
    }

    /**
     * @param string $what One of ManagerSwitches::SWITCHES
     * @return string What a manager is told when they try the thing anyway
     */
    #[LegacyName('ConfigboxCommerce2ManagerScope::getSwitchRefusal')]
    public function getRefusal(string $what): string
    {
        return \sprintf(KText::_('COMMERCE2_MANAGER_SWITCH_REFUSED', 'Regional sales managers cannot do this in this store - %s. Ask the administration of your store if you need it.'), $this->getLabel($what));
    }
}
