<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\SignIn;

use KText;
use Rovexo\CbxCore\Customer\Area\CustomerArea;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountOffer;
use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Customer\Partners\PartnerArea;
use Rovexo\CbxCore\Customer\Partners\PartnerProgram;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Sales\Commerce\CommerceMode;

/**
 * What the sign-in page shows around its form: the name it greets a signed-in customer with, where they can
 * go, and the ways to an account for somebody who has none.
 *
 * A store replaces this class with `CbxCustom\Customer\SignIn\AccountLinks`.
 */
class AccountLinks
{
    public function __construct(
        protected Customers $customers,
        protected PartnerArea $partnerArea,
        protected CustomerArea $customerArea,
        protected PartnerProgram $partnerProgram,
        protected CommerceMode $commerceMode,
        protected CompanyAccountOffer $companyAccounts,
        protected HostUsers $hostUsers,
        protected Urls $urls
    ) {
    }

    /**
     * @return string The name the sign-in page greets a signed-in customer with: first and last name, else the
     *                e-mail address
     */
    #[LegacyName('ConfigboxLoginHelper::getSignedInName')]
    public function getSignedInName(): string
    {
        $customer = Row::of($this->customers->get());

        if ($customer === null) {
            return '';
        }

        $name = \trim($customer->string('billing_first_name') . ' ' . $customer->string('billing_last_name'));

        return ($name !== '') ? $name : \trim($customer->string('billing_email'));
    }

    /**
     * Where a signed-in customer can go: their area(s) and their account.
     *
     * @return list<array{key: string, title: string, url: string}>
     */
    #[LegacyName('ConfigboxLoginHelper::getAreaLinks')]
    public function getAreaLinks(): array
    {
        $links = [];

        if ($this->partnerArea->isCurrentUserIn()) {
            $links[] = ['key' => 'partner', 'title' => (string) KText::_('LOGIN_LINK_PARTNER_AREA', 'Partner area'), 'url' => $this->urls->getRoute($this->partnerArea->getLink(), false)];
        }

        if ($this->customerArea->isCurrentUserIn()) {
            $links[] = ['key' => 'customer', 'title' => (string) KText::_('LOGIN_LINK_CUSTOMER_AREA', 'Customer area'), 'url' => $this->urls->getRoute($this->customerArea->getLink(), false)];
        } else {
            // The account page is the customer's place where there is no customer area
            $links[] = ['key' => 'account', 'title' => (string) KText::_('LOGIN_LINK_ACCOUNT', 'Your account'), 'url' => $this->urls->getRoute('index.php?option=com_configbox&view=user', false)];
        }

        return $links;
    }

    /**
     * The ways to an account the store offers to somebody who has none - only those switched on, so a link
     * never lands on a page that says "not available".
     *
     *  - partner:  "Become a sales partner" - the sales partner application, while sales partners are on
     *  - customer: "Open a customer account" - the company account request where company accounts are on
     *              request (Commerce on), otherwise the registration page; not offered while Commerce is on and
     *              the store sells to no direct customers
     *
     * @return list<array{key: string, title: string, text: string, url: string}>
     */
    #[LegacyName('ConfigboxLoginHelper::getRegisterLinks')]
    public function getRegisterLinks(): array
    {
        $links = [];

        if ($this->partnerProgram->isEnabled()) {
            $links[] = [
                'key' => 'partner',
                'title' => (string) KText::_('LOGIN_REGISTER_PARTNER', 'Become a sales partner'),
                'text' => (string) KText::_('LOGIN_REGISTER_PARTNER_TEXT', 'Sell our products to your customers.'),
                'url' => $this->urls->getRoute($this->partnerArea->getRequestLink(), false),
            ];
        }

        // A store that sells through its sales partners only offers no customer account here
        if ($this->commerceMode->isEnabled() && !$this->companyAccounts->isEnabled()) {
            return $links;
        }

        if ($this->commerceMode->isEnabled() && $this->companyAccounts->isOnRequest()) {
            $customerUrl = $this->urls->getRoute($this->customerArea->getRequestLink(), false);
        } else {
            // A host whose own registration form is where customer accounts are opened (Magento: with addresses,
            // confirmation mail and newsletter) says so; ConfigBox's registration page is the others' way
            $hostUrl = $this->hostUsers->ownsCustomerRegistration() ? $this->urls->getPlatformRegisterLink() : '';
            $customerUrl = ($hostUrl !== '') ? $hostUrl : $this->urls->getRoute('index.php?option=com_configbox&view=user&layout=register', false);
        }

        $links[] = [
            'key' => 'customer',
            'title' => (string) KText::_('LOGIN_REGISTER_CUSTOMER', 'Open a customer account'),
            'text' => (string) KText::_('LOGIN_REGISTER_CUSTOMER_TEXT', 'Order for yourself or your company.'),
            'url' => $customerUrl,
        ];

        return $links;
    }
}
