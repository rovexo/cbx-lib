<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/** Everybody's connected Claude apps. */
#[LegacyName('ConfigboxViewAdminkeyapps')]
class KeyAppsView extends ApiTokensView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminkeyapps';

    public $controllerName = 'adminkeyapps';

    public function prepareTemplateVars(): void
    {
        $this->addViewCssClasses();
        $this->pageTitle = $this->getPageTitle();
    }

    public function getIntro()
    {
        return KText::_('KEYS_INTRO_APPS', 'Staff who connected Claude Code or the Claude app to this back office. An app works with the rights of the person who connected it.');
    }

    public function getJsInitCallsEach()
    {
        return ['configbox/assistantapppanel::initListEach'];
    }

}
