<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Controllers;

use ConfigboxFormTokenHelper;
use ConfigboxXhrFormHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\Views\StaffSignInView;
use Rovexo\CbxCore\Access\Website\StaffAtWork;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Access\Website\StaffSignIn;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\ApprovalLinks;

/**
 * The sign-in of the staff on the page Approvals of the website, and on the pricing pages that belong to it.
 *
 * It has no address of its own: those pages hand their request to serve(), and it answers in their place until somebody of
 * the staff is signed in. Its forms are sent back to the page they stand on with `act`:
 *   staff_password   the user's name and password
 *   staff_code       a code (`way` says which)
 *   staff_key        what the security key answered
 *   staff_signout
 */
#[LegacyName('ConfigboxControllerStaffsignin')]
class StaffSignInController extends KenedoController
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'staffsignin';

    protected function getDefaultModel()
    {
        return null;
    }

    /**
     * @return StaffSignInView
     */
    protected function getDefaultView()
    {
        /** @var StaffSignInView $view */
        $view = KenedoView::getView('ConfigboxViewStaffsignin');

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
     * Asked for by its own name: to the page it belongs to.
     */
    public function display(): void
    {
        $this->goTo(Cbx::get(StaffPage::class)->getLinkFor(Cbx::get(ApprovalLinks::class)->getPageLink()));
    }

    /**
     * Answers a request of a page the staff may use.
     *
     * @param string $pageLink The page before routing
     * @param callable(): void $showPage Shows the page, for whoever the request works for
     */
    public function serve(string $pageLink, callable $showPage): void
    {
        $page = Cbx::get(StaffPage::class);

        if (!$page->isOn()) {
            $showPage();

            return;
        }

        $signIn = Cbx::get(StaffSignIn::class);
        $userId = $signIn->getUserId();
        $act = (string) KRequest::getKeyword('act', '');
        $hasEnded = $signIn->hasEnded();

        if ($userId === 0 && !$hasEnded && KRequest::getInt(StaffPage::PARAMETER, 0) !== 1) {
            $showPage();

            return;
        }

        KenedoPlatform::p()->setResponseHeader('Cache-Control', 'no-store');
        KenedoPlatform::p()->setMetaTag('robots', 'noindex, nofollow');

        if (\str_starts_with($act, 'staff_')) {
            $this->answer($act, $pageLink);

            return;
        }

        if ($userId !== 0) {
            Cbx::get(StaffAtWork::class)->runAs($userId, $showPage);

            return;
        }

        $ended = KText::_('STAFF_SIGNIN_ENDED', 'You were signed out. Please sign in again.');

        if (ConfigboxXhrFormHelper::isXhr()) {
            $this->sendJsonResponse(ConfigboxXhrFormHelper::getRefusedAnswer($ended));

            return;
        }

        if ($hasEnded) {
            $signIn->forgetEnd();
        }

        $this->show($pageLink, '', $hasEnded ? $ended : '');
    }

    protected function answer(string $act, string $pageLink): void
    {
        $page = Cbx::get(StaffPage::class);

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->goTo($page->getLinkFor($pageLink));

            return;
        }

        if (!ConfigboxFormTokenHelper::requestHasValidToken()) {
            $this->show($pageLink, '', (string) ConfigboxFormTokenHelper::getRefusalMessage());

            return;
        }

        $signIn = Cbx::get(StaffSignIn::class);

        if ($act === 'staff_signout') {
            $signIn->signOut();
            $this->goTo($page->getLinkFor($pageLink));

            return;
        }

        $outcome = match ($act) {
            'staff_password' => $signIn->checkPassword($this->getText('staff_user'), $this->getText('staff_password')),
            'staff_code' => $signIn->checkSecondStep((string) KRequest::getKeyword('way', ''), $this->getText('staff_code')),
            'staff_key' => $signIn->checkSecondStep(BackOfficeSignIn::STEP_KEY, $this->getText('staff_answer')),
            default => '',
        };

        // To the page itself: loading it again must not send the password a second time
        if ($outcome === StaffSignIn::IN || $outcome === StaffSignIn::SECOND_STEP || $outcome === '') {
            $this->goTo(($outcome === StaffSignIn::IN) ? $pageLink : $page->getLinkFor($pageLink));

            return;
        }

        $this->show($pageLink, $outcome);
    }

    /**
     * As it was typed: a password may hold anything. Through KRequest all the same: $_POST has WordPress's slashes in it.
     */
    protected function getText(string $field): string
    {
        $value = KRequest::getVar($field, '', 'POST');

        return \is_string($value) ? $value : '';
    }

    protected function show(string $pageLink, string $outcome = '', string $notice = ''): void
    {
        $view = $this->getDefaultView();
        $view->prepareFor($pageLink, $outcome, $notice);
        $view->display();
    }

    protected function goTo(string $link): void
    {
        $this->setRedirect(KLink::getRoute($link, false));
        $this->redirect();
    }
}
