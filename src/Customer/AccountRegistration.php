<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use ConfigboxInvitationHelper;
use ConfigboxPasswordSetup;
use ConfigboxSetupGroups;
use KenedoPlatform;
use KenedoView;
use KLog;
use KText;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Session\Session;
use Rovexo\CbxCore\Store\StoreRecords;

/**
 * Makes a host account for a customer (the website's own user, which is what signs in) and writes the mail that
 * tells them: the address they sign in with and a link to choose their password.
 *
 * Linking the customer's record to the new account is the caller's (ConfigboxModelCustomers::registerPlatformUser()).
 */
class AccountRegistration
{
    /** The session's flag while an account is being made: the host's "account stored" event must not set up a second customer record */
    protected const SESSION_FLAG = 'noUserSetup';

    public function __construct(
        protected CustomerGroups $groups,
        protected Passwords $passwords,
        protected CustomerErrors $errors,
        protected StoreRecords $storeRecords,
        protected Session $session
    ) {
    }

    /**
     * Registers a host account for a customer, with their billing e-mail address as its user name.
     *
     * @param object $customer The customer's record
     * @param string|null $passwordClear Null or '' to have one made up
     * @param bool $isSilent An account made on the way (ConfigboxGuestAccount): the host gets silentAccount true and
     *                       sendHostMail false with the account's data, and sends no mail of its own
     * @param bool $assignGroups Whether the account goes into the website group of its kind right away
     *                           (ConfigboxSetupGroups) - not an applicant for a sales partner account, whose kind
     *                           the store decides
     * @return object|null {platformUserId, username, passwordClear, passwordEncrypted}; null when the host refused -
     *                     CustomerErrors has the host's reason
     */
    #[LegacyName('ConfigboxUserHelper::registerPlatformUser')]
    public function register(object $customer, ?string $passwordClear = null, bool $isSilent = false, bool $assignGroups = true): ?object
    {
        $this->errors->setMessage(null);

        if (!$passwordClear) {
            $passwordClear = $this->passwords->generate(12);
        }

        $record = new Row(\get_object_vars($customer));
        $platform = KenedoPlatform::p();

        $account = new \stdClass();
        $account->email = $record->raw('billing_email');
        $account->username = $record->raw('billing_email');
        $account->password = $passwordClear;
        $account->password2 = $passwordClear;
        $account->name = $record->string('billing_first_name') . ' ' . $record->string('billing_last_name');

        // An account made on the way (ConfigboxGuestAccount): the host sends no mail of its own, the person chooses
        // the password with our link
        $account->silentAccount = $isSilent;
        $account->sendHostMail = !$isSilent;

        $hostGroupId = $this->groups->getHostGroupId($record->int('group_id')) ?? 0;

        // A customer group that names no website group would leave the account in no group at all - and on Joomla
        // an account in no group may not sign in ("You can't access the private section of this site"), so the
        // customer is registered and locked out in one go. The host's own group for new accounts is what its
        // registration form would have used.
        if ($hostGroupId === 0 && \method_exists($platform, 'getGroupIdForNewAccounts')) {
            $default = $platform->getGroupIdForNewAccounts();
            $hostGroupId = \is_scalar($default) ? (int) $default : 0;
        }

        // The session value tells HostAccountSync::onStored() not to make a new customer record: it decides by the
        // host account's id, which cannot be on the customer's record before the account exists.
        $this->session->set(self::SESSION_FLAG, true);
        $hostAccount = $platform->registerUser($account, ($hostGroupId !== 0) ? [$hostGroupId] : []);

        if (!\is_object($hostAccount)) {
            $this->session->delete(self::SESSION_FLAG);
            $error = \method_exists($platform, 'getError') ? $platform->getError() : '';
            $this->errors->add((\is_scalar($error) || $error instanceof \Stringable) ? (string) $error : '');

            return null;
        }

        $created = new Row(\get_object_vars($hostAccount));

        // Still under the flag: adding a group SAVES the host account again, and the caller links the customer record
        // to the new account only after this method returns - so without the flag onStored() finds no record for
        // that account and creates a second one (two #__cbx_users rows per e-mail; the cart then hangs off
        // one, the customer group off the other).
        if ($assignGroups) {
            ConfigboxSetupGroups::applyToAccount($created->int('id'));
        }

        $this->session->delete(self::SESSION_FLAG);

        $registration = new \stdClass();
        $registration->platformUserId = $created->raw('id');
        $registration->username = $created->raw('username');
        $registration->passwordClear = $passwordClear;
        $registration->passwordEncrypted = $created->raw('password');

        return $registration;
    }

    /**
     * Whether a host account is being registered right now (register() is under way in this request).
     */
    public function isUnderWay(): bool
    {
        return $this->session->get(self::SESSION_FLAG, false) == true;
    }

    /**
     * The mail to somebody the shop made an account for: the address they sign in with and a link to choose their
     * password (ConfigboxPasswordSetup). A password is never in it.
     *
     * @param object $customer The customer's record
     * @param bool $isLastingLink The link to choose the password has no end date (ConfigboxPasswordSetup::createLink())
     * @return array{senderEmail: string, senderName: string, recipient: string, subject: string, body: string}
     */
    public function composeMail(object $customer, bool $isLastingLink = false): array
    {
        $record = new Row(\get_object_vars($customer));

        // Get the store information for email data
        $store = $this->storeRecords->get();
        $storeRow = Row::of($store) ?? new Row([]);

        // Load the registration view content
        $view = KenedoView::getView('ConfigboxViewEmailcustomerregistration');
        $setupUrl = (string) ConfigboxPasswordSetup::createLink($record->int('id'), '', $isLastingLink);
        $hostSetsPassword = (bool) ConfigboxPasswordSetup::hostSetsPassword();

        // A store's own template that prints $passwordClear prints this: how to get a password - with the link written
        // out, as such a template has no button of its own. Never a gap, never a password.
        if ($setupUrl !== '') {
            $inPlaceOfPassword = \sprintf(KText::_('EMAIL_CUSTOMER_REGISTRATION_PASSWORD_AT', 'Choose it yourself at %s'), $setupUrl);
        } elseif ($hostSetsPassword) {
            $inPlaceOfPassword = KText::_('EMAIL_CUSTOMER_REGISTRATION_HOST_MAIL', 'You get a second e-mail with a link to choose your password.');
        } else {
            $inPlaceOfPassword = KText::_('EMAIL_CUSTOMER_REGISTRATION_RESET', 'To choose your password, open the sign-in page and ask for a new password with your e-mail address.');
        }

        $viewVars = [
            'shopData' => $store,
            'customer' => $customer,
            'hostSetsPassword' => $hostSetsPassword,
            'passwordSetupUrl' => $setupUrl,
            'linkIsLasting' => $isLastingLink,
            'loginUrl' => ConfigboxInvitationHelper::getStorefrontUrl(ConfigboxPasswordSetup::getLandingLink()),
            'passwordClear' => $inPlaceOfPassword,
        ];

        foreach ($viewVars as $name => $value) {
            $this->handToView($view, $name, $value);
        }

        $content = $view->getViewOutput('default');

        // Load the general email template and put the registration view content in it
        $frame = KenedoView::getView('ConfigboxViewEmailtemplate');
        $frame->prepareTemplateVars();
        $this->handToView($frame, 'emailContent', $content);
        $body = $frame->getViewOutput('default');

        $platform = KenedoPlatform::p();

        // Use shop data email sales (and fall back to platform's mailer address)
        $senderEmail = $storeRow->raw('shopemailsales');

        if (empty($senderEmail)) {
            $senderEmail = $platform->getMailerFromEmail();
        }

        // Use shop data company name (and fall back to platform's mailer name)
        $senderName = $storeRow->raw('shopname');

        if (empty($senderName)) {
            $senderName = $platform->getMailerFromName();
        }

        $senderName = \is_scalar($senderName) ? (string) $senderName : '';

        return [
            'senderEmail' => \is_scalar($senderEmail) ? (string) $senderEmail : '',
            'senderName' => $senderName,
            'recipient' => $record->string('billing_email'),
            'subject' => (string) KText::sprintf('EMAIL_CUSTOMER_REGISTRATION_SUBJECT', $senderName),
            'body' => \is_scalar($body) ? (string) $body : '',
        ];
    }

    /**
     * Sends the mail of composeMail().
     *
     * @return bool False when the host's mailer refused it; CustomerErrors::getMessage() says so
     */
    #[LegacyName('ConfigboxUserHelper::sendRegistrationEmail')]
    public function sendMail(object $customer, bool $isLastingLink = false): bool
    {
        $mail = $this->composeMail($customer, $isLastingLink);

        if (!KenedoPlatform::p()->sendEmail($mail['senderEmail'], $mail['senderName'], $mail['recipient'], $mail['subject'], $mail['body'], true)) {
            $this->errors->setMessage(KText::_('Registration email could not get sent.'));
            KLog::log('Registration email could not get sent to "' . $mail['senderEmail'] . '".', 'warning');

            return false;
        }

        return true;
    }

    /**
     * Sets what a template reads. The view's class is found by its name (a store may have its own), so its
     * properties are not known here.
     */
    protected function handToView(KenedoView $view, string $name, mixed $value): void
    {
        $view->{$name} = $value;
    }
}
