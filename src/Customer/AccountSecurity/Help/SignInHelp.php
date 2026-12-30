<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\AccountSecurity\Help;

use ConfigboxInvitationHelper;
use KLog;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;

/**
 * "Ask for help": somebody entered the right password and has no passkey, app or backup code any more.
 *
 * A store's own code hears of it with `onCbxSignInHelpAsked(int|string $accountId, bool $isStolen)`.
 */
class SignInHelp
{
    public const EVENT_ASKED = 'onCbxSignInHelpAsked';

    /** An answered request sends no second e-mail within this time */
    protected const SECONDS_BETWEEN_MAILS = 600;

    public function __construct(
        protected HelpRequestStore $store,
        protected ResetRights $rights,
        protected PasswordChanges $passwordChanges,
        protected SignInHelpMails $mails,
        protected AccountSecurity $host,
        protected StaffRights $staffRights,
        protected Customers $customers,
    ) {
    }

    /**
     * The password was checked before. A stolen device: signed out everywhere at once, and the keys rest (OpenResets).
     */
    public function ask(int|string $accountId, bool $isStolen): void
    {
        $before = $this->store->getOpenOf($accountId);
        $this->store->ask($accountId, (int) $this->customers->getIdByHostAccount((int) $accountId), $isStolen);

        if ($isStolen) {
            $this->host->endAllSessions((int) $accountId);
        }

        KLog::log('Account ' . $accountId . ' asked for help at sign-in' . ($isStolen ? ', the device was stolen' : '') . '.', 'custom_account_security');

        if ($before === null || $before->askedAt < \gmdate('Y-m-d H:i:s', \time() - self::SECONDS_BETWEEN_MAILS) || ($isStolen && !$before->isStolen)) {
            $this->tellHelpers($accountId, $isStolen || ($before->isStolen ?? false));
        }

        Observers::triggerEvent(self::EVENT_ASKED, [$accountId, $isStolen]);
    }

    /**
     * The requests whoever is signed in may answer, for the dashboard.
     *
     * @return list<HelpRequest>
     */
    public function getForMe(): array
    {
        return \array_values(\array_filter($this->store->getAsked(), fn (HelpRequest $request): bool => $this->rights->mayReset($request->accountId)));
    }

    public function getOpenOf(int|string $accountId): ?HelpRequest
    {
        return $this->store->getOpenOf($accountId);
    }

    /**
     * The page in the back office where the sign-in of an account is reset.
     */
    public function getResetUrl(HelpRequest $request): string
    {
        $page = $this->rights->isStaff($request->accountId)
            ? '&controller=adminpermissions&screen=reset&person=' . $request->accountId
            : '&controller=admincustomers&task=edit&id=' . $request->customerId;

        return $this->staffRights->getBackOfficeUrl($page);
    }

    protected function tellHelpers(int|string $accountId, bool $isStolen): void
    {
        $request = $this->store->getOpenOf($accountId);
        $helpers = $this->rights->getHelpers($accountId);

        if ($request === null) {
            return;
        }

        if ($helpers === []) {
            KLog::log('Account ' . $accountId . ' asked for help at sign-in, and nobody may reset it: ' . ConfigboxInvitationHelper::getStoreName() . ' has no second full administrator, or nobody with Customers on Manage. On the server: cbx:signin:reset.', 'warning');

            return;
        }

        $name = $this->rights->getName($accountId);
        $this->mails->sendAsked($helpers, $name, $isStolen, $this->passwordChanges->isRecent($accountId), fn (StaffPerson $helper): string => $this->getResetUrl($request));
    }
}
