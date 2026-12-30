<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Access\Website;

use Rovexo\CbxCore\Framework\Events\Observers;
use Rovexo\CbxCore\Framework\Logging\Log;
use Rovexo\CbxCore\Framework\Platform\BackOfficeSignIn;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Sales\Approvals\StoreDeciders;
use Rovexo\CbxCore\Store\BackOffice\BackOfficeAccounts;

/**
 * Signs somebody of the staff in on the page Approvals of the website, with their user of the back office and its second
 * step. They are not signed in to the back office, and not to the website as a customer.
 *
 * Every request asks again (getUserId()): whether this is still switched on, whether the user may still sign in with the
 * same password, and whether they still have a right the page is for.
 *
 * Events: onBeforeCbxStaffSignIn(int $userId, bool &$isAllowed) before somebody gets in, onAfterCbxStaffSignIn(int $userId)
 * and onAfterCbxStaffSignOut(int $userId).
 *
 * A store replaces this class with `CbxCustom\Access\Website\StaffSignIn`.
 */
class StaffSignIn
{
    /** Signed in */
    public const IN = 'in';

    /** The second step is missing */
    public const SECOND_STEP = 'second_step';

    /** Wrong name, password or code, or a locked user */
    public const REFUSED = 'refused';

    /** The code or the key was not right; it can be tried again */
    public const WRONG_CODE = 'wrong_code';

    /** The sign-in took too long, or had too many wrong codes */
    public const START_AGAIN = 'start_again';

    /** None of the rights this page is for */
    public const NO_RIGHT = 'no_right';

    /** The store asks for a second step and the person has none */
    public const SET_UP_FIRST = 'set_up_first';

    /** Only the sign-in of the back office can ask for what is missing */
    public const BACK_OFFICE_FIRST = 'back_office_first';

    /** The person's second step works in the back office only */
    public const NO_WAY_HERE = 'no_way_here';

    /** Wrong codes one sign-in may take before it has to start over */
    protected const MAX_TRIES = 5;

    public function __construct(
        protected StaffPage $page,
        protected StaffSession $session,
        protected StaffLimits $limits,
        protected StoreDeciders $deciders,
        protected QuotePricingPermissions $pricing,
        protected BackOfficeAccounts $accounts,
        protected ?BackOfficeSignIn $host = null
    ) {
    }

    /**
     * @return int Who of the staff is signed in on the website; 0 for nobody
     */
    public function getUserId(): int
    {
        $signedIn = $this->page->isOn() ? $this->session->getSignedIn() : null;

        if ($signedIn === null || $this->host === null) {
            return 0;
        }

        if ($this->host->getBackOfficeUserMark($signedIn['userId']) !== $signedIn['mark'] || !$this->mayUse($signedIn['userId'])) {
            $this->session->expire();

            return 0;
        }

        $this->session->touch();

        return $signedIn['userId'];
    }

    /**
     * @return int Whose second step is missing; 0 for nobody's
     */
    public function getWaitingUserId(): int
    {
        return $this->page->isOn() ? ($this->session->getWaiting()['userId'] ?? 0) : 0;
    }

    /**
     * @return bool Whether somebody was signed in and is not any more, without having signed out. Said once
     */
    public function hasEnded(): bool
    {
        return $this->page->isOn() && $this->session->hasEnded();
    }

    public function forgetEnd(): void
    {
        $this->session->leave();
    }

    /**
     * @return string One of the outcomes
     */
    public function checkPassword(string $userName, string $password): string
    {
        if ($this->host === null || !$this->page->isOn() || \trim($userName) === '' || $password === '' || !$this->limits->allowsPassword($userName)) {
            return self::REFUSED;
        }

        $answer = $this->host->checkBackOfficePassword(\trim($userName), $password);

        if ($answer['outcome'] !== BackOfficeSignIn::OK) {
            return ($answer['outcome'] === BackOfficeSignIn::HOST_ONLY) ? self::BACK_OFFICE_FIRST : self::REFUSED;
        }

        $userId = $answer['userId'];

        if (!$this->mayUse($userId)) {
            return self::NO_RIGHT;
        }

        $step = $this->host->getBackOfficeSecondStep($userId);

        if (!$step['needed']) {
            return $this->enter($userId);
        }

        if ($step['ways'] === []) {
            return self::SET_UP_FIRST;
        }

        if ($this->getWays($userId) === []) {
            return self::NO_WAY_HERE;
        }

        $this->session->wait($userId, $this->host->getBackOfficeUserMark($userId));

        return self::SECOND_STEP;
    }

    /**
     * @return list<string> The ways of the second step this page can ask for (BackOfficeSignIn::STEP_*)
     */
    public function getWays(int $userId): array
    {
        $ways = $this->host?->getBackOfficeSecondStep($userId)['ways'] ?? [];

        return \array_values(\array_intersect([BackOfficeSignIn::STEP_APP, BackOfficeSignIn::STEP_SERVICE, BackOfficeSignIn::STEP_KEY], $ways));
    }

    /**
     * @return string What the browser needs to ask for the security key (JSON); '' when that does not work
     */
    public function getKeyOptions(int $userId): string
    {
        $request = $this->host?->getBackOfficeKeyRequest($userId);

        if ($request === null || $request['options'] === '' || $request['challenge'] === '') {
            return '';
        }

        $this->session->keepChallenge($request['challenge']);

        return $request['options'];
    }

    /**
     * @param string $way BackOfficeSignIn::STEP_*
     * @param string $answer The code, or for a security key what the browser answered
     * @return string One of the outcomes
     */
    public function checkSecondStep(string $way, string $answer): string
    {
        $waiting = $this->page->isOn() ? $this->session->getWaiting() : null;

        if ($waiting === null || $this->host === null) {
            $this->session->leave();

            return self::START_AGAIN;
        }

        $userId = $waiting['userId'];

        // The password may have changed, or the user been switched off, since it was asked for
        if (!$this->limits->allowsSecondStep($userId) || $this->host->getBackOfficeUserMark($userId) !== $waiting['mark']) {
            $this->session->leave();

            return self::START_AGAIN;
        }

        if (!\in_array($way, $this->getWays($userId), true) || !$this->passes($userId, $way, $answer)) {
            if ($this->session->countWrongTry() >= static::MAX_TRIES) {
                $this->session->leave();

                return self::START_AGAIN;
            }

            return self::WRONG_CODE;
        }

        return $this->enter($userId);
    }

    public function signOut(): void
    {
        $userId = $this->session->getSignedIn()['userId'] ?? 0;
        $this->session->leave();

        if ($userId !== 0) {
            Observers::triggerEvent('onAfterCbxStaffSignOut', [$userId]);
        }
    }

    /**
     * Whether the page is for this user: they decide a kind of request, or price quotes.
     */
    public function mayUse(int $userId): bool
    {
        return $this->deciders->mayStaffDecide($userId) || $this->pricing->mayStaffPrice($userId);
    }

    public function getName(int $userId): string
    {
        return $this->accounts->getFullName($userId);
    }

    protected function passes(int $userId, string $way, string $answer): bool
    {
        if ($this->host === null || $answer === '') {
            return false;
        }

        if ($way === BackOfficeSignIn::STEP_KEY) {
            $challenge = $this->session->takeChallenge();

            return $challenge !== '' && $this->host->checkBackOfficeKey($userId, $answer, $challenge);
        }

        return $this->host->checkBackOfficeCode($userId, $way, (string) \preg_replace('/\s+/', '', $answer));
    }

    /**
     * Whether nothing in the store speaks against it (a store lets its staff in from certain addresses only, say).
     */
    protected function isAllowed(int $userId): bool
    {
        $isAllowed = true;
        Observers::triggerEvent('onBeforeCbxStaffSignIn', [$userId, &$isAllowed]);

        return $isAllowed;
    }

    protected function enter(int $userId): string
    {
        $mark = $this->host?->getBackOfficeUserMark($userId) ?? '';

        if ($mark === '' || !$this->isAllowed($userId)) {
            $this->session->leave();

            return self::REFUSED;
        }

        $this->session->enter($userId, $mark);
        Log::log('User ' . $userId . ' of the back office signed in on the page Approvals of the website.', 'info');
        Observers::triggerEvent('onAfterCbxStaffSignIn', [$userId]);

        return self::IN;
    }
}
