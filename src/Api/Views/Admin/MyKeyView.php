<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/** The form of a personal key. */
#[LegacyName('ConfigboxViewAdminmykey')]
class MyKeyView extends ApiTokenView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminmykey';

    public $controllerName = 'adminmykeys';

    public function getPageTitle(): string
    {
        return KText::_('KEYS_NEW_PERSONAL_KEY', 'New personal key');
    }

    protected function getHiddenFields()
    {
        return ['contact_account_id'];
    }

    public function getNotes()
    {
        return [
            KText::_('KEY_NOTE_GOOD_TO_KNOW', 'Good to know') => [
                KText::_('KEY_NOTE_ONLY_YOURS', 'You see only what you may do yourself. More than that cannot be given to a key.'),
                KText::_('KEY_NOTE_STOPS', 'The key stops at once when your account is blocked or removed.'),
            ],
        ];
    }

}
