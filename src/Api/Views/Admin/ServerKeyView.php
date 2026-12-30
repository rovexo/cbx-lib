<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/** The form of a key for the command line of this server. */
#[LegacyName('ConfigboxViewAdminserverkey')]
class ServerKeyView extends ApiTokenView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminserverkey';

    public $controllerName = 'adminserverkeys';

    public function getPageTitle(): string
    {
        return KText::_('KEYS_NEW_SERVER_KEY', 'New key for a job on this server');
    }

    protected function getHiddenFields()
    {
        return ['contact_account_id'];
    }

    public function getNotes()
    {
        return [
            KText::_('KEY_NOTE_SERVER_LIMIT', 'Before you limit it') => [
                KText::_('KEY_NOTE_SERVER_LIMIT_TEXT', 'Updates need System. A job that misses a right stops with a message that names it.'),
            ],
            KText::_('KEY_NOTE_SERVER_USE', 'How a job uses it') => [
                KText::_('KEY_NOTE_SERVER_USE_TEXT', 'Set it as the environment variable CBX_KEY for that job. It works on this server only, never over the internet.'),
            ],
        ];
    }

}
