<?php

namespace Rovexo\CbxCore\Api\Controllers\Admin;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * Everybody's connected Claude apps. Pausing and ending one is AssistantAppController's.
 */
#[LegacyName('ConfigboxControllerAdminkeyapps')]
class KeyAppsController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'adminkeyapps';

    protected function getDefaultModel()
    {
        return null;
    }

    protected function getDefaultView(): KenedoView
    {
        return KenedoView::getView('ConfigboxViewAdminkeyapps');
    }

    protected function getDefaultViewList()
    {
        return null;
    }

    protected function getDefaultViewForm()
    {
        return null;
    }

}
