<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Views;

use ConfigboxInvitationHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Access\Website\StaffAtWork;
use Rovexo\CbxCore\Access\Website\StaffPage;
use Rovexo\CbxCore\Access\Website\StaffSession;
use Rovexo\CbxCore\Access\Website\StaffSignIn;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\ApprovalLinks;

/**
 * The sign-in of the staff on the page Approvals of the website.
 *
 * Parts, each to be overridden alone: password, code, refused; and bar, which the pages show above themselves while somebody
 * of the staff works there (getBar()).
 */
#[LegacyName('ConfigboxViewStaffsignin')]
class StaffSignInView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'staffsignin';

    public $component = 'com_configbox';

    public $controllerName = 'staffsignin';

    public $setsDocumentTitle = true;

    /** password, code or refused */
    public string $part = 'password';

    /** Where the forms go */
    public string $urlForm = '';

    public string $storeName = '';

    /** Who signs in (part code) or works (part bar) */
    public string $name = '';

    /** Above the form: what the person has to know first */
    public string $notice = '';

    /** Under the field of the code */
    public string $error = '';

    public string $refusedTitle = '';

    public string $refusedText = '';

    /** The button of part refused */
    public string $refusedButton = '';

    /** @var array<string, string> Ways of the second step that ask for a code (BackOfficeSignIn::STEP_*) => what the field is called */
    public array $codes = [];

    /** What the browser needs to ask for the security key (JSON), '' for no key */
    public string $keyOptions = '';

    public int $idleMinutes = 30;

    /**
     * @param string $pageLink The page the sign-in stands on, before routing
     * @param string $outcome What came of the last step (StaffSignIn), '' for none yet
     */
    public function prepareFor(string $pageLink, string $outcome = '', string $notice = ''): void
    {
        $signIn = Cbx::get(StaffSignIn::class);
        $this->urlForm = (string) KLink::getRoute(Cbx::get(StaffPage::class)->getLinkFor($pageLink), false);
        $this->storeName = (string) ConfigboxInvitationHelper::getStoreName();
        $this->notice = $notice;

        $refusals = $this->getRefusals();

        if (isset($refusals[$outcome])) {
            [$this->refusedTitle, $this->refusedText, $this->refusedButton] = $refusals[$outcome];
            $this->part = 'refused';

            return;
        }

        $userId = $signIn->getWaitingUserId();

        if ($userId === 0) {
            $this->part = 'password';

            return;
        }

        $this->part = 'code';
        $this->name = $signIn->getName($userId);
        $this->error = ($outcome === StaffSignIn::WRONG_CODE) ? KText::_('STAFF_SIGNIN_WRONG_CODE', 'That was not right. Please try again.') : '';
        $ways = $signIn->getWays($userId);
        $this->codes = \array_intersect_key([
            BackOfficeSignIn::STEP_APP => KText::_('STAFF_SIGNIN_CODE_APP', 'Code from your authenticator app'),
            BackOfficeSignIn::STEP_SERVICE => KText::_('STAFF_SIGNIN_CODE_SERVICE', 'Code from Authy'),
        ], \array_flip($ways));
        $this->keyOptions = \in_array(BackOfficeSignIn::STEP_KEY, $ways, true) ? $signIn->getKeyOptions($userId) : '';
    }

    /**
     * The bar for a page of the website while somebody of the staff works there.
     *
     * @param string $pageLink The page before routing
     * @return self|null Null where nobody of the staff works
     */
    public static function getBar(string $pageLink): ?self
    {
        $userId = Cbx::get(StaffAtWork::class)->getUserId();

        if ($userId === 0) {
            return null;
        }

        /** @var self $view */
        $view = KenedoView::getView('ConfigboxViewStaffsignin');
        $view->urlForm = (string) KLink::getRoute(Cbx::get(StaffPage::class)->getLinkFor($pageLink), false);
        $view->name = Cbx::get(StaffSignIn::class)->getName($userId);
        $view->idleMinutes = \intdiv(StaffSession::IDLE_SECONDS, 60);

        return $view;
    }

    /**
     * @return string
     */
    public function getPageTitle()
    {
        return KText::_('APPROVALS_PAGE_TITLE', 'Approvals');
    }

    /**
     * Asked for without prepareFor(): the form for the page Approvals.
     */
    public function prepareTemplateVars(): void
    {
        if ($this->urlForm === '') {
            $this->prepareFor(Cbx::get(ApprovalLinks::class)->getPageLink());
        }
    }

    /**
     * @return array<mixed>
     */
    public function getViewCssClasses()
    {
        return [...parent::getViewCssClasses(), 'commerce2-partner-view', 'cb-staff-signin-view'];
    }

    /**
     * @return array<mixed>
     */
    public function getStyleSheetUrls()
    {
        $assets = KenedoPlatform::p()->getUrlAssets();

        return [...parent::getStyleSheetUrls(), $assets . '/css/storefront.css', $assets . '/css/commerce2-partner.css', $assets . '/css/invitation.css', $assets . '/css/staffsignin.css'];
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsEach()
    {
        return [...parent::getJsInitCallsEach(), 'configbox/invitation::initEach', 'configbox/staffSignIn::initEach'];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}> Outcome => title, text and button
     */
    protected function getRefusals(): array
    {
        $again = KText::_('STAFF_SIGNIN_TRY_AGAIN', 'Try again');
        $somebodyElse = KText::_('STAFF_SIGNIN_SOMEBODY_ELSE', 'Sign in as somebody else');

        return [
            StaffSignIn::REFUSED => [
                KText::_('STAFF_SIGNIN_REFUSED', 'That did not work'),
                KText::_('STAFF_SIGNIN_REFUSED_TEXT', 'The user name or password is wrong, or the user is locked for a while after too many attempts. Please wait and try again later.'),
                $again,
            ],
            StaffSignIn::START_AGAIN => [
                KText::_('STAFF_SIGNIN_REFUSED', 'That did not work'),
                KText::_('STAFF_SIGNIN_START_AGAIN_TEXT', 'The sign-in took too long, or had too many wrong codes. Please start again.'),
                $again,
            ],
            StaffSignIn::NO_RIGHT => [
                KText::_('STAFF_SIGNIN_NO_RIGHT', 'You cannot decide requests'),
                KText::_('STAFF_SIGNIN_NO_RIGHT_TEXT', 'Your user has none of the rights this page needs. Ask a full administrator to give your role one, or to name you for a kind of request.'),
                $somebodyElse,
            ],
            StaffSignIn::SET_UP_FIRST => [
                KText::_('STAFF_SIGNIN_SET_UP_FIRST', 'Set up your second step first'),
                KText::_('STAFF_SIGNIN_SET_UP_FIRST_TEXT', 'Your store asks for a second step at every sign-in, and you have none yet. Sign in to the administration once and set it up there. After that this page works.'),
                $again,
            ],
            StaffSignIn::BACK_OFFICE_FIRST => [
                KText::_('STAFF_SIGNIN_BACK_OFFICE_FIRST', 'Sign in to the administration once'),
                KText::_('STAFF_SIGNIN_BACK_OFFICE_FIRST_TEXT', 'The administration asks for something this page cannot ask for: a new password, or the characters of a picture after some wrong passwords. Sign in there once. After that this page works.'),
                $again,
            ],
            StaffSignIn::NO_WAY_HERE => [
                KText::_('STAFF_SIGNIN_NO_WAY_HERE', 'Your second step works in the administration only'),
                KText::_('STAFF_SIGNIN_NO_WAY_HERE_TEXT', 'This page cannot ask for it. Decide the requests in the administration, or ask a full administrator to allow an authenticator app.'),
                $somebodyElse,
            ],
        ];
    }
}
