<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Session\Session;

/**
 * Who a request is made by: the customer the ConfigBox session acts as, and the account that is signed in on the
 * host (the website's own user). The one place the customer services ask - a host with its own idea of a session
 * and of a signed-in user (a Laravel application) puts its class in the place of this one.
 *
 * ConfigBox's customer is a row of #__cbx_users, remembered in the ConfigBox session by its id. A visitor
 * without a row yet has the id 0. The host's account is whatever the platform says is signed in; the two are tied
 * by the row's platform_user_id (HostAccountSync keeps the session in step).
 */
class RequestCustomer
{
    /** Where the session keeps what ConfigBox knows about the visitor */
    protected const SESSION_CONTEXT = 'com_configbox';

    /** Whether this request has looked whether the session's customer still has a record */
    protected bool $existenceChecked = false;

    public function __construct(protected Session $session)
    {
    }

    /**
     * The id of the customer the session acts as.
     *
     * The first time in a request it is checked that the record is still there: a session can outlive its
     * customer (the cleanup of temporary customers, a deleted account). The session then forgets the id.
     *
     * @return int 0 for a visitor without a customer record
     */
    #[LegacyName('ConfigboxUserHelper::getUserId')]
    public function getId(): int
    {
        $id = $this->readId();

        if ($id !== 0 && !$this->existenceChecked) {
            $this->existenceChecked = true;

            $db = KenedoPlatform::getDb();
            $db->setQuery('SELECT `id` FROM `#__cbx_users` WHERE `id` = ' . $id);

            if (!$db->loadResult()) {
                $this->session->delete('user_id', self::SESSION_CONTEXT);

                return 0;
            }
        }

        return $id;
    }

    /**
     * Makes the session act as a customer.
     */
    #[LegacyName('ConfigboxUserHelper::setUserId')]
    public function setId(int $customerId): void
    {
        $this->session->set('user_id', $customerId, self::SESSION_CONTEXT);
    }

    /**
     * A copy of the acting customer, to put back with restoreIdSnapshot().
     *
     * Tells "no acting customer is set" (null) from "the acting customer is 0", which setId(0) leaves behind, and
     * reads the session without the check of getId(): that one removes the id of a customer who is gone, which a
     * snapshot must not do.
     *
     * A web request has nothing to restore. This is for callers that run several tasks in one process: without it
     * the first task that runs as a customer makes every later task run as them too.
     *
     * @return int|null Null when none is set
     */
    #[LegacyName('ConfigboxUserHelper::getUserIdSnapshot')]
    public function getIdSnapshot(): ?int
    {
        $id = $this->session->get('user_id', null, self::SESSION_CONTEXT);

        if ($id === null) {
            return null;
        }

        return \is_scalar($id) ? (int) $id : 0;
    }

    /**
     * Puts back an acting customer taken with getIdSnapshot().
     *
     * @param int|null $snapshot Null removes the id: "no acting customer is set"
     */
    #[LegacyName('ConfigboxUserHelper::restoreUserIdSnapshot')]
    public function restoreIdSnapshot(?int $snapshot): void
    {
        if ($snapshot === null) {
            $this->session->delete('user_id', self::SESSION_CONTEXT);
        } else {
            $this->session->set('user_id', $snapshot, self::SESSION_CONTEXT);
        }
    }

    /**
     * The session no longer acts as a customer, and no longer has their cart: the next person at the browser starts
     * as a guest.
     */
    public function detach(): void
    {
        $this->session->delete('user_id', self::SESSION_CONTEXT);
        $this->session->delete('cart_id', self::SESSION_CONTEXT);
    }

    /**
     * The session lets go of its cart (it was somebody else's).
     */
    public function forgetCart(): void
    {
        $this->session->delete('cart_id', self::SESSION_CONTEXT);
    }

    /**
     * Ends the ConfigBox session of the visitor.
     */
    public function endSession(): void
    {
        $this->session->terminate();
    }

    /**
     * Whether an account is signed in on the host.
     */
    public function isSignedInAtHost(): bool
    {
        return (bool) KenedoPlatform::p()->isLoggedIn();
    }

    /**
     * The id of the account that is signed in on the host.
     *
     * @return int 0 when nobody is signed in
     */
    public function getHostAccountId(): int
    {
        $platform = KenedoPlatform::p();

        if (!$platform->isLoggedIn()) {
            return 0;
        }

        $id = $platform->getUserId();

        return \is_scalar($id) ? (int) $id : 0;
    }

    /**
     * Whether the request is one of the back office, where the customer session holds nobody.
     */
    public function isInBackOffice(): bool
    {
        return (bool) KenedoPlatform::p()->isAdminArea();
    }

    /**
     * The next getId() looks again whether the session's customer still has a record.
     */
    public function forget(): void
    {
        $this->existenceChecked = false;
    }

    /**
     * @return int The id the session holds, unchecked
     */
    protected function readId(): int
    {
        $id = $this->session->get('user_id', 0, self::SESSION_CONTEXT);

        return \is_scalar($id) ? (int) $id : 0;
    }
}
