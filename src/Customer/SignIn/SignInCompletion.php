<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use KenedoModel;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\AccountSecurity\PendingSignIns;
use Rovexo\CbxCore\Customer\BuyingCompanies\SuspendedAccounts;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\HostAccountSync;
use Rovexo\CbxCore\Customer\OrderAddressWriter;
use Rovexo\CbxCore\Customer\OrderOwnership;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Http\CurrentRequest;
use Rovexo\CbxCore\Framework\Platform\WholePlatform;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;

/**
 * The end of every way in (password, second step, passkey): signs the account in to the host and makes
 * ConfigBox's session act as that customer.
 *
 * A suspended account goes no further, whichever way it came. The order address follows the account, the
 * guest's carts and orders come along, and the storefront shows the account's preferred currency from then on.
 *
 * The host is signed in through the platform object, not through the platform interface HostUsers: that one
 * reads a host that answers nothing as "signed in", and here only a clear yes counts.
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\SignInCompletion`.
 */
class SignInCompletion
{
    /** The page a complete() wants asked again, until somebody took it */
    protected ?string $pageToAskAgain = null;

    public function __construct(
        protected WholePlatform $platform,
        protected HostFactors $hostFactors,
        protected PendingSignIns $pending,
        protected SuspendedAccounts $suspendedAccounts,
        protected RequestCustomer $requestCustomer,
        protected HostAccountSync $sync,
        protected Customers $customers,
        protected OrderAddressWriter $orderAddresses,
        protected OrderOwnership $orderOwnership,
        protected CurrencyContext $currency,
        protected CurrentRequest $currentRequest
    ) {
    }

    /**
     * Finishes the sign-in that waited for its second step, once that step passed. The waiting sign-in is
     * gone afterwards, whether it could be finished or not: it cannot be finished twice.
     *
     * @param bool $secondStepPassed False: the step is left to the host's own page (a factor ConfigBox cannot
     *                               check)
     * @return bool False when nothing waits (any more) or the account could not be signed in
     */
    #[LegacyName('ConfigboxLoginHelper::completePendingSignIn')]
    public function completePending(bool $secondStepPassed = true): bool
    {
        $pending = $this->pending->get();

        if ($pending === null) {
            return false;
        }

        $this->pending->clear();

        $waiting = new Row($pending);

        return $this->complete($waiting->string('platformUserId'), $waiting->int('cbUserId'), !empty($waiting->raw('remember')), $secondStepPassed);
    }

    /**
     * Signs the account in to the host and makes ConfigBox's session act as that customer - after the password
     * (and the second step, where the account has one) passed, or after a passkey sign-in.
     *
     * @param int|string $hostAccountId The host's account. Without one (0, '') nobody is signed in: the hosts
     *                                  read "no account" as "whoever is signed in already"
     * @param int $customerId 0: the customer record is found or made from the host's account
     * @param bool $secondStepPassed Tells the host not to ask for the second step again
     */
    #[LegacyName('ConfigboxLoginHelper::completeSignIn')]
    public function complete(int|string $hostAccountId, int $customerId, bool $remember, bool $secondStepPassed): bool
    {
        if (empty($hostAccountId)) {
            return false;
        }

        $oldCustomerId = $this->requestCustomer->getId();

        // Every way in ends here (password, second step, passkey): a suspended account goes no further
        if ($this->suspendedAccounts->isAccountSuspended((int) $hostAccountId)) {
            return false;
        }

        if (!$this->signInAtHost($hostAccountId, $remember)) {
            return false;
        }

        if ($secondStepPassed) {
            $this->hostFactors->confirmSecondStep();
        }

        if ($customerId !== 0) {
            $this->requestCustomer->setId($customerId);
        } else {
            $customerId = $this->sync->sync(true);
            $this->pageToAskAgain = $this->sync->getPageToAskAgain() ?? $this->pageToAskAgain;

            if ($customerId === 0) {
                return false;
            }
        }

        // The order address follows the account, and the guest's carts and orders come along
        $orderId = $this->getCartOrderId();

        if ($orderId !== 0) {
            $request = $this->currentRequest->get();
            $this->orderAddresses->set($orderId, null, true, ($request->getVar('comment') !== null) ? (string) $request->getString('comment') : null);
        }

        $newCustomerId = $this->requestCustomer->getId();

        if ($oldCustomerId !== 0 && $oldCustomerId !== $newCustomerId) {
            $this->orderOwnership->move($oldCustomerId, $newCustomerId);
        }

        $this->customers->forget(($newCustomerId !== 0) ? $newCustomerId : null);

        // The storefront shows the account's preferred currency from now on
        $this->currency->applyPreferred($newCustomerId);

        return true;
    }

    /**
     * The page a sign-in since the last call wants asked again: it found the account suspended by its company
     * while it looked for the customer record, and the host signed it out. The old names redirect there, a
     * service leaves that to whoever asked.
     *
     * @return string|null Null when there is nothing to ask again. It is given once
     */
    public function takePageToAskAgain(): ?string
    {
        $page = $this->pageToAskAgain;
        $this->pageToAskAgain = null;

        return $page;
    }

    /**
     * Signs the account in to the host.
     *
     * @return bool True only for a host that said yes; one that answers nothing has not signed anybody in
     */
    protected function signInAtHost(int|string $hostAccountId, bool $remember): bool
    {
        return $this->platform->bool('login', $this->platform->call('getUserName', $hostAccountId), $remember);
    }

    /**
     * @return int The cart's order record of the session; 0 for none
     */
    protected function getCartOrderId(): int
    {
        $orders = KenedoModel::getModel('ConfigboxModelOrderrecord');
        $orderId = \method_exists($orders, 'getId') ? $orders->getId() : null;

        return \is_scalar($orderId) ? (int) $orderId : 0;
    }
}
