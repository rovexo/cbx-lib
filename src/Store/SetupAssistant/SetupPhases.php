<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\SetupAssistant;

use KText;

/**
 * The phases the shipped steps are grouped in. A store adds one through onConfigboxGetSetupSteps (StepList), or
 * replaces this class with `CbxCustom\Store\SetupAssistant\SetupPhases`.
 */
class SetupPhases
{
    /**
     * @return array<string, array<string, mixed>> key => title, icon (a Font Awesome class), position, svg
     */
    public function getShipped(): array
    {
        return [
            'store'   => ['title' => KText::_('SETUP_PHASE_STORE', 'Your store'), 'icon' => 'fa-store', 'position' => 10,
                'svg' => '<path d="M3 8l1.5-4.5h11L17 8"/><path d="M3 8h14v1.5a2.3 2.3 0 01-4.6 0 2.3 2.3 0 01-4.7 0A2.3 2.3 0 013 9.5z"/><path d="M4.5 11.5V17h11v-5.5"/><path d="M8.5 17v-3.5h3V17"/>'],
            'legal'   => ['title' => KText::_('SETUP_PHASE_LEGAL', 'Legal and tax'), 'icon' => 'fa-balance-scale', 'position' => 20,
                'svg' => '<path d="M10 3v14"/><path d="M6 17h8"/><path d="M4 6h12"/><path d="M4 6l-2.5 5.5a2.5 2.5 0 005 0z"/><path d="M16 6l-2.5 5.5a2.5 2.5 0 005 0z"/>'],
            'selling' => ['title' => KText::_('SETUP_PHASE_SELLING', 'Selling'), 'icon' => 'fa-shopping-cart', 'position' => 30,
                'svg' => '<path d="M2.5 3.5h2.2l1.8 9h9l1.5-6.5H5.6"/><circle cx="8" cy="16" r="1.2"/><circle cx="14.5" cy="16" r="1.2"/>'],
            'people'  => ['title' => KText::_('SETUP_PHASE_PEOPLE', 'People'), 'icon' => 'fa-users', 'position' => 40,
                'svg' => '<circle cx="7.5" cy="7" r="2.8"/><path d="M2.5 16.5c.6-2.8 2.6-4.3 5-4.3s4.4 1.5 5 4.3"/><path d="M12.8 4.6a2.6 2.6 0 010 5"/><path d="M14.5 12.4c1.6.5 2.7 1.9 3 4.1"/>'],
            'ai'      => ['title' => KText::_('SETUP_PHASE_AI', 'AI'), 'icon' => 'fa-magic', 'position' => 50,
                'svg' => '<path d="M10 2.5l1.7 4.3 4.3 1.7-4.3 1.7L10 14.5l-1.7-4.3L4 8.5l4.3-1.7z"/><path d="M15.5 13l.7 1.8 1.8.7-1.8.7-.7 1.8-.7-1.8-1.8-.7 1.8-.7z"/>'],
            'live'    => ['title' => KText::_('SETUP_PHASE_LIVE', 'Go live'), 'icon' => 'fa-flag', 'position' => 60,
                'svg' => '<path d="M4.5 17.5V3"/><path d="M4.5 3.5h10l-2 3.5 2 3.5h-10"/>'],
        ];
    }
}
