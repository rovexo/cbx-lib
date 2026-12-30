<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxInvitationHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\HelpRequest;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\LinkSignIns;
use Rovexo\CbxCore\Customer\AccountSecurity\Help\ResetRights;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * "Set up your sign-in again": the password, before a new passkey or app is made.
 */
#[LegacyName('ConfigboxViewSigninlink')]
class SignInLinkView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'signinlink';

    public $component = 'com_configbox';

    public $controllerName = 'signinlink';

    public $setsDocumentTitle = true;

    /** @var HelpRequest|null Null when the link does not work any more */
    public ?HelpRequest $request = null;

    public string $name = '';

    public string $storeName = '';

    public string $urlForm = '';

    public string $urlSignIn = '';

    public string $error = '';

    public function prepare(string $token): void
    {
        $this->request = Cbx::get(LinkSignIns::class)->getByToken($token);
        $this->storeName = (string) ConfigboxInvitationHelper::getStoreName();
        $this->urlSignIn = (string) KLink::getRoute('index.php?option=com_configbox&view=user&layout=login', false);

        if ($this->request !== null) {
            $this->name = Cbx::get(ResetRights::class)->getName($this->request->accountId);
            $this->urlForm = (string) KLink::getRoute('index.php?option=com_configbox&view=signinlink&token=' . $token, false);
        }
    }

    /**
     * Nothing more: the controller calls prepare() with the link's token before it shows the page.
     */
    public function prepareTemplateVars(): void
    {
    }

    public function getDeadText(): string
    {
        return Cbx::get(LinkSignIns::class)->getDeadText();
    }

    /**
     * @return string
     */
    public function getPageTitle()
    {
        return ($this->request !== null)
            ? KText::_('SIGNIN_LINK_TITLE', 'Set up your sign-in again')
            : KText::_('SIGNIN_LINK_DEAD_TITLE', 'This link has ended');
    }

    /**
     * @return array<mixed>
     */
    public function getStyleSheetUrls()
    {
        $assets = KenedoPlatform::p()->getUrlAssets();

        return [...parent::getStyleSheetUrls(), $assets . '/css/storefront.css', $assets . '/css/commerce2-partner.css', $assets . '/css/invitation.css', $assets . '/css/welcome.css'];
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsEach()
    {
        return [...parent::getJsInitCallsEach(), 'configbox/invitation::initEach'];
    }
}
