<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxFormTokenHelper;
use ConfigboxInvitationHelper;
use ConfigboxPasswordRules;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitation;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitationMails;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitations;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitationStore;
use Rovexo\CbxCore\Access\Staff\Invitations\StaffInvitee;
use Rovexo\CbxCore\Access\Staff\PersonRights;
use Rovexo\CbxCore\Access\Staff\RoleBook;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\SecurityPrompt;
use Rovexo\CbxCore\Customer\AccountSecurity\SecuritySupport;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\SignInPolicies;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\InvitedCustomers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * Three steps for somebody invited: "Your account" (staff only; customers get theirs from InvitationView), "Safer
 * sign-in" and "Ready". Each is a part of its own: account, secure, ready; and steps.
 *
 * The second step appears where the website has passkeys or an authenticator app and the store recommends or requires
 * them for this kind of account. It is driven by configbox/accountSecurity, whose hooks its markup carries.
 */
#[LegacyName('ConfigboxViewWelcome')]
class WelcomeView extends KenedoView
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'welcome';

    public const LINK = 'index.php?option=com_configbox&view=welcome';

    public const ACCOUNT = 'account';

    public const SECURE = 'secure';

    public const READY = 'ready';

    public $component = 'com_configbox';

    public $controllerName = 'welcome';

    public $setsDocumentTitle = true;

    /** @var string ACCOUNT, SECURE or READY */
    public string $step = '';

    public string $storeName = '';

    public string $firstName = '';

    /** @var StaffInvitation|null Who works for the store: their invitation. Null for customers */
    public ?StaffInvitation $invitation = null;

    /** @var list<StaffRole> - part 'account' */
    public array $roles = [];

    /** @var StaffInvitee|null What was sent, when it has to be corrected - part 'account' */
    public ?StaffInvitee $sent = null;

    /** @var array<string, string> Field => what is wrong with it; '' for what belongs to no field - part 'account' */
    public array $errors = [];

    /** @var array<mixed> ConfigboxPasswordRules::getRules() - part 'account' */
    public array $rules = [];

    public string $urlForm = '';

    /** @var bool Whether a passkey or the app has to be set up - part 'secure' */
    public bool $isRequired = false;

    public bool $hasPasskeys = false;

    public bool $hasApp = false;

    /** @var list<string> authenticator, passkey: what is set up - parts 'secure', 'ready' */
    public array $isOn = [];

    public string $formToken = '';

    /** @var string What the person may do, in words; '' for customers - part 'ready' */
    public string $mayDo = '';

    /** @var string Where the work or the shopping starts - part 'ready' */
    public string $urlStart = '';

    public bool $worksInBackOffice = false;

    /** @var list<string> The steps this person has */
    public array $steps = [];

    /**
     * @return string
     */
    public function getPageTitle()
    {
        return match ($this->step) {
            self::SECURE => KText::_('WELCOME_SECURE_TITLE', 'Make your sign-in safer'),
            self::READY => ($this->firstName !== '') ? \sprintf(KText::_('WELCOME_READY_TITLE', 'Everything is ready, %s'), $this->firstName) : KText::_('WELCOME_READY_TITLE_PLAIN', 'Everything is ready'),
            default => ($this->firstName !== '') ? \sprintf(KText::_('WELCOME_ACCOUNT_TITLE', 'Welcome, %s'), $this->firstName) : KText::_('WELCOME_ACCOUNT_TITLE_PLAIN', 'Welcome'),
        };
    }

    /**
     * @return array<mixed>
     */
    public function getStyleSheetUrls()
    {
        $assets = KenedoPlatform::p()->getUrlAssets();

        return [...parent::getStyleSheetUrls(), $assets . '/css/storefront.css', $assets . '/css/commerce2-partner.css', $assets . '/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css', $assets . '/css/accountsecurity.css', $assets . '/css/invitation.css', $assets . '/css/welcome.css'];
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsOnce()
    {
        return [...parent::getJsInitCallsOnce(), 'configbox/accountSecurity::initSection'];
    }

    /**
     * @return array<mixed>
     */
    public function getJsInitCallsEach()
    {
        return [...parent::getJsInitCallsEach(), 'configbox/invitation::initEach', 'configbox/formissues::initEach'];
    }

    /**
     * @return array<mixed>
     */
    public function getViewCssClasses()
    {
        return [...parent::getViewCssClasses(), 'commerce2-partner-view', 'cb-invitation-view', 'cb-welcome-view'];
    }

    /**
     * The first page, for whoever holds the link of an invitation.
     *
     * @param array<string, string> $errors
     */
    public function prepareAccount(StaffInvitation $invitation, string $token, ?StaffInvitee $sent = null, array $errors = []): void
    {
        $this->step = self::ACCOUNT;
        $this->invitation = $invitation;
        $this->firstName = $invitation->firstName;
        $this->sent = $sent;
        $this->errors = $errors;
        $this->roles = Cbx::get(StaffInvitations::class)->getRoles($invitation->roleIds);
        $this->rules = (array) ConfigboxPasswordRules::getRules();
        $this->urlForm = (string) KLink::getRoute(ConfigboxInvitationHelper::getPageLink($token), false);
        $this->steps = $this->getStepsOfAccount();
    }

    /**
     * A back office with users of its own (Magento) goes on with the sign-in of the host, so there is one step.
     *
     * @return list<string>
     */
    protected function getStepsOfAccount(): array
    {
        if (!Cbx::get(BackOfficeUsers::class)->backOfficeUsersAreStorefrontAccounts()) {
            return [self::ACCOUNT];
        }

        return Cbx::get(SecuritySupport::class)->isAvailable() ? [self::ACCOUNT, self::SECURE, self::READY] : [self::ACCOUNT, self::READY];
    }

    public function prepareTemplateVars(): void
    {
        $this->storeName = (string) ConfigboxInvitationHelper::getStoreName();
        $this->formToken = (string) ConfigboxFormTokenHelper::getToken();

        if ($this->step !== self::ACCOUNT) {
            $this->prepareSignedIn();
        }

        $this->addViewCssClasses();
    }

    public function getStepTitle(string $step): string
    {
        return match ($step) {
            self::SECURE => KText::_('WELCOME_STEP_SECURE', 'Safer sign-in'),
            self::READY => KText::_('WELCOME_STEP_READY', 'Ready'),
            default => KText::_('WELCOME_STEP_ACCOUNT', 'Your account'),
        };
    }

    /**
     * @return string is-done, is-current or is-next
     */
    public function getStepState(string $step): string
    {
        $at = (int) \array_search($step, $this->steps, true) <=> (int) \array_search($this->step, $this->steps, true);

        return ($at === 0) ? 'is-current' : (($at < 0) ? 'is-done' : 'is-next');
    }

    public function getPurpose(StaffRole $role): string
    {
        return \rtrim(Cbx::get(RoleBook::class)->getPurpose($role), '.');
    }

    protected function prepareSignedIn(): void
    {
        $customer = Row::of(Cbx::get(Customers::class)->get());
        $customerId = $customer?->int('id') ?? 0;
        $accountId = Cbx::get(HostUsers::class)->getUserId();
        $support = Cbx::get(SecuritySupport::class);
        $this->invitation = Cbx::get(StaffInvitationStore::class)->getOfAccount($accountId);
        // Staff often have no address with the store: then the name of their invitation
        $this->firstName = ($customer?->string('billingfirstname') ?? '') ?: ($this->invitation->firstName ?? '');
        $this->hasPasskeys = $support->hasPasskeys();
        $this->hasApp = $support->hasSecondFactor();

        foreach (Cbx::get(SignInFactors::class)->getOf($customerId) as $factor) {
            $kind = $factor['kind'] ?? null;

            if ($kind === 'authenticator' || $kind === 'passkey') {
                $this->isOn[] = $kind;
            }
        }

        $prompt = Cbx::get(SecurityPrompt::class)->getMode($customerId);
        $this->isRequired = $prompt === SignInPolicies::REQUIRED;
        // Somebody who has one can still add the other before going on
        $staysHere = $this->isOn !== [] && KRequest::getKeyword('step', '') !== self::READY;
        $this->step = ($this->isRequired || ($support->isAvailable() && ($prompt !== '' || $staysHere))) ? self::SECURE : self::READY;
        $this->steps = ($support->isAvailable() && ($this->step === self::SECURE || $this->isOn !== [])) ? [self::ACCOUNT, self::SECURE, self::READY] : [self::ACCOUNT, self::READY];

        if ($this->step === self::READY) {
            $this->prepareReady($accountId, $customerId);
        }
    }

    protected function prepareReady(int $accountId, int $customerId): void
    {
        $person = ($this->invitation !== null) ? Cbx::get(StaffRights::class)->getPerson($accountId) : null;

        if ($person === null) {
            $this->urlStart = Cbx::get(InvitedCustomers::class)->getStartUrl($customerId);

            return;
        }

        $rights = Cbx::get(PersonRights::class);
        $this->mayDo = $rights->describe($person);
        $this->roles = $rights->getRoles($person);
        $this->urlStart = Cbx::get(StaffInvitationMails::class)->getPlaceUrl($this->roles, (string) KText::getLanguageTag());

        foreach ($this->roles as $role) {
            $this->worksInBackOffice = $this->worksInBackOffice || $role->opensCbx;
        }
    }

    public function getReadyUrl(): string
    {
        return (string) KLink::getRoute(self::LINK . '&step=' . self::READY, false);
    }

    /** What the person signs in with, in words - part 'ready' */
    public function getSignInText(): string
    {
        return match (true) {
            \in_array('passkey', $this->isOn, true) => KText::_('WELCOME_SIGN_IN_PASSKEY', 'You sign in with your passkey, or with your e-mail address and your password.'),
            \in_array('authenticator', $this->isOn, true) => KText::_('WELCOME_SIGN_IN_APP', 'You sign in with your e-mail address, your password and a code from the app.'),
            default => KText::_('WELCOME_SIGN_IN_PASSWORD', 'You sign in with your e-mail address and your password.'),
        };
    }
}
