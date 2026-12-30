<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Controllers;

use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\LinkSignIns;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPages;
use Rovexo\CbxCore\Customer\Views\SignInLinkView;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * The link somebody gets when a colleague reset their sign-in: with their password they are signed in, and set up a new
 * passkey or authenticator app on the page that follows.
 */
#[LegacyName('ConfigboxControllerSigninlink')]
class SignInLinkController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'signinlink';

    protected function getDefaultModel()
    {
        return null;
    }

    /**
     * @return SignInLinkView
     */
    protected function getDefaultView()
    {
        /** @var SignInLinkView $view */
        $view = KenedoView::getView('ConfigboxViewSigninlink');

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

    /**
     * The page, and its form: the form is sent to the address of the link.
     */
    public function display(): void
    {
        // Never cached, never indexed: the address is a key
        KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');
        KenedoPlatform::p()->setResponseHeader('Referrer-Policy', 'no-referrer');
        KenedoPlatform::p()->setMetaTag('robots', 'noindex, nofollow');

        $view = $this->getDefaultView();
        $token = \strtolower(\trim((string) KRequest::getString('token', '')));
        $view->prepare($token);

        if ($view->request !== null && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            // Read raw: a password may hold anything. Through KRequest all the same: $_POST has WordPress's slashes in it
            $password = KRequest::getVar('password', '', 'POST');

            try {
                Cbx::get(LinkSignIns::class)->signIn($token, \is_string($password) ? $password : '');
                $this->setRedirect($this->getNextUrl());
                $this->redirect();

                return;
            } catch (ValidationException $e) {
                $view->prepare($token);
                $view->error = $e->getMessagesByField()['password'] ?? $e->getMessage();
            }
        }

        $view->display();
    }

    /**
     * Where the new passkey or app is set up, and from there on to where the person works.
     */
    protected function getNextUrl(): string
    {
        $staffRights = Cbx::get(StaffRights::class);
        // A back office with accounts of its own (Magento): the number of a customer means somebody else there
        $worksInBackOffice = Cbx::get(BackOfficeUsers::class)->backOfficeUsersAreStorefrontAccounts()
            && $staffRights->mayOpenCbx(Cbx::get(HostUsers::class)->getUserId());

        return Cbx::get(SecurityPages::class)->getUrl($worksInBackOffice ? $staffRights->getBackOfficeUrl() : '', true);
    }
}
