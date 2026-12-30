<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

/**
 * Checks who somebody is among the users of the back office, for a page of the website that the staff may use without
 * opening the back office (the staff sign-in of the page Approvals). Nobody is signed in to the back office by it.
 *
 * Only on a host whose back office has users of its own (Magento): ask the container whether it has this interface.
 * Every check follows the rules of the host's own sign-in: locked users, passwords that ran out, the second step.
 */
interface BackOfficeSignIn
{
    /** The password is right */
    public const OK = 'ok';

    /** Wrong name or password, or a locked or switched-off user: never said which */
    public const REFUSED = 'refused';

    /** The host asks for something only its own sign-in page can ask: a new password, a picture's characters */
    public const HOST_ONLY = 'host_only';

    /** A code of an authenticator app */
    public const STEP_APP = 'app';

    /** A code of the host's other service for codes (Magento: Authy) */
    public const STEP_SERVICE = 'service';

    /** A security key */
    public const STEP_KEY = 'key';

    /** A way that works on the host's own pages only */
    public const STEP_HOST_ONLY = 'host_only';

    /**
     * @return array{outcome: string, userId: int} outcome: OK, REFUSED or HOST_ONLY; userId is 0 unless OK
     */
    #[PlatformMethod('checkBackOfficePassword')]
    public function checkBackOfficePassword(string $userName, string $password): array;

    /**
     * @return array{needed: bool, ways: list<string>} needed: whether the host asks for a second step; ways: those the
     *         person has set up (STEP_*), none when they still have to
     */
    #[PlatformMethod('getBackOfficeSecondStep')]
    public function getBackOfficeSecondStep(int $userId): array;

    /**
     * @param string $way STEP_APP or STEP_SERVICE
     */
    #[PlatformMethod('checkBackOfficeCode')]
    public function checkBackOfficeCode(int $userId, string $way, string $code): bool;

    /**
     * What a browser needs to ask for the person's security key.
     *
     * @return array{options: string, challenge: string} options: JSON (PublicKeyCredentialRequestOptions, binary values
     *         in base64); challenge: base64, to keep until the answer comes. Both '' when there is no key
     */
    #[PlatformMethod('getBackOfficeKeyRequest')]
    public function getBackOfficeKeyRequest(int $userId): array;

    /**
     * @param string $answer What configbox/passkeys getAssertion() gave: base64 of JSON
     * @param string $challenge As getBackOfficeKeyRequest() gave it
     */
    #[PlatformMethod('checkBackOfficeKey')]
    public function checkBackOfficeKey(int $userId, string $answer, string $challenge): bool;

    /**
     * Something that changes when the user's password does.
     *
     * @return string '' for a user who may not sign in (any more)
     */
    #[PlatformMethod('getBackOfficeUserMark')]
    public function getBackOfficeUserMark(int $userId): string;

    /**
     * Lets the rest of this request work as the user, and hides the customer who may be signed in to the website: the host
     * answers "nobody" for them until this is called with 0. Nothing reaches the host's session. The caller has checked
     * that the request may do it.
     */
    #[PlatformMethod('workAsBackOfficeUser')]
    public function workAsBackOfficeUser(int $userId): void;
}
