<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxLoginHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\WelcomeView;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * The pages after an invitation was accepted: "Safer sign-in" and "Ready". The first page, "Your account", is the one
 * the invitation's link opens (InvitationController).
 */
#[LegacyName('ConfigboxControllerWelcome')]
class WelcomeController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'welcome';

    protected function getDefaultModel()
    {
        return null;
    }

    /**
     * @return WelcomeView
     */
    protected function getDefaultView()
    {
        /** @var WelcomeView $view */
        $view = KenedoView::getView('ConfigboxViewWelcome');

        return $view;
    }

    protected function getDefaultViewList()
    {
        return null;
    }

    protected function getDefaultViewForm()
    {
        return null;
    }

    public function display(): void
    {
        if (!KenedoPlatform::p()->isLoggedIn()) {
            $this->setRedirect(ConfigboxLoginHelper::getLoginUrl((string) KLink::getRoute(WelcomeView::LINK, false)));
            $this->redirect();

            return;
        }

        KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');
        KenedoPlatform::p()->setMetaTag('robots', 'noindex, nofollow');
        $this->getDefaultView()->display();
    }
}
