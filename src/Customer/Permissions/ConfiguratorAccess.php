<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Permissions;

use CbSettings;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\RequestCustomer;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Runtime;

/**
 * Whether the request may use the configurator at all.
 *
 * Open to everybody by default. The setting `configurator_requires_login` turns the configurator into something
 * for signed-in customers, which is how a B2B store or a dealer portal wants it: a price and a configuration are
 * for account holders, and a guest is told to sign in. This is the ONE question every way into the configurator
 * asks, so that the storefront's button, the injected fragment, every XHR task and the add-to-cart cannot disagree
 * about who is let in. Hiding the button alone would leave the tasks reachable by anyone who knows the address.
 *
 * Who passes when the setting is on:
 *
 *  - the back office and a caller the entry point trusts - the console, unless a host said otherwise
 *    (Runtime::isTrusted()) - which are the store's own staff and shell (the same reasoning as
 *    KenedoController::isAuthorized());
 *  - a visitor the HOST says is signed in;
 *  - a request that acts as a registered customer WITHOUT a session of the host: a storefront API token or an
 *    MCP call bound to that customer sets the customer of the request, and that customer's record names their
 *    website account (platform_user_id). The public customer of the anonymous tier and the temporary customers
 *    of guests name none, so they are refused like any guest.
 *
 * On Magento the host does not tie its customers to ConfigBox's by itself: the module asks HostAccountSync at the
 * start of every storefront request, which is also what lets a session go after a sign-out. So the third rule
 * never lets a signed-out browser through.
 *
 * The answer is kept for the request (forget() drops it).
 *
 * @see \ConfigboxControllerConfiguratorpage::execute()
 */
class ConfiguratorAccess
{
    /** What isAllowed() found; null until asked */
    protected ?bool $allowed = null;

    public function __construct(protected RequestCustomer $requestCustomer, protected Customers $customers, protected Runtime $runtime)
    {
    }

    #[LegacyName('ConfigboxPermissionHelper::canUseConfigurator')]
    public function isAllowed(): bool
    {
        return $this->allowed ??= $this->decide();
    }

    /**
     * The next isAllowed() decides again: the setting changed, or the request goes on as somebody else.
     */
    public function forget(): void
    {
        $this->allowed = null;
    }

    protected function decide(): bool
    {
        if (!CbSettings::getInstance()->get('configurator_requires_login')) {
            return true;
        }

        if ($this->requestCustomer->isInBackOffice() || $this->runtime->isTrusted()) {
            return true;
        }

        if ($this->requestCustomer->isSignedInAtHost()) {
            return true;
        }

        $customerId = $this->requestCustomer->getId();

        if ($customerId === 0) {
            return false;
        }

        // Only a record that is there counts (no made-up one for somebody without a row)
        $customer = $this->customers->get($customerId, false);

        return $customer !== null && !empty(\get_object_vars($customer)['platform_user_id']);
    }
}
