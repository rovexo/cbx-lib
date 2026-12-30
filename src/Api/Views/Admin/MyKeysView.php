<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use ConfigboxAssistantApp;
use ConfigboxBackOfficeAccounts;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/** One's own keys and one's own Claude apps. */
#[LegacyName('ConfigboxViewAdminmykeys')]
class MyKeysView extends ApiTokensView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminmykeys';

    public $controllerName = 'adminmykeys';

    protected function getFixedFilters()
    {
        return ['apitokens.key_owner_account' => (string) (int) ConfigboxBackOfficeAccounts::getCurrentUserId()];
    }

    public function getIntro()
    {
        return $this->mayMakePersonalKey()
            ? KText::_('KEYS_INTRO_MINE', 'For your own scripts and AI tools. A key never does more than you may, and it stops when your account does.')
            : KText::_('KEYS_INTRO_MINE_NONE', 'Your account cannot have keys of its own.');
    }

    protected function getHiddenColumns()
    {
        return ['made_by', 'owner_type'];
    }

    protected function getAddTitle()
    {
        return '';
    }

    protected function getHiddenFilters()
    {
        return ['key_kind', 'owner_type', 'owner_company', 'scopes', 'search'];
    }

    /** @return bool Whether to show the Claude apps under the keys */
    public function showsApps()
    {
        return ConfigboxAssistantApp::mayConnect(ConfigboxBackOfficeAccounts::getCurrentUserId());
    }

    /** @return int */
    public function getUserId()
    {
        return (int) ConfigboxBackOfficeAccounts::getCurrentUserId();
    }

    public function getJsInitCallsEach()
    {
        $calls = parent::getJsInitCallsEach();
        $calls[] = 'configbox/assistantapppanel::initListEach';
        return $calls;
    }

}
